<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdoptionApplication;
use App\Models\AdopterCompatibilityProfile;
use App\Models\AdopterPreference;
use App\Models\AdoptersProfile;
use App\Models\MedicalLog;
use App\Models\Pet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdoptionApiController extends Controller
{
    public function getPrefillData(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $profile = AdoptersProfile::where('email', $user->email)
            ->orWhere('user_id', $user->id)
            ->first();

        $preference = AdopterCompatibilityProfile::where('user_id', $user->id)->first();

        $homeTypeMap = [
            'apartment'       => 'Apartment / Condo',
            'house_with_yard' => 'House with Yard',
            'house_no_yard'   => 'House (No Yard)',
        ];

        $livingEnvironment = $preference?->living_environment;
        $homeType = $livingEnvironment ? ($homeTypeMap[$livingEnvironment] ?? ucfirst(str_replace('_', ' ', $livingEnvironment))) : null;

        $hasExperience = null;
        if ($preference && !empty($preference->pet_experience)) {
            $expVal = strtolower(trim($preference->pet_experience));
            $hasExperience = in_array($expVal, ['experienced', 'yes', 'true', '1']) || str_contains($expVal, 'experienc');
        }

        $latestApp = AdoptionApplication::where('applicant_email', $user->email)->latest()->first();
        if ($hasExperience === null && $latestApp) {
            if (str_contains(strtolower($latestApp->message ?? ''), 'has pet experience: yes')) {
                $hasExperience = true;
            } elseif (str_contains(strtolower($latestApp->message ?? ''), 'has pet experience: no')) {
                $hasExperience = false;
            }
        }
        $suggestedOwnership = $latestApp?->home_ownership ?? null;
        $landlordName = ($suggestedOwnership === 'rented') ? $latestApp?->landlord_name : null;
        $landlordPhone = ($suggestedOwnership === 'rented') ? $latestApp?->landlord_phone : null;
        $employmentStatus = $latestApp?->employment_status ?? $profile?->employment_status ?? 'employed';
        $occupationOrProgram = $latestApp?->occupation_or_program ?? $profile?->occupation_or_program ?? null;
        $employerOrSchool = $latestApp?->employer_or_school ?? $profile?->employer_or_school ?? null;

        $existingApp = null;
        if ($request->filled('pet_id')) {
            $existingApp = AdoptionApplication::where('pet_id', $request->query('pet_id'))
                ->where('applicant_email', $user->email)
                ->whereIn('status', ['pending', 'under_review', 'approved'])
                ->first();
        }

        return response()->json([
            'success' => true,
            'prefill' => [
                'full_name'             => $user->name,
                'email'                 => $user->email,
                'phone'                 => $profile?->phone,
                'address'               => $profile?->address,
                'city'                  => $profile?->city ?: 'Cagayan de Oro City',
                'province'              => $profile?->province ?: 'Misamis Oriental',
                'home_type'             => $homeType,
                'home_ownership'        => $suggestedOwnership,
                'landlord_name'         => $landlordName,
                'landlord_phone'        => $landlordPhone,
                'employment_status'     => $employmentStatus,
                'occupation_or_program' => $occupationOrProgram,
                'employer_or_school'    => $employerOrSchool,
                'living_environment' => $livingEnvironment,
                'has_other_pets'     => $preference?->has_other_pets !== null ? (bool) $preference->has_other_pets : null,
                'has_experience'     => $hasExperience,
                'pet_experience'     => $preference?->pet_experience,
                'has_children'       => $preference?->has_children !== null ? (bool) $preference->has_children : null,
                'activity_level'     => $preference?->activity_level,
                'preferred_species'  => $preference?->preferred_species,
            ],
            'has_quiz_completed'   => !empty($preference),
            'existing_application' => $existingApp ? [
                'id'     => $existingApp->id,
                'status' => $existingApp->status,
            ] : null,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $applicantEmail = strtolower(trim($user?->email ?: $request->input('applicant_email', $request->input('email', ''))));

        $adopterProfile = null;
        if ($user) {
            $adopterProfile = AdoptersProfile::where('user_id', $user->id)
                ->orWhere('email', strtolower(trim($user->email)))
                ->first();
        }
        if (!$adopterProfile && !empty($applicantEmail)) {
            $adopterProfile = AdoptersProfile::where('email', $applicantEmail)->first();
        }

        // Auto-merge user or profile values if omitted in request
        if (!$request->filled('full_name') && $user?->name) {
            $request->merge(['full_name' => $user->name]);
        }
        if (!$request->filled('phone')) {
            $defaultPhone = $adopterProfile?->phone;
            if ($defaultPhone) {
                $request->merge(['phone' => $defaultPhone]);
            }
        }
        if (!$request->filled('address') && !empty($adopterProfile?->address)) {
            $request->merge(['address' => $adopterProfile->address]);
        }

        $validated = $request->validate([
            'pet_id'                => ['nullable', 'exists:pets,id'],
            'pet_ids'               => ['nullable'],
            'full_name'             => ['required', 'string', 'max:255'],
            'phone'                 => ['required', 'string', 'max:50'],
            'address'               => ['required', 'string'],
            'id_type'               => ['nullable', 'string', 'max:100'],
            'home_type'             => ['nullable', 'string'],
            'home_ownership'        => ['nullable', 'string', 'in:owned,rented'],
            'landlord_name'         => ['nullable', 'string', 'max:255'],
            'landlord_phone'        => ['nullable', 'string', 'max:50'],
            'employment_status'     => ['nullable', 'string', 'in:employed,student,self_employed,unemployed'],
            'occupation_or_program' => ['nullable', 'string', 'max:255'],
            'employer_or_school'    => ['nullable', 'string', 'max:255'],
            'has_other_pets'        => ['nullable'],
            'other_pets_details'    => ['nullable', 'string'],
            'has_experience'        => ['nullable'],
            'proposed_pet_name'     => ['nullable', 'string', 'max:255'],
            'proposed_pet_names'    => ['nullable'],
            'reason'                => ['nullable', 'string'],
            'valid_id'              => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'],
            'barangay_certificate'  => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'],
            'application_source'    => ['nullable', 'string', 'in:recommendation'],
            'compatibility_score'   => ['nullable', 'numeric', 'between:0,100'],
            'compatibility_scores'  => ['nullable'],
        ]);

        if ($adopterProfile && in_array($adopterProfile->status, ['blacklisted', 'restricted'])) {
            $statusName = $adopterProfile->status === 'blacklisted' ? 'Banned / Blacklisted' : 'Restricted';
            $reason = !empty($adopterProfile->admin_notes) ? " Reason: {$adopterProfile->admin_notes}." : "";
            return response()->json([
                'success' => false,
                'message' => "You are prohibited from submitting adoption applications. Your account is {$statusName}.{$reason} Please contact the shelter office for assistance.",
            ], 403);
        }

        // Resolve target pet IDs (enforces single companion per application for fairness and welfare)
        $petIds = [];
        if ($request->filled('pet_ids')) {
            $rawIds = $request->input('pet_ids');
            if (is_string($rawIds)) {
                $decoded = json_decode($rawIds, true);
                $petIds = is_array($decoded) ? $decoded : array_map('trim', explode(',', $rawIds));
            } elseif (is_array($rawIds)) {
                $petIds = $rawIds;
            }
        }
        if (empty($petIds) && $request->filled('pet_id')) {
            $petIds = [(int)$request->input('pet_id')];
        }
        $petIds = array_values(array_unique(array_filter(array_map('intval', $petIds))));

        if (empty($petIds)) {
            return response()->json([
                'success' => false,
                'message' => 'Please select at least 1 companion to apply for.',
            ], 422);
        }

        if (count($petIds) > 1) {
            return response()->json([
                'success' => false,
                'message' => 'You may apply for only 1 companion at a time so other adopters also have a fair opportunity.',
            ], 422);
        }

        // Enforce 3-pet household limit on active pets + newly applied pets
        $activeAdoptedCount = AdoptionApplication::getActiveAdoptedCount($applicantEmail);
        if ($activeAdoptedCount >= 3) {
            return response()->json([
                'success' => false,
                'message' => 'You currently have 3 companions in your active household care and have reached the maximum shelter adoption limit.',
            ], 422);
        }

        if (($activeAdoptedCount + count($petIds)) > 3) {
            $remaining = max(0, 3 - $activeAdoptedCount);
            return response()->json([
                'success' => false,
                'message' => "You currently have {$activeAdoptedCount} active companions in your household. You can apply for at most {$remaining} companion(s) to adhere to the 3-pet shelter limit.",
            ], 422);
        }

        $targetPets = Pet::whereIn('id', $petIds)->get()->keyBy('id');
        foreach ($petIds as $pid) {
            $target = $targetPets->get($pid);
            if (!$target || strtolower($target->status) !== 'available') {
                $name = $target ? $target->name : "Pet #{$pid}";
                return response()->json([
                    'success' => false,
                    'message' => "{$name} is currently in shelter care or not ready for adoption.",
                ], 422);
            }
        }

        $existing = AdoptionApplication::whereIn('pet_id', $petIds)
            ->where(function ($q) use ($user, $applicantEmail) {
                if ($user && !empty($user->email)) {
                    $q->where('applicant_email', $user->email);
                } elseif (!empty($applicantEmail)) {
                    $q->where('applicant_email', $applicantEmail);
                }
            })
            ->whereIn('status', ['pending', 'under_review', 'approved'])
            ->with('pet')
            ->first();

        if ($existing) {
            $petName = $existing->pet?->name ?: "Pet #{$existing->pet_id}";
            return response()->json([
                'success' => false,
                'message' => "You already have an active adoption application for {$petName} (" . ucfirst(str_replace('_', ' ', $existing->status)) . ").",
                'application_id' => $existing->id,
                'status' => $existing->status,
            ], 422);
        }

        // Enforce 1 active/unfinalized application at a time so adopters focus on one pet before applying for another
        $openOtherApp = AdoptionApplication::where(function ($q) use ($user, $applicantEmail) {
                if ($user && !empty($user->email)) {
                    $q->where('applicant_email', $user->email);
                } elseif (!empty($applicantEmail)) {
                    $q->where('applicant_email', $applicantEmail);
                }
            })
            ->where(function ($q) {
                $q->whereIn('status', ['pending', 'under_review'])
                    ->orWhere(function ($sub) {
                        $sub->where('status', 'approved')
                            ->whereNull('documents_verified_at');
                    });
            })
            ->with('pet')
            ->first();

        if ($openOtherApp) {
            $openPetName = $openOtherApp->pet?->name ?: "Pet #{$openOtherApp->pet_id}";
            return response()->json([
                'success' => false,
                'message' => "You already have an active adoption application in progress for {$openPetName}. Please await shelter review or finish your current adoption before applying for another companion.",
                'application_id' => $openOtherApp->id,
                'status' => $openOtherApp->status,
            ], 422);
        }

        // Fallback to saved AdopterPreference if living/pet questions are omitted
        $preference = null;
        if ($user) {
            $preference = AdopterCompatibilityProfile::where('user_id', $user->id)->first();
        }

        $homeType = $request->input('home_type');
        if (empty($homeType) && $preference?->living_environment) {
            $homeTypeMap = [
                'apartment'       => 'Apartment / Condo',
                'house_with_yard' => 'House with Yard',
                'house_no_yard'   => 'House (No Yard)',
            ];
            $homeType = $homeTypeMap[$preference->living_environment] ?? ucfirst(str_replace('_', ' ', $preference->living_environment));
        }

        $hasOtherPets = null;
        if ($request->has('has_other_pets') && $request->input('has_other_pets') !== null && $request->input('has_other_pets') !== '') {
            $hasOtherPets = filter_var($request->has_other_pets, FILTER_VALIDATE_BOOLEAN);
        } elseif ($preference && $preference->has_other_pets !== null) {
            $hasOtherPets = (bool) $preference->has_other_pets;
        }

        $hasExperience = null;
        if ($request->has('has_experience') && $request->input('has_experience') !== null && $request->input('has_experience') !== '') {
            $hasExperience = filter_var($request->has_experience, FILTER_VALIDATE_BOOLEAN);
        } elseif ($preference && !empty($preference->pet_experience)) {
            $hasExperience = ($preference->pet_experience === 'experienced');
        }

        $messageParts = [];
        if ($request->filled('id_type')) {
            $messageParts[] = "Valid ID Type: " . $request->id_type;
        }
        if ($request->filled('proposed_pet_name')) {
            $messageParts[] = "Proposed Pet Name: " . $request->proposed_pet_name;
        }
        if ($request->filled('address')) {
            $messageParts[] = "Address: " . $request->address;
        }
        if (!empty($homeType)) {
            $messageParts[] = "Home Type: " . $homeType;
        }
        $homeOwnership = $request->input('home_ownership', 'owned');
        if ($homeOwnership === 'rented') {
            $messageParts[] = "Housing Status: Rented / Tenant";
            if ($request->filled('landlord_name')) {
                $messageParts[] = "Landlord Name: " . $request->input('landlord_name');
            }
            if ($request->filled('landlord_phone')) {
                $messageParts[] = "Landlord Contact Phone: " . $request->input('landlord_phone');
            }
        } else {
            $messageParts[] = "Housing Status: Owned Property";
        }

        $empStatus = $request->input('employment_status', 'employed');
        $occOrProgram = $request->input('occupation_or_program');
        $empOrSchool = $request->input('employer_or_school');

        $empStatusLabels = [
            'student'       => 'Student',
            'employed'      => 'Employed',
            'self_employed' => 'Self-Employed / Freelancer',
            'unemployed'    => 'Not Employed / Dependent',
        ];
        $empLabel = $empStatusLabels[$empStatus] ?? ucfirst($empStatus);
        $messageParts[] = "Employment Status: " . $empLabel;
        if ($empStatus === 'student') {
            if (!empty($empOrSchool)) {
                $messageParts[] = "School / University: " . $empOrSchool;
            }
            if (!empty($occOrProgram)) {
                $messageParts[] = "Course & Year Level: " . $occOrProgram;
            }
        } elseif ($empStatus === 'employed') {
            if (!empty($occOrProgram)) {
                $messageParts[] = "Occupation / Role: " . $occOrProgram;
            }
            if (!empty($empOrSchool)) {
                $messageParts[] = "Employer / Company: " . $empOrSchool;
            }
        } elseif ($empStatus === 'self_employed') {
            if (!empty($occOrProgram)) {
                $messageParts[] = "Nature of Business / Work: " . $occOrProgram;
            }
        } elseif ($empStatus === 'unemployed') {
            if (!empty($occOrProgram)) {
                $messageParts[] = "Support Source / Guarantor: " . $occOrProgram;
            }
        }

        // Retrieve lifestyle answers directly from Adopter Compatibility Quiz profile
        $quizProfile = $user ? \App\Models\AdopterCompatibilityProfile::where('user_id', $user->id)->first() : null;
        if ($hasOtherPets === null && $quizProfile) {
            $hasOtherPets = (bool)$quizProfile->has_other_pets;
        }
        if ($hasExperience === null && $quizProfile) {
            $hasExperience = $quizProfile->pet_experience === 'experienced' || $hasOtherPets;
        }

        if ($hasOtherPets !== null) {
            $messageParts[] = "Has Other Pets: " . ($hasOtherPets ? 'Yes' : 'No');
            $details = $request->input('other_pets_details');
            if ($hasOtherPets && !empty($details)) {
                $messageParts[] = "Other Pets Details: " . $details;
            }
        }
        if ($hasExperience !== null || $hasOtherPets) {
            $effectiveExp = $hasOtherPets ? true : (bool)$hasExperience;
            $messageParts[] = "Has Pet Experience: " . ($effectiveExp ? 'Yes' : 'No');
        }
        if ($request->filled('reason')) {
            $messageParts[] = "Reason for Adoption:\n" . $request->reason;
        }

        $fullMessage = implode("\n", $messageParts);

        $validIdPath = null;
        if ($request->hasFile('valid_id')) {
            $validIdPath = $request->file('valid_id')->store('documents', 'public');
        }

        $barangayCertPath = null;
        if ($request->hasFile('barangay_certificate')) {
            $barangayCertPath = $request->file('barangay_certificate')->store('documents', 'public');
        }

        // Extract or record address to adopters_profile
        $adopterAddress = $validated['address'] ?? null;
        $adopterPhone = $validated['phone'] ?? null;
        if (!empty($user?->email)) {
            $existingProf = AdoptersProfile::where('email', $user->email)->first();
            $profStatus = $existingProf?->status ?? 'active';

            AdoptersProfile::updateOrCreate(
                ['email' => $user->email],
                [
                    'user_id'               => $user->id,
                    'adopter_code'          => sprintf('ADP-%04d', $user->id),
                    'full_name'             => $user->name,
                    'phone'                 => $adopterPhone ?: ($existingProf?->phone ?? null),
                    'address'               => $adopterAddress ?: $existingProf?->address,
                    'city'                  => $existingProf?->city ?: 'Cagayan de Oro City',
                    'province'              => $existingProf?->province ?: 'Misamis Oriental',
                    'employment_status'     => $empStatus,
                    'occupation_or_program' => $occOrProgram,
                    'employer_or_school'    => $empOrSchool,
                    'status'                => $profStatus,
                ]
            );
        }

        $source = 'recommendation';
        $batchRef = count($petIds) > 1 ? 'BATCH-' . strtoupper(\Illuminate\Support\Str::random(8)) : null;

        $scoresMap = [];
        if ($request->filled('compatibility_scores')) {
            $rawScores = $request->input('compatibility_scores');
            $scoresMap = is_string($rawScores) ? (json_decode($rawScores, true) ?: []) : (is_array($rawScores) ? $rawScores : []);
        }

        $namesMap = [];
        if ($request->filled('proposed_pet_names')) {
            $rawNames = $request->input('proposed_pet_names');
            $namesMap = is_string($rawNames) ? (json_decode($rawNames, true) ?: []) : (is_array($rawNames) ? $rawNames : []);
        }

        $createdApps = [];
        \Illuminate\Support\Facades\DB::transaction(function () use (
            $petIds, $request, $applicantEmail, $homeOwnership, $fullMessage,
            $batchRef, $validIdPath, $barangayCertPath, $source, $scoresMap,
            $namesMap, $empStatus, $occOrProgram, $empOrSchool, &$createdApps
        ) {
            foreach ($petIds as $pid) {
                $compScore = null;
                if (isset($scoresMap[$pid])) {
                    $compScore = (float)$scoresMap[$pid];
                } elseif (isset($scoresMap[(string)$pid])) {
                    $compScore = (float)$scoresMap[(string)$pid];
                } elseif ($request->filled('compatibility_score')) {
                    $compScore = (float)$request->input('compatibility_score');
                }

                $propName = $namesMap[$pid] ?? ($namesMap[(string)$pid] ?? $request->input('proposed_pet_name'));
                $appMsg = $fullMessage;
                if ($propName && !str_contains($appMsg, 'Proposed Pet Name:')) {
                    $appMsg .= "\nProposed Pet Name: " . $propName;
                }
                if ($batchRef) {
                    $appMsg .= "\nMulti-Pet Application Group: " . $batchRef;
                }

                $app = AdoptionApplication::create([
                    'pet_id'                    => $pid,
                    'applicant_name'            => $request->full_name,
                    'applicant_email'           => $applicantEmail ?: ($request->email ?? 'adopter@email.com'),
                    'applicant_phone'           => $request->phone,
                    'id_type'                   => $request->input('id_type', 'Philippine National ID (PhilSys)'),
                    'home_ownership'            => $homeOwnership,
                    'landlord_name'             => ($homeOwnership === 'rented') ? $request->input('landlord_name') : null,
                    'landlord_phone'            => ($homeOwnership === 'rented') ? $request->input('landlord_phone') : null,
                    'employment_status'         => $empStatus,
                    'occupation_or_program'     => $occOrProgram,
                    'employer_or_school'        => $empOrSchool,
                    'message'                   => trim($appMsg),
                    'valid_id_path'             => $validIdPath,
                    'barangay_certificate_path' => $barangayCertPath,
                    'status'                    => 'pending',
                    'application_source'        => $source,
                    'compatibility_score'       => $compScore,
                ]);

                $createdApps[] = $app;
            }
        });

        \App\Services\AdminNotificationService::clearCache();

        $firstApp = $createdApps[0];
        $petNames = collect($createdApps)->map(fn($a) => $targetPets->get($a->pet_id)?->name ?: "Pet #{$a->pet_id}")->implode(', ');

        return response()->json([
            'success' => true,
            'message' => count($createdApps) > 1
                ? "Adoption applications submitted successfully for {$petNames}."
                : "Adoption application submitted successfully for {$petNames}.",
            'count'   => count($createdApps),
            'data'    => [
                'id'           => $firstApp->id,
                'status'       => $firstApp->status,
                'created_at'   => $firstApp->created_at->format('Y-m-d H:i:s'),
                'batch_id'     => $batchRef,
                'applications' => collect($createdApps)->map(fn($a) => [
                    'id'                  => $a->id,
                    'pet_id'              => $a->pet_id,
                    'status'              => $a->status,
                    'compatibility_score' => $a->compatibility_score,
                ]),
            ],
        ], 201);
    }

    public function myApplications(Request $request): JsonResponse
    {
        $user = $request->user();

        $rootUrl = $request->getSchemeAndHttpHost();
        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();
        $currentMonthLabel = now()->format('F Y');
        $adopterProfile = \App\Models\AdoptersProfile::where('email', $user->email)->first();

        $rawApps = AdoptionApplication::with('pet', 'staff')
            ->where('applicant_email', $user->email)
            ->get();
        $appIds = $rawApps->pluck('id')->all();
        $petIds = $rawApps->pluck('pet_id')->filter()->unique()->all();

        $medicalLogsByPet = ! empty($petIds)
            ? \App\Models\MedicalLog::whereIn('pet_id', $petIds)
                ->orderByDesc('date')
                ->orderByDesc('id')
                ->get()
                ->groupBy('pet_id')
            : collect();

        $allUpdates = \App\Models\PetHealthUpdate::where(function ($q) use ($user, $appIds) {
                $q->where('user_id', $user->id);
                if (!empty($appIds)) {
                    $q->orWhereIn('adoption_application_id', $appIds);
                }
            })
            ->orderByDesc('check_in_date')
            ->orderByDesc('created_at')
            ->get();

        $routineUpdatesByApp = $allUpdates
            ->where('health_status', '!=', 'deceased')
            ->groupBy('adoption_application_id');
        $deceasedUpdatesByApp = $allUpdates
            ->where('health_status', 'deceased')
            ->groupBy('adoption_application_id');
        $deceasedUpdatesByPet = $allUpdates
            ->where('health_status', 'deceased')
            ->groupBy('pet_id');

        $applications = $rawApps
            ->sortBy([
                function ($app) {
                    $isPetAdopted = $app->pet && $app->pet->status === 'adopted';
                    $isAdoptedByOther = $isPetAdopted && ! $app->is_finalized;
                    $isReturned = $app->status === 'returned';
                    $isArchived = ($app->status === 'rejected' || $isReturned || $isAdoptedByOther || (bool)$app->is_archived_due_to_adoption);

                    if ($isArchived) {
                        return 4; // Archived at bottom
                    }

                    if ($app->status === 'approved') {
                        // Highest priority: accepted application requiring contract pre-signing
                        if (empty($app->signature_path)) {
                            return 0;
                        }
                        // Pre-signed scheduled pickup
                        return $app->is_finalized ? 2 : 1;
                    }

                    return 3; // Pending / Under Review
                },
                ['updated_at', 'desc'],
                ['created_at', 'desc'],
            ])
            ->values()
            ->map(function ($app) use ($rootUrl, $routineUpdatesByApp, $deceasedUpdatesByApp, $deceasedUpdatesByPet, $medicalLogsByPet, $adopterProfile, $monthStart, $monthEnd, $currentMonthLabel) {
                $pet = $app->pet;
                $photoUrl = null;
                if ($pet && $pet->photo_path) {
                    if (str_starts_with($pet->photo_path, 'http')) {
                        $photoUrl = $pet->photo_path;
                    } else {
                        $photoUrl = $rootUrl . '/storage/' . ltrim($pet->photo_path, '/');
                    }
                }

                $isApproved = $app->status === 'approved';
                $isReturned = $app->status === 'returned';
                $isPetAdopted = $pet && $pet->status === 'adopted';
                $isAdoptedByOther = $isPetAdopted && ! $app->is_finalized;
                $isArchived = ($app->status === 'rejected' || $isReturned || $isAdoptedByOther || (bool)$app->is_archived_due_to_adoption);
                $isFinalizedActive = !$isReturned && (bool)$app->is_finalized;

                $proposedName = null;
                if ($app->message && preg_match('/Proposed Pet Name:\s*([^\r\n]+)/i', $app->message, $matches)) {
                    $proposedName = trim($matches[1]);
                    if (strtolower($proposedName) === 'adopted pet') {
                        $proposedName = null;
                    }
                }

                $shelterPetId = $pet ? $pet->id : (int)$app->pet_id;
                $shelterPetCode = 'Pet no. ' . $shelterPetId;

                // If adopter proposed a custom name, that is the adopted pet's name.
                // Otherwise use the pet's existing name if set and not empty.
                // If neither, default to the official shelter code ("Pet no. <id>").
                $existingPetName = ($pet && !empty($pet->name) && strtolower($pet->name) !== 'adopted pet') ? $pet->name : null;
                $adoptedPetName = $proposedName ?: ($existingPetName ?: $shelterPetCode);

                $rawPetName = trim((string)($pet?->name ?? ''));
                $isGenericPetName = empty($rawPetName) || (bool)preg_match('/^pet\s*(no\.?|#)?\s*\d+$/i', $rawPetName);
                $requiresNaming = (bool)($app->is_finalized && $isGenericPetName);

                $sigUrl = $app->signature_path ? (str_starts_with($app->signature_path, 'http') ? $app->signature_path : $rootUrl . '/storage/' . ltrim($app->signature_path, '/')) : null;
                $staffSigUrl = $app->staff_signature_url;

                $deceasedUpdate = $deceasedUpdatesByApp->get($app->id)?->first();
                if (! $deceasedUpdate && $pet && ($isApproved || $pet->status === 'deceased') && ! $isReturned) {
                    $deceasedUpdate = $deceasedUpdatesByPet->get($pet->id)?->first();
                }

                $appRoutineUpdates = $routineUpdatesByApp->get($app->id, collect());
                $adoptedAtRef = $app->documents_verified_at ?? $app->approved_at ?? $app->signed_at ?? $app->created_at;
                $adoptedThisMonth = $isFinalizedActive && $adoptedAtRef && $adoptedAtRef->copy()->toDateString() >= $monthStart;
                $firstMonthlyUpdateMonthLabel = $adoptedAtRef
                    ? $adoptedAtRef->copy()->startOfMonth()->addMonth()->format('F Y')
                    : now()->startOfMonth()->addMonth()->format('F Y');

                $petMedicalLogs = $medicalLogsByPet->get($app->pet_id, collect());
                $extVaccinationLogs = $petMedicalLogs
                    ->where('is_external', true)
                    ->where('category', 'vaccination')
                    ->values();
                $verifiedVaccinationLogs = $petMedicalLogs
                    ->where('category', 'vaccination')
                    ->filter(fn ($l) => ! $l->is_external || $l->verification_status === 'verified')
                    ->values();
                $latestExtVax = $extVaccinationLogs->first();
                $latestVerifiedVax = $verifiedVaccinationLogs->first();
                $hasPendingExtVax = $extVaccinationLogs->contains(fn ($l) => $l->verification_status === 'pending');
                $hasVerifiedExtVax = $extVaccinationLogs->contains(fn ($l) => $l->verification_status === 'verified');

                $vaccinationUpdateStatus = 'none';
                if ($hasPendingExtVax) {
                    $vaccinationUpdateStatus = 'pending_review';
                } elseif ($hasVerifiedExtVax) {
                    $vaccinationUpdateStatus = 'verified';
                } elseif ($latestExtVax?->verification_status === 'rejected') {
                    $vaccinationUpdateStatus = 'rejected';
                } elseif ($latestVerifiedVax !== null) {
                    $vaccinationUpdateStatus = 'shelter_recorded';
                }

                $vaxRefLog = $hasPendingExtVax
                    ? $extVaccinationLogs->firstWhere('verification_status', 'pending')
                    : ($hasVerifiedExtVax
                        ? $extVaccinationLogs->firstWhere('verification_status', 'verified')
                        : ($latestExtVax ?: $latestVerifiedVax));
                $latestMonthlyUpdate = $appRoutineUpdates->first();
                $currentMonthUpdate = $appRoutineUpdates->first(function ($update) use ($monthStart, $monthEnd) {
                    $checkInStr = $update->check_in_date
                        ? $update->check_in_date->toDateString()
                        : ($update->created_at ? $update->created_at->toDateString() : '');
                    return $checkInStr >= $monthStart && $checkInStr <= $monthEnd;
                });

                return [
                    'id'               => $app->id,
                    'pet_id'           => (int)$app->pet_id,
                    'petId'            => (int)$app->pet_id,
                    'shelterPetId'     => $shelterPetId,
                    'shelterPetCode'   => $shelterPetCode,
                    'shelter_id'       => $shelterPetId,
                    'shelter_code'     => $shelterPetCode,
                    'pet'              => $pet ? [
                        'id'           => (int)$pet->id,
                        'name'         => $adoptedPetName,
                        'shelter_id'   => (int)$pet->id,
                        'shelter_code' => $shelterPetCode,
                        'type'         => $pet->type,
                        'breed'        => $pet->breed,
                        'photo_url'    => $photoUrl,
                        'is_neutered'  => (bool) ($pet->is_neutered || $app->kapon_status === 'completed' || $app->kapon_status === 'not_required'),
                    ] : null,
                    'petName'          => $adoptedPetName,
                    'adoptedPetName'   => $adoptedPetName,
                    'proposedName'     => $proposedName,
                    'petBreed'         => $pet ? ($pet->breed ?: 'Mixed') : 'N/A',
                    'petType'          => $pet ? ucfirst($pet->type ?: 'Dog') : 'N/A',
                    'petImage'         => $photoUrl ?: 'https://images.unsplash.com/photo-1543466835-00a7907e9de1?w=400&q=80',
                    'dateApplied'      => $app->created_at ? $app->created_at->format('M d, Y') : '',
                    'status'           => $app->status,
                    'display_status'   => $app->display_status,
                    'displayStatus'    => $app->display_status,
                    'is_returned'      => $isReturned,
                    'returned_at'      => $app->returned_at ? $app->returned_at->format('M d, Y') : null,
                    'return_reason'    => $app->return_reason,
                    'isAdoptedByOther' => $isAdoptedByOther,
                    'is_archived'      => $isArchived,
                    'isArchived'       => $isArchived,
                    'is_archived_due_to_adoption' => (bool)$app->is_archived_due_to_adoption,
                    'pet_status'       => $pet?->status,
                    'is_deceased'      => ($pet?->status === 'deceased') || ($deceasedUpdate !== null),
                    'deceased_report_id'       => $deceasedUpdate?->id,
                    'deceased_report_status'   => $deceasedUpdate?->status,
                    'deceased_review_decision' => $deceasedUpdate?->review_decision,
                    'deceased_staff_remarks'   => $deceasedUpdate?->staff_remarks,
                    'deceased_reviewed_at'     => $deceasedUpdate?->reviewed_at ? $deceasedUpdate->reviewed_at->format('M d, Y h:i A') : null,
                    'deceased_reviewed_iso'    => $deceasedUpdate?->reviewed_at ? $deceasedUpdate->reviewed_at->toIso8601String() : null,
                    'adopter_account_status'   => $adopterProfile?->status,
                    'scheduledAt'      => ($isApproved && $app->scheduled_at) ? $app->scheduled_at->format('l, M d, Y') : null,
                    'scheduledRaw'     => ($isApproved && $app->scheduled_at) ? $app->scheduled_at->format('Y-m-d H:i:s') : null,
                    'eventLocation'    => $isApproved ? $app->event_location : null,
                    'eventNotes'       => $isApproved ? $app->event_notes : null,
                    'rejection_reason' => $app->rejection_reason ?? $app->evaluation_notes,
                    'rejectionReason'  => $app->rejection_reason ?? $app->evaluation_notes,
                    'signature_url'    => $sigUrl,
                    'staff_signature_url' => $staffSigUrl,
                    'valid_id_url'     => $app->valid_id_url,
                    'barangay_certificate_url' => $app->barangay_certificate_url,
                    'signed_at'        => $app->signed_at ? $app->signed_at->format('M d, Y h:i A') : null,
                    'is_signed'        => !empty($app->signature_path),
                    'is_pre_signed'    => !empty($app->signature_path),
                    'is_finalized'     => $isFinalizedActive,
                    'isFinalized'      => $isFinalizedActive,
                    'requires_naming'  => !$isReturned && $requiresNaming,
                    'requiresNaming'   => !$isReturned && $requiresNaming,
                    'contract_unlocked'=> $isFinalizedActive,
                    'contractUnlocked' => $isFinalizedActive,
                    'documents_verified' => !empty($app->documents_verified_at),
                    'documentsVerified'  => !empty($app->documents_verified_at),
                    'documents_verified_at' => $app->documents_verified_at ? $app->documents_verified_at->format('M d, Y h:i A') : null,
                    'signature_required' => $isApproved && empty($app->signature_path),
                    'home_ownership'      => $app->home_ownership,
                    'homeOwnership'       => $app->home_ownership,
                    'employment_status'   => $app->employment_status,
                    'employmentStatus'    => $app->employment_status,
                    'is_student'          => (strtolower($app->employment_status ?? '') === 'student') || str_contains(strtolower($app->id_type ?? ''), 'student') || str_contains(strtolower($app->id_type ?? ''), 'cor'),
                    'isStudent'           => (strtolower($app->employment_status ?? '') === 'student') || str_contains(strtolower($app->id_type ?? ''), 'student') || str_contains(strtolower($app->id_type ?? ''), 'cor'),
                    'application_source'  => $app->application_source,
                    'applicationSource'   => $app->application_source,
                    'compatibility_score' => $app->compatibility_score,
                    'compatibilityScore'  => $app->compatibility_score,
                    'kapon_status'        => $app->kapon_status ?: ($pet?->is_neutered ? 'not_required' : 'awaiting_schedule'),
                    'kapon_scheduled_date'=> $app->kapon_scheduled_date ? $app->kapon_scheduled_date->format('M d, Y h:i A') : null,
                    'kapon_scheduled_raw' => $app->kapon_scheduled_date ? $app->kapon_scheduled_date->toIso8601String() : null,
                    'kapon_venue'         => $app->kapon_venue,
                    'kapon_instructions'  => $app->kapon_instructions,
                    'kapon_completed_at'  => $app->kapon_completed_at ? $app->kapon_completed_at->format('M d, Y') : null,
                    'kapon_attending_vet' => $app->kapon_attending_vet,
                    'is_neutered'         => (bool) ($pet?->is_neutered || $app->kapon_status === 'completed' || $app->kapon_status === 'not_required'),
                    'current_month_label'                 => $currentMonthLabel,
                    'adopted_this_month'                  => $adoptedThisMonth,
                    'first_monthly_update_month_label'    => $firstMonthlyUpdateMonthLabel,
                    'monthly_update_due_this_month'       => $isFinalizedActive && ! $adoptedThisMonth && ($currentMonthUpdate === null),
                    'monthly_update_submitted_this_month' => $currentMonthUpdate !== null,
                    'current_month_update_date'           => $currentMonthUpdate?->check_in_date?->format('M d, Y'),
                    'current_month_update_status'         => $currentMonthUpdate?->health_status,
                    'last_monthly_update_date'            => $latestMonthlyUpdate?->check_in_date?->format('M d, Y'),
                    'last_monthly_update_status'          => $latestMonthlyUpdate?->health_status,
                    'monthly_updates_count'               => $appRoutineUpdates->count(),
                    'vaccination_update_status'           => $vaccinationUpdateStatus,
                    'vaccination_updated_by_adopter'      => $hasPendingExtVax || $hasVerifiedExtVax,
                    'latest_vaccination_name'             => $vaxRefLog?->vaccine_name,
                    'latest_vaccination_date'             => $vaxRefLog?->date?->format('M d, Y'),
                    'latest_vaccination_clinic'           => $vaxRefLog?->clinic_name,
                    'latest_vaccination_next_due'         => $latestVerifiedVax?->next_due_date?->format('M d, Y'),
                    'updated_at'       => $app->updated_at ? $app->updated_at->toIso8601String() : null,
                    'created_at'       => $app->created_at ? $app->created_at->toIso8601String() : null,
                ];
            });

        return response()->json([
            'success' => true,
            'data'    => $applications,
        ]);
    }

    public function signContract(Request $request, $id): JsonResponse
    {
        $request->validate([
            'signature_data'      => ['nullable', 'string'],
            'use_saved_signature' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $application = AdoptionApplication::with('pet')->findOrFail($id);

        if ($application->applicant_email !== $user->email) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized action.',
            ], 403);
        }

        if (!in_array($application->status, ['approved', 'adopted'])) {
            return response()->json([
                'success' => false,
                'message' => 'Signing is only allowed for approved or adopted applications.',
            ], 400);
        }

        // Case A: Using on-record saved signature (Option 1)
        if ($request->boolean('use_saved_signature') || empty($request->input('signature_data'))) {
            $savedPath = $user->digital_signature_path;
            if (empty($savedPath)) {
                $profile = \App\Models\AdoptersProfile::where('email', $user->email)->first();
                $savedPath = $profile ? $profile->digital_signature_path : null;
            }

            if (!empty($savedPath) && \Illuminate\Support\Facades\Storage::disk('public')->exists($savedPath)) {
                $application->update([
                    'signature_path' => $savedPath,
                    'signed_at'      => now(),
                ]);

                return response()->json([
                    'success'       => true,
                    'message'       => 'Adoption contract signed successfully using your on-record signature.',
                    'signature_url' => $application->signature_url,
                    'signed_at'     => $application->signed_at->format('M d, Y h:i A'),
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'No saved digital signature on record. Please draw your signature.',
            ], 422);
        }

        // Case B: Newly drawn signature
        $sigData = $request->signature_data;
        if (preg_match('/^data:image\/(\w+);base64,/', $sigData, $type)) {
            $sigData = substr($sigData, strpos($sigData, ',') + 1);
        }
        $decoded = base64_decode($sigData);
        if (!$decoded) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid signature image data.',
            ], 422);
        }

        $fileName = 'signatures/sig_app_' . $application->id . '_' . time() . '.png';
        \Illuminate\Support\Facades\Storage::disk('public')->put($fileName, $decoded);

        // 1. Update Adoption Application
        $application->update([
            'signature_path' => $fileName,
            'signed_at'      => now(),
        ]);

        // 2. Auto-sync to AdoptersProfile
        \App\Models\AdoptersProfile::updateOrCreate(
            ['email' => $user->email],
            [
                'user_id'                => $user->id,
                'adopter_code'           => sprintf('ADP-%04d', $user->id),
                'full_name'              => $user->name,
                'digital_signature_path' => $fileName,
                'status'                 => 'active',
            ]
        );

        return response()->json([
            'success'       => true,
            'message'       => 'Adoption contract signed and saved to your profile successfully!',
            'signature_url' => asset('storage/' . $fileName),
            'signed_at'     => $application->signed_at->format('M d, Y h:i A'),
        ]);
    }

    public function updateUserSignature(Request $request): JsonResponse
    {
        $request->validate([
            'signature_data' => ['required', 'string'],
        ]);

        $user = $request->user();
        $sigData = $request->signature_data;
        if (preg_match('/^data:image\/(\w+);base64,/', $sigData, $type)) {
            $sigData = substr($sigData, strpos($sigData, ',') + 1);
        }
        $decoded = base64_decode($sigData);
        if (!$decoded) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid signature image data.',
            ], 422);
        }

        $fileName = 'signatures/sig_user_' . $user->id . '_' . time() . '.png';
        \Illuminate\Support\Facades\Storage::disk('public')->put($fileName, $decoded);

        \App\Models\AdoptersProfile::updateOrCreate(
            ['email' => $user->email],
            [
                'user_id'                => $user->id,
                'adopter_code'           => sprintf('ADP-%04d', $user->id),
                'full_name'              => $user->name,
                'digital_signature_path' => $fileName,
                'status'                 => 'active',
            ]
        );

        return response()->json([
            'success'               => true,
            'message'               => 'Digital signature updated successfully.',
            'digital_signature_url' => asset('storage/' . $fileName),
        ]);
    }

    public function vaccineReminders(Request $request): JsonResponse
    {
        $user = $request->user();

        $petIds = AdoptionApplication::where('applicant_email', $user->email)
            ->where('status', '!=', 'returned')
            ->where(function ($q) {
                $q->where(function ($finalized) {
                    $finalized->whereNotNull('staff_signature_path')
                        ->whereNotNull('documents_verified_at');
                })->orWhereIn('status', ['approved', 'adopted']);
            })
            ->pluck('pet_id')
            ->unique()
            ->values();

        if ($petIds->isEmpty()) {
            return response()->json(['success' => true, 'data' => []]);
        }

        $today = now()->startOfDay();
        $windowStart = $today->copy()->subDays(60);
        $windowEnd = $today->copy()->addDays(30);

        $reminders = \App\Models\MedicalLog::with('pet')
            ->whereIn('pet_id', $petIds)
            ->where(function ($q) {
                $q->where('is_external', false)
                  ->orWhere('verification_status', 'verified');
            })
            ->whereNotNull('next_due_date')
            ->whereDate('next_due_date', '>=', $windowStart)
            ->whereDate('next_due_date', '<=', $windowEnd)
            ->orderBy('next_due_date', 'asc')
            ->get()
            ->map(function ($log) use ($today) {
                $daysUntil = (int) $today->diffInDays($log->next_due_date, false);
                $isOverdue = $log->next_due_date->lt($today);
                $pet = $log->pet;

                return [
                    'log_id'          => $log->id,
                    'pet_id'          => $log->pet_id,
                    'pet_name'        => ($pet && !empty($pet->name)) ? $pet->name : ('Pet no. ' . $log->pet_id),
                    'category'        => ucfirst(str_replace('_', ' ', $log->category ?? 'checkup')),
                    'next_due_date'   => $log->next_due_date->format('Y-m-d'),
                    'next_due_label'  => $log->next_due_date->format('M d, Y'),
                    'days_until_due'  => $daysUntil,
                    'is_overdue'      => $isOverdue,
                ];
            });

        return response()->json([
            'success' => true,
            'data'    => $reminders,
        ]);
    }
    public function storeHealthUpdate(Request $request): JsonResponse
    {
        $isDeceased = $request->health_status === 'deceased';

        $rules = [
            'application_id' => ['required', 'exists:adoption_applications,id'],
            'photo'          => [$isDeceased ? 'nullable' : 'required', 'image', 'mimes:jpeg,png,jpg,webp', 'max:10240'],
            'health_status'  => ['required', 'in:healthy,minor_issue,under_treatment,deceased'],
            'weight'         => ['nullable', 'numeric', 'min:0', 'max:200'],
            'notes'          => [$isDeceased ? 'required' : 'nullable', 'string', $isDeceased ? 'min:10' : 'nullable', 'max:2000'],
        ];

        $messages = [
            'notes.required' => 'Please provide an explanation of what happened to the pet.',
            'notes.min'      => 'Please provide a detailed explanation of what happened (at least 10 characters).',
        ];

        $request->validate($rules, $messages);

        $user = $request->user();
        $application = AdoptionApplication::findOrFail($request->application_id);

        if ($application->applicant_email !== $user->email) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized action.',
            ], 403);
        }

        if ($application->pet?->status === 'deceased' || $application->pet?->healthUpdates()->where('health_status', 'deceased')->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'This pet is already officially recorded as deceased.',
            ], 422);
        }

        $photoPath = null;
        if ($request->hasFile('photo')) {
            $photoPath = $request->file('photo')->store('health_updates', 'public');
        } elseif ($isDeceased) {
            $photoPath = $application->pet?->photo_path ?: '';
        }

        $healthUpdate = \App\Models\PetHealthUpdate::create([
            'adoption_application_id' => $application->id,
            'pet_id'                  => $application->pet_id,
            'user_id'                 => $user->id,
            'photo_path'              => $photoPath ?: '',
            'health_status'           => $request->health_status,
            'weight'                  => $isDeceased ? null : $request->weight,
            'notes'                   => $request->notes,
            'check_in_date'           => now()->toDateString(),
            'status'                  => $isDeceased ? 'memorial_recorded' : 'submitted',
            'review_decision'         => $isDeceased ? 'pending' : null,
        ]);

        if ($isDeceased) {
            $application->pet?->update(['status' => 'deceased']);
        }

        \App\Services\AdminNotificationService::clearCache();

        return response()->json([
            'success' => true,
            'message' => $isDeceased
                ? 'Life event report submitted and queued for CAWS shelter staff review.'
                : 'Health check-in submitted successfully.',
            'data'    => [
                'id'            => $healthUpdate->id,
                'photo_url'     => $healthUpdate->photo_url,
                'health_status' => $healthUpdate->health_status,
                'weight'        => $healthUpdate->weight,
                'notes'         => $healthUpdate->notes,
                'check_in_date' => $healthUpdate->check_in_date->format('M d, Y'),
                'created_at'    => $healthUpdate->created_at->toIso8601String(),
            ],
        ], 201);
    }

    public function getHealthUpdates(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = \App\Models\PetHealthUpdate::where('user_id', $user->id);

        if ($request->filled('application_id')) {
            $query->where('adoption_application_id', $request->application_id);
        }

        $updates = $query->latest('check_in_date')->get()->map(function ($item) {
            return [
                'id'                      => $item->id,
                'adoption_application_id' => $item->adoption_application_id,
                'pet_id'                  => $item->pet_id,
                'photo_url'               => $item->photo_url,
                'health_status'           => $item->health_status,
                'weight'                  => $item->weight,
                'notes'                   => $item->notes,
                'check_in_date'           => $item->check_in_date ? $item->check_in_date->format('M d, Y') : '',
                'check_in_date_raw'       => $item->check_in_date ? $item->check_in_date->format('Y-m-d') : '',
                'status'                  => $item->status,
                'staff_remarks'           => $item->staff_remarks,
                'review_decision'         => $item->review_decision,
                'reviewed_at'             => $item->reviewed_at ? $item->reviewed_at->format('M d, Y') : null,
                'created_at'              => $item->created_at ? $item->created_at->toIso8601String() : null,
            ];
        });

        return response()->json([
            'success' => true,
            'data'    => $updates,
        ]);
    }

    public function petMedicalPassport(Request $request, $id): JsonResponse
    {
        $user = $request->user();
        $pet = Pet::with(['medicalLogs.creator', 'medicalLogs.verifier'])->findOrFail($id);

        $isStaff = in_array($user->role, ['admin', 'staff']);
        $application = AdoptionApplication::where('pet_id', $pet->id)
            ->where('applicant_email', $user->email)
            ->latest()
            ->first();

        if (!$isStaff && !$application) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. You do not have an adoption record for this pet.',
            ], 403);
        }

        if (!$application) {
            $application = AdoptionApplication::where('pet_id', $pet->id)
                ->whereIn('status', ['approved', 'adopted'])
                ->latest()
                ->first();
        }

        $adopterProfile = null;
        if ($application) {
            $adopterProfile = \App\Models\AdoptersProfile::where('email', $application->applicant_email)->first();
        }
        if (!$adopterProfile && $user->role === 'adopter') {
            $adopterProfile = \App\Models\AdoptersProfile::where('email', $user->email)->first();
        }

        $today = now()->startOfDay();
        $thirtyDaysAhead = $today->copy()->addDays(30)->endOfDay();
        $logs = $pet->medicalLogs
            ->reject(fn ($l) => $l->is_external && $l->verification_status === 'rejected')
            ->sort(function ($a, $b) {
                $dateA = $a->date?->format('Y-m-d') ?? '';
                $dateB = $b->date?->format('Y-m-d') ?? '';
                if ($dateA !== $dateB) {
                    return strcmp($dateB, $dateA);
                }
                return ($b->id ?? 0) <=> ($a->id ?? 0);
            })
            ->values();
        $verifiedLogs = $logs->filter(function ($l) {
            return !$l->is_external || $l->verification_status === 'verified';
        });
        $latestVaccine = $verifiedLogs->where('category', 'vaccination')->first();
        $latestDeworming = $verifiedLogs->where('category', 'deworming')->first();

        $vacDue = $latestVaccine?->next_due_date ? $latestVaccine->next_due_date->copy()->startOfDay() : null;
        $isVacOverdue = $vacDue && $vacDue->lt($today);
        $isVacDueSoon = $vacDue && !$isVacOverdue && $vacDue->lte($thirtyDaysAhead);
        $daysUntilBooster = $vacDue ? (int) $today->diffInDays($vacDue, false) : null;

        $vacStatus = 'Not Vaccinated';
        if ($latestVaccine) {
            if ($isVacOverdue) {
                $vacStatus = 'Booster Overdue';
            } elseif ($isVacDueSoon) {
                $vacStatus = 'Booster Due Soon';
            } else {
                $vacStatus = 'Up to Date';
            }
        }

        $dewormDue = $latestDeworming?->next_due_date ? $latestDeworming->next_due_date->copy()->startOfDay() : null;
        $isDewormOverdue = $dewormDue && $dewormDue->lt($today);
        $isDewormDueSoon = $dewormDue && !$isDewormOverdue && $dewormDue->lte($thirtyDaysAhead);
        $daysUntilDeworm = $dewormDue ? (int) $today->diffInDays($dewormDue, false) : null;

        $dewormStatus = 'Not Dewormed';
        if ($latestDeworming) {
            if ($isDewormOverdue) {
                $dewormStatus = 'Dose Overdue';
            } elseif ($isDewormDueSoon) {
                $dewormStatus = 'Dose Due Soon';
            } else {
                $dewormStatus = 'Up to Date';
            }
        }

        $formattedLogs = $logs->values()->map(function ($log) use ($today, $thirtyDaysAhead) {
            $nextDue = $log->next_due_date ? $log->next_due_date->copy()->startOfDay() : null;
            $isOverdue = $nextDue && $nextDue->lt($today);
            $isDueSoon = $nextDue && !$isOverdue && $nextDue->lte($thirtyDaysAhead);

            return [
                'id'                 => $log->id,
                'category'           => $log->category,
                'category_label'     => ucfirst(str_replace('_', ' ', $log->category)),
                'vaccine_name'       => $log->vaccine_name,
                'date'               => $log->date?->format('Y-m-d'),
                'date_formatted'     => $log->date?->format('M d, Y'),
                'next_due_date'      => $log->next_due_date?->format('Y-m-d'),
                'next_due_formatted' => $log->next_due_date?->format('M d, Y'),
                'administered_by'    => $log->display_administered_by,
                'is_external'          => (bool) $log->is_external,
                'clinic_name'          => $log->clinic_name,
                'proof_photo_url'      => $log->proof_photo_url,
                'verification_status'  => $log->verification_status ?? 'verified',
                'verifier_name'        => $log->verifier?->name,
                'verifier_role'        => $log->verifier ? ucfirst($log->verifier->role ?? 'Staff') : null,
                'verified_at_formatted'=> $log->verified_at?->format('M d, Y'),
                'is_overdue'           => $isOverdue,
                'is_due_soon'        => $isDueSoon,
            ];
        });

        $photoUrl = $pet->photo_path
            ? (str_starts_with($pet->photo_path, 'http') ? $pet->photo_path : asset('storage/' . ltrim($pet->photo_path, '/')))
            : null;

        $cardData = [
            'shelter_info' => [
                'organization'   => 'CDO Animal Welfare Society (CAWS)',
                'address'        => 'Cagayan de Oro City, Philippines',
                'contact_email'  => 'caws.cdo@gmail.com',
                'passport_title' => 'OFFICIAL PET CARD',
                'card_title'     => 'OFFICIAL PET CARD',
                'issued_date'    => now()->format('M d, Y'),
            ],
            'pet' => [
                'id'              => $pet->id,
                'registry_number' => 'CAWS-PET-' . str_pad($pet->id, 5, '0', STR_PAD_LEFT),
                'name'            => !empty($pet->name) ? $pet->name : ('Pet no. ' . $pet->id),
                'type'            => ucfirst($pet->type ?? 'Pet'),
                'breed'           => $pet->breed ?? 'Mixed Breed',
                'age'             => $pet->age ?? 'N/A',
                'gender'          => ucfirst($pet->gender ?? 'Unknown'),
                'color'           => $pet->color ?? 'Standard',
                'photo_url'       => $photoUrl,
                'status'          => $pet->status,
                'is_neutered'     => (bool) $pet->is_neutered,
                'neuter_status'   => $pet->is_neutered ? 'Spayed / Neutered' : 'Intact',
                'medical_history' => $pet->medical_history,
            ],
            'guardian' => [
                'name'               => $application?->applicant_name ?? $adopterProfile?->full_name ?? $user->name,
                'adopter_code'       => $adopterProfile?->adopter_code ?? sprintf('ADP-%04d', $user->id),
                'phone'              => $application?->applicant_phone ?? $adopterProfile?->phone ?? 'N/A',
                'email'              => $application?->applicant_email ?? $adopterProfile?->email ?? $user->email,
                'address'            => $adopterProfile?->address ?? 'Cagayan de Oro City',
                'application_id'     => $application?->id,
                'application_status' => $application?->status,
            ],
            'clinical_summary' => [
                'is_neutered'             => (bool) $pet->is_neutered,
                'neuter_status'           => $pet->is_neutered ? 'Spayed / Neutered' : 'Intact (Kapon Pending)',
                'kapon_status'            => $application?->kapon_status,
                'kapon_scheduled_date'    => $application?->kapon_scheduled_date?->format('M d, Y h:i A'),
                'kapon_venue'             => $application?->kapon_venue,
                'kapon_instructions'      => $application?->kapon_instructions,
                'vaccine_status'          => $vacStatus,
                'is_vaccine_overdue'      => $isVacOverdue,
                'is_vaccine_due_soon'     => $isVacDueSoon,
                'days_until_booster'      => $daysUntilBooster,
                'latest_vaccine_date'     => $latestVaccine?->date?->format('M d, Y'),
                'latest_vaccine_name'     => $latestVaccine?->vaccine_name,
                'next_vaccine_due_date'   => $latestVaccine?->next_due_date?->format('M d, Y'),

                'deworming_status'        => $dewormStatus,
                'is_deworming_overdue'    => $isDewormOverdue,
                'is_deworming_due_soon'   => $isDewormDueSoon,
                'days_until_deworming'    => $daysUntilDeworm,
                'latest_deworming_date'   => $latestDeworming?->date?->format('M d, Y'),
                'latest_deworming_name'   => $latestDeworming?->vaccine_name,
                'next_deworming_due_date' => $latestDeworming?->next_due_date?->format('M d, Y'),

                'total_records_count'     => $logs->count(),
            ],
            'records' => $formattedLogs,
        ];

        return response()->json([
            'success'  => true,
            'passport' => $cardData,
            'pet_card' => $cardData,
        ]);
    }

    public function updatePetName(Request $request, int|string $id): JsonResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:100'],
        ]);

        $user = $request->user();
        $pet = Pet::findOrFail($id);

        // Verify the user has an active application or adoption for this pet
        $application = AdoptionApplication::where('applicant_email', $user->email)
            ->where('pet_id', $pet->id)
            ->whereIn('status', ['approved', 'adopted', 'pending', 'under_review'])
            ->latest()
            ->first();

        if (!$application) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. You do not have an active application or adoption for this pet.',
            ], 403);
        }

        $newName = trim($request->name);

        // 1. Update the Pet's official name in the pets table so all admin/staff web records display it immediately
        $pet->update(['name' => $newName]);

        // 2. Also update or append "Proposed Pet Name: ..." in the application message
        if ($application->message && preg_match('/Proposed Pet Name:\s*([^\n]+)/i', $application->message)) {
            $updatedMessage = preg_replace('/Proposed Pet Name:\s*([^\n]+)/i', 'Proposed Pet Name: ' . $newName, $application->message);
        } else {
            $updatedMessage = "Proposed Pet Name: " . $newName . ($application->message ? ("\n" . $application->message) : "");
        }
        $application->update(['message' => $updatedMessage]);

        return response()->json([
            'success'  => true,
            'message'  => 'Pet name updated successfully.',
            'pet_name' => $newName,
            'pet'      => [
                'id'           => $pet->id,
                'name'         => $pet->name,
                'shelter_id'   => $pet->id,
                'shelter_code' => 'Pet no. ' . $pet->id,
            ],
        ]);
    }

    public function storeExternalMedicalLog(Request $request, $id): JsonResponse
    {
        $user = $request->user();
        $pet = Pet::findOrFail($id);

        $isStaff = in_array($user->role, ['admin', 'staff']);
        $application = AdoptionApplication::where('pet_id', $pet->id)
            ->where('applicant_email', $user->email)
            ->whereIn('status', ['approved', 'adopted'])
            ->latest()
            ->first();

        if (!$isStaff && !$application) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Only the authorized adopter of this pet can submit veterinary health updates.',
            ], 403);
        }

        $request->validate([
            'category'        => ['required', 'string', 'in:vaccination,deworming,checkup,treatment'],
            'vaccine_name'    => ['required_if:category,vaccination,deworming', 'nullable', 'string', 'max:150'],
            'date'            => ['required', 'date', 'before_or_equal:today'],
            'next_due_date'   => ['nullable', 'date', 'after_or_equal:date'],
            'clinic_name'     => ['required', 'string', 'min:3', 'max:255'],
            'veterinarian'    => ['nullable', 'string', 'max:150'],
            'proof_photo'     => ['required', 'image', 'mimes:jpeg,png,jpg,webp', 'max:10240'],
            'notes'           => ['nullable', 'string', 'max:1000'],
        ], [
            'proof_photo.required' => 'Please upload a photo of the veterinary card, booklet, or official receipt.',
            'clinic_name.required' => 'Please provide the name of the private veterinary clinic.',
            'vaccine_name.required_if' => 'Please specify the name of the vaccine or treatment given.',
        ]);

        $proofPath = $request->file('proof_photo')->store('medical_proofs', 'public');

        $administeredBy = trim($request->clinic_name);
        if ($request->filled('veterinarian')) {
            $vetName = trim($request->veterinarian);
            if (!str_starts_with(strtolower($vetName), 'dr.')) {
                $vetName = 'Dr. ' . $vetName;
            }
            $administeredBy .= " ({$vetName})";
        }

        // Next due date: set immediately if recorded by shelter staff; for adopter external submissions, staff sets/schedules the booster upon verification.
        $nextDueDate = null;
        if ($isStaff) {
            $nextDueDate = $request->input('next_due_date');
            if (empty($nextDueDate)) {
                if ($request->category === 'vaccination') {
                    $nextDueDate = \Illuminate\Support\Carbon::parse($request->date)->addYear()->toDateString();
                } elseif ($request->category === 'deworming') {
                    $nextDueDate = \Illuminate\Support\Carbon::parse($request->date)->addMonths(3)->toDateString();
                }
            }
        }

        $vaccineName = trim($request->input('vaccine_name', ''));
        if (empty($vaccineName)) {
            $vaccineName = ucfirst($request->category);
        }

        $verificationStatus = $isStaff ? 'verified' : 'pending';

        $log = MedicalLog::create([
            'pet_id'              => $pet->id,
            'date'                => $request->date,
            'category'            => $request->category,
            'vaccine_name'        => $vaccineName,
            'administered_by'     => $administeredBy,
            'clinic_name'         => $request->clinic_name,
            'next_due_date'       => $nextDueDate,
            'is_external'         => true,
            'proof_photo_path'    => $proofPath,
            'verification_status' => $verificationStatus,
            'verified_by'         => $isStaff ? $user->id : null,
            'verified_at'         => $isStaff ? now() : null,
            'created_by'          => $user->id,
        ]);

        \App\Services\AdminNotificationService::clearCache();

        if (!$isStaff) {
            $petName = $pet->name ?: 'your companion';
            \App\Services\FirebaseNotificationService::sendToUser(
                $user->email,
                'Vaccination Proof Received',
                "We received your vaccination update for {$petName}. Our shelter team will review the veterinary proof and activate the booster schedule.",
                [
                    'type'           => 'vaccination_submitted',
                    'medical_log_id' => (string) $log->id,
                    'pet_id'         => (string) $pet->id,
                ]
            );
        }

        $message = $isStaff 
            ? 'Veterinary record saved and verified successfully.' 
            : 'Veterinary vaccination record submitted for verification. Staff will review the proof and activate the next booster schedule.';

        return response()->json([
            'success' => true,
            'message' => $message,
            'data'    => [
                'id'                  => $log->id,
                'category'            => $log->category,
                'category_label'      => ucfirst(str_replace('_', ' ', $log->category)),
                'vaccine_name'        => $log->vaccine_name,
                'date'                => $log->date?->format('Y-m-d'),
                'date_formatted'      => $log->date?->format('M d, Y'),
                'next_due_date'       => $log->next_due_date?->format('Y-m-d'),
                'next_due_formatted'  => $log->next_due_date?->format('M d, Y'),
                'administered_by'     => $log->administered_by,
                'clinic_name'         => $log->clinic_name,
                'is_external'         => true,
                'proof_photo_url'     => $log->proof_photo_url,
                'verification_status' => $log->verification_status,
            ],
        ], 201);
    }

    public function verifyMedicalLog(Request $request, $id): JsonResponse
    {
        $user = $request->user();
        if (!in_array($user->role, ['admin', 'staff'])) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        $log = MedicalLog::findOrFail($id);
        $log->update([
            'verification_status' => 'verified',
            'verified_by'         => $user->id,
            'verified_at'         => now(),
        ]);

        return response()->json(['success' => true, 'message' => 'Medical record verified successfully.']);
    }
}

