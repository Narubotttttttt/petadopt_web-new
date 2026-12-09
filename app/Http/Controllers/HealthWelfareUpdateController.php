<?php

namespace App\Http\Controllers;

use App\Models\AdoptersProfile;
use App\Models\AdoptionApplication;
use App\Models\MedicalLog;
use App\Models\PetHealthUpdate;
use App\Models\User;
use App\Services\AdminNotificationService;
use App\Services\FirebaseNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class HealthWelfareUpdateController extends Controller
{
    public function index(Request $request): View
    {
        $tab              = $request->query('tab', $request->filled('verify_log_id') ? 'vet_proofs' : 'monthly_updates'); // 'monthly_updates', 'vet_proofs', 'pet_dedications', or 'kapon_queue'
        if ($tab === 'kapon') {
            $tab = 'kapon_queue';
        }
        $search           = trim((string) $request->query('search', ''));
        $status           = $request->query('status', 'all'); // all, healthy, minor_issue, under_treatment
        $species          = $request->query('species', 'all'); // all, dog, cat
        $period           = $request->query('period', 'all');  // all, this_month, last_month, last_3_months
        $submission       = $request->query('submission', 'all'); // all, submitted, missing
        $vetStatus        = $request->query('vet_status', 'all'); // all, pending, verified, rejected
        $dedicationFilter = $request->query('dedication_filter', 'all'); // all, pending, cleared, neglect
        $kaponFilter      = $request->query('kapon_filter', 'all'); // all, awaiting, scheduled

        $defaultMonth = ($tab === 'monthly_updates') ? now()->format('Y-m') : 'all';
        $rawMonth = trim((string) $request->query('month', $defaultMonth));
        [$selectedMonth, $monthStart, $monthEnd, $selectedMonthLabel] = $this->resolveMonthWindow($rawMonth, $defaultMonth);
        $availableMonths = $this->buildAvailableMonths();

        AdminNotificationService::markHealthWelfareUpdatesViewed();

        $autoVerifyLogPayload = null;
        if ($request->filled('verify_log_id')) {
            $tab = 'vet_proofs';
            $autoVerifyLog = MedicalLog::where('is_external', true)
                ->with(['pet', 'creator.adoptersProfile', 'verifier'])
                ->find($request->query('verify_log_id'));

            if ($autoVerifyLog) {
                $vPet = $autoVerifyLog->pet;
                $vPetName = $vPet?->name ?? ('Pet no. ' . $autoVerifyLog->pet_id);
                $vAdopter = $autoVerifyLog->creator?->adoptersProfile;
                $vAdopterName = $vAdopter?->full_name ?? ($autoVerifyLog->creator?->name ?? 'Adopter');

                $autoVerifyLogPayload = [
                    'id'                  => $autoVerifyLog->id,
                    'pet_id'              => $autoVerifyLog->pet_id,
                    'category'            => $autoVerifyLog->category,
                    'vaccine_name'        => $autoVerifyLog->vaccine_name,
                    'date'                => $autoVerifyLog->date ? (is_string($autoVerifyLog->date) ? substr($autoVerifyLog->date, 0, 10) : $autoVerifyLog->date->format('Y-m-d')) : null,
                    'clinic_name'         => $autoVerifyLog->clinic_name,
                    'administered_by'     => $autoVerifyLog->administered_by,
                    'next_due_date'       => $autoVerifyLog->next_due_date ? (is_string($autoVerifyLog->next_due_date) ? substr($autoVerifyLog->next_due_date, 0, 10) : $autoVerifyLog->next_due_date->format('Y-m-d')) : null,
                    'proof_photo_url'     => $autoVerifyLog->proof_photo_url,
                    'verification_status' => $autoVerifyLog->verification_status,
                    'pet' => [
                        'id'         => $vPet?->id,
                        'name'       => $vPetName,
                        'type'       => $vPet?->type,
                        'breed'      => $vPet?->breed,
                        'photo_url'  => $vPet?->photo_url,
                        'photo_path' => $vPet?->photo_path,
                    ],
                    'creator' => [
                        'name'             => $vAdopterName,
                        'email'            => $autoVerifyLog->creator?->email,
                        'adopters_profile' => [
                            'phone' => $vAdopter?->phone,
                        ],
                    ],
                ];
            }
        }

        // Routine Monthly Pet Updates Query (Strictly living pets)
        $query = PetHealthUpdate::where('health_status', '!=', 'deceased')->with([
            'pet',
            'user.adoptersProfile',
            'application',
            'reviewer'
        ]);

        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('pet', function ($petQ) use ($search) {
                    $petQ->where('name', 'like', "%{$search}%")
                        ->orWhere('breed', 'like', "%{$search}%")
                        ->orWhere('type', 'like', "%{$search}%");
                })->orWhereHas('user', function ($userQ) use ($search) {
                    $userQ->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                })->orWhereHas('user.adoptersProfile', function ($profQ) use ($search) {
                    $profQ->where('adopter_code', 'like', "%{$search}%")
                        ->orWhere('full_name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                })->orWhere('notes', 'like', "%{$search}%");
            });
        }

        if ($status !== 'all') {
            $query->where('health_status', $status);
        }

        if ($species !== 'all') {
            $query->whereHas('pet', function ($petQ) use ($species) {
                $petQ->where('type', $species);
            });
        }

        if ($monthStart && $monthEnd) {
            $this->applyMonthDateFilter($query, 'check_in_date', $monthStart, $monthEnd);
        } elseif ($period === 'this_month') {
            $query->whereBetween('check_in_date', [now()->startOfMonth(), now()->endOfMonth()]);
        } elseif ($period === 'last_month') {
            $query->whereBetween('check_in_date', [now()->subMonth()->startOfMonth(), now()->subMonth()->endOfMonth()]);
        } elseif ($period === 'last_3_months') {
            $query->where('check_in_date', '>=', now()->subMonths(3)->startOfDay());
        }

        $reports = $query->latest('check_in_date')->latest('created_at')->paginate(12)->withQueryString();

        // Missing Monthly Submissions (for selected month)
        $missingSubmissions = ($tab === 'monthly_updates' && $monthStart && $monthEnd)
            ? $this->getMissingMonthlySubmissions($monthStart, $monthEnd, $selectedMonth, $search, $species)
            : collect();
        $missingMonthlyCount = $missingSubmissions->count();

        // Veterinary External Proofs Submissions
        $vetQuery = MedicalLog::where('is_external', true)->with([
            'pet',
            'creator.adoptersProfile',
            'verifier'
        ]);

        if ($monthStart && $monthEnd && $tab === 'vet_proofs') {
            $this->applyMonthDateFilter($vetQuery, 'date', $monthStart, $monthEnd);
        }

        if (!empty($search)) {
            $vetQuery->where(function ($q) use ($search) {
                $q->where('vaccine_name', 'like', "%{$search}%")
                    ->orWhere('clinic_name', 'like', "%{$search}%")
                    ->orWhere('administered_by', 'like', "%{$search}%")
                    ->orWhereHas('pet', function ($petQ) use ($search) {
                        $petQ->where('name', 'like', "%{$search}%")
                            ->orWhere('breed', 'like', "%{$search}%");
                    })
                    ->orWhereHas('creator', function ($userQ) use ($search) {
                        $userQ->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        $vetStatsBase = clone $vetQuery;

        if ($vetStatus !== 'all') {
            $vetQuery->where('verification_status', $vetStatus);
        }

        $vetLogs = $vetQuery->latest('created_at')->paginate(12, ['*'], 'vet_page')->withQueryString();

        // Pet Dedications & Memorials Submissions
        $dedicationQuery = PetHealthUpdate::where('health_status', 'deceased')->with([
            'pet.medicalLogs' => function ($q) {
                $q->latest('date')->latest('created_at');
            },
            'pet.medicalLogs.creator',
            'pet.medicalLogs.verifier',
            'user.adoptersProfile',
            'application',
            'reviewer'
        ]);

        if (!empty($search)) {
            $dedicationQuery->where(function ($q) use ($search) {
                $q->whereHas('pet', function ($petQ) use ($search) {
                    $petQ->where('name', 'like', "%{$search}%")
                        ->orWhere('breed', 'like', "%{$search}%")
                        ->orWhere('type', 'like', "%{$search}%");
                })->orWhereHas('user', function ($userQ) use ($search) {
                    $userQ->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                })->orWhereHas('user.adoptersProfile', function ($profQ) use ($search) {
                    $profQ->where('adopter_code', 'like', "%{$search}%")
                        ->orWhere('full_name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                })->orWhere('notes', 'like', "%{$search}%")
                  ->orWhere('staff_remarks', 'like', "%{$search}%");
            });
        }

        if ($monthStart && $monthEnd && $tab === 'pet_dedications') {
            $this->applyMonthDateFilter($dedicationQuery, 'check_in_date', $monthStart, $monthEnd);
        }

        $dedicationStatsBase = clone $dedicationQuery;

        if ($dedicationFilter === 'pending') {
            $dedicationQuery->where(function($q) {
                $q->whereNull('review_decision')->orWhere('review_decision', 'pending');
            });
        } elseif ($dedicationFilter === 'investigating') {
            $dedicationQuery->where('review_decision', 'investigation_pending');
        } elseif ($dedicationFilter === 'cleared') {
            $dedicationQuery->where('review_decision', 'cleared_accidental');
        } elseif ($dedicationFilter === 'neglect') {
            $dedicationQuery->where('review_decision', 'neglect_confirmed');
        }

        $dedications = $dedicationQuery->latest('created_at')->paginate(12, ['*'], 'dedication_page')->withQueryString();

        // Kapon Queue (Post-handover spay/neuter pipeline for active un-neutered living pets)
        $deceasedPetIdsForKapon = PetHealthUpdate::where('health_status', 'deceased')
            ->pluck('pet_id')
            ->filter()
            ->unique()
            ->all();

        $kaponBaseQuery = AdoptionApplication::with(['pet', 'user'])
            ->where('status', 'approved')
            ->whereNotNull('documents_verified_at')
            ->whereHas('pet', function ($petQ) use ($deceasedPetIdsForKapon) {
                $petQ->where('status', '!=', 'deceased')
                     ->where(function ($q) {
                         $q->where('is_neutered', false)->orWhereNull('is_neutered');
                     });
                if (! empty($deceasedPetIdsForKapon)) {
                    $petQ->whereNotIn('id', $deceasedPetIdsForKapon);
                }
            })
            ->where(function ($q) {
                $q->whereNull('kapon_status')->orWhere('kapon_status', '!=', 'completed');
            });

        $allTimeKaponQueueCount = (clone $kaponBaseQuery)->count();

        $kaponQuery = clone $kaponBaseQuery;
        if ($monthStart && $monthEnd && $tab === 'kapon_queue') {
            $this->applyMonthDateFilter($kaponQuery, 'documents_verified_at', $monthStart, $monthEnd);
        }
        if (! empty($search)) {
            $kaponQuery->where(function ($q) use ($search) {
                $q->where('applicant_name', 'like', "%{$search}%")
                  ->orWhere('applicant_email', 'like', "%{$search}%")
                  ->orWhere('applicant_phone', 'like', "%{$search}%")
                  ->orWhereHas('pet', function ($petQ) use ($search) {
                      $petQ->where('name', 'like', "%{$search}%")
                           ->orWhere('breed', 'like', "%{$search}%")
                           ->orWhere('type', 'like', "%{$search}%");
                  });
            });
        }

        $kaponStatsBase      = clone $kaponQuery;
        $kaponQueueCount     = (clone $kaponStatsBase)->count();
        $kaponScheduledCount = (clone $kaponStatsBase)->where('kapon_status', 'scheduled')->count();
        $kaponAwaitingCount  = max(0, $kaponQueueCount - $kaponScheduledCount);

        if ($kaponFilter === 'awaiting') {
            $kaponQuery->where(function ($q) {
                $q->whereNull('kapon_status')->orWhere('kapon_status', '!=', 'scheduled');
            });
        } elseif ($kaponFilter === 'scheduled') {
            $kaponQuery->where('kapon_status', 'scheduled');
        }

        $kaponQueue = $kaponQuery->latest('documents_verified_at')->paginate(12, ['*'], 'kapon_page')->withQueryString();

        // Vet Proofs KPI counts (all-time for nav badges, scoped for active filter pills)
        $allTimeVetLogsCount        = MedicalLog::where('is_external', true)->count();
        $allTimePendingVetLogsCount = MedicalLog::where('is_external', true)->where('verification_status', 'pending')->count();
        $totalVetLogsCount          = (clone $vetStatsBase)->count();
        $pendingVetLogsCount        = (clone $vetStatsBase)->where('verification_status', 'pending')->count();
        $verifiedVetLogsCount       = (clone $vetStatsBase)->where('verification_status', 'verified')->count();
        $rejectedVetLogsCount       = (clone $vetStatsBase)->where('verification_status', 'rejected')->count();

        // Monthly Updates KPI statistics (living pets, scoped by selected month when active)
        $monthlyStatsBase = PetHealthUpdate::where('health_status', '!=', 'deceased');
        if ($monthStart && $monthEnd && $tab === 'monthly_updates') {
            $this->applyMonthDateFilter($monthlyStatsBase, 'check_in_date', $monthStart, $monthEnd);
        }

        $allTimeReportsCount = PetHealthUpdate::where('health_status', '!=', 'deceased')->count();
        $totalReports        = (clone $monthlyStatsBase)->count();
        $thisMonthReports    = PetHealthUpdate::where('health_status', '!=', 'deceased')->whereBetween('check_in_date', [now()->startOfMonth(), now()->endOfMonth()])->count();
        $healthyReports      = (clone $monthlyStatsBase)->where('health_status', 'healthy')->count();
        $attentionReports    = (clone $monthlyStatsBase)->whereIn('health_status', ['minor_issue', 'under_treatment'])->count();

        // Dedications & Memorials KPI statistics (all-time for nav badges, scoped for active filter pills)
        $allTimeDedicationsCount     = PetHealthUpdate::where('health_status', 'deceased')->count();
        $allTimePendingDeceasedCount = PetHealthUpdate::where('health_status', 'deceased')->where(function($q) {
            $q->whereNull('review_decision')->orWhere('review_decision', 'pending');
        })->count();
        $totalDedicationsCount      = (clone $dedicationStatsBase)->count();
        $pendingDeceasedCount       = (clone $dedicationStatsBase)->where(function($q) {
            $q->whereNull('review_decision')->orWhere('review_decision', 'pending');
        })->count();
        $investigatingDeceasedCount = (clone $dedicationStatsBase)->where('review_decision', 'investigation_pending')->count();
        $clearedDeceasedCount       = (clone $dedicationStatsBase)->where('review_decision', 'cleared_accidental')->count();
        $neglectDeceasedCount       = (clone $dedicationStatsBase)->where('review_decision', 'neglect_confirmed')->count();

        $totalApprovedAdopters = AdoptionApplication::where('status', 'approved')->distinct('applicant_email')->count();

        $viewName = view()->exists('health-welfare-updates.index') ? 'health-welfare-updates.index' : 'adopters.reports';

        return view($viewName, compact(
            'tab',
            'reports',
            'vetLogs',
            'dedications',
            'search',
            'status',
            'species',
            'period',
            'submission',
            'selectedMonth',
            'selectedMonthLabel',
            'availableMonths',
            'missingSubmissions',
            'missingMonthlyCount',
            'allTimeReportsCount',
            'allTimeVetLogsCount',
            'allTimePendingVetLogsCount',
            'allTimeDedicationsCount',
            'allTimePendingDeceasedCount',
            'allTimeKaponQueueCount',
            'vetStatus',
            'dedicationFilter',
            'kaponFilter',
            'kaponQueue',
            'kaponQueueCount',
            'kaponAwaitingCount',
            'kaponScheduledCount',
            'totalVetLogsCount',
            'pendingVetLogsCount',
            'verifiedVetLogsCount',
            'rejectedVetLogsCount',
            'totalReports',
            'thisMonthReports',
            'healthyReports',
            'attentionReports',
            'totalDedicationsCount',
            'pendingDeceasedCount',
            'investigatingDeceasedCount',
            'clearedDeceasedCount',
            'neglectDeceasedCount',
            'totalApprovedAdopters',
            'autoVerifyLogPayload'
        ));
    }

    public function reviewDeceasedReport(Request $request, int $id): RedirectResponse
    {
        $report = PetHealthUpdate::where('health_status', 'deceased')->findOrFail($id);

        $validated = $request->validate([
            'decision'      => ['required', 'in:cleared_accidental,neglect_confirmed,investigation_pending'],
            'staff_remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        $pet = $report->pet;
        $petName = $pet?->name ?? 'the pet';
        $adopterEmail = $report->user?->email ?: ($report->application?->applicant_email ?? null);

        $newStatus = match ($validated['decision']) {
            'cleared_accidental'    => 'memorial_cleared',
            'neglect_confirmed'     => 'memorial_neglect',
            'investigation_pending' => 'memorial_investigating',
            default                 => 'memorial_recorded',
        };

        $report->update([
            'status'          => $newStatus,
            'review_decision' => $validated['decision'],
            'staff_remarks'   => $validated['staff_remarks'] ?? null,
            'reviewed_by'     => Auth::id(),
            'reviewed_at'     => now(),
        ]);

        \App\Services\AdminNotificationService::markAsRead('dedication_' . $report->id);

        if ($validated['decision'] === 'investigation_pending') {
            $profile = null;
            if ($report->user?->adoptersProfile) {
                $profile = $report->user->adoptersProfile;
            } elseif ($adopterEmail) {
                $profile = AdoptersProfile::where('email', $adopterEmail)->first();
            }

            if ($profile) {
                $existingNotes = $profile->admin_notes ? $profile->admin_notes . ' | ' : '';
                $remarksText = !empty($validated['staff_remarks']) ? ('. Notes: ' . $validated['staff_remarks']) : '';
                $profile->update([
                    'admin_notes' => $existingNotes . 'On-Site Verification Requested (' . now()->format('M d, Y') . '): Shelter requested an in-person meeting/home visit regarding companion ' . $petName . $remarksText,
                ]);
            }

            if ($adopterEmail) {
                $visitMessage = "CAWS Shelter has requested an on-site consultation/home visit regarding the passing of {$petName}. Our team will contact you to coordinate the schedule.";
                if (!empty($validated['staff_remarks'])) {
                    $visitMessage .= " Shelter remarks: {$validated['staff_remarks']}";
                }

                \App\Services\FirebaseNotificationService::sendToUser(
                    $adopterEmail,
                    'On-Site Verification Requested - CAWS Shelter',
                    $visitMessage,
                    [
                        'type'           => 'pet_deceased_investigation',
                        'pet_id'         => (string) $report->pet_id,
                        'application_id' => (string) $report->adoption_application_id,
                    ]
                );
            }

            return back()->with('success', "Deceased report for {$petName} placed on hold for on-site inquiry. Adopter has been notified.");
        }

        if ($validated['decision'] === 'neglect_confirmed') {
            $profile = null;
            if ($report->user?->adoptersProfile) {
                $profile = $report->user->adoptersProfile;
            } elseif ($adopterEmail) {
                $profile = AdoptersProfile::where('email', $adopterEmail)->first();
            }

            if ($profile) {
                $existingNotes = $profile->admin_notes ? $profile->admin_notes . ' | ' : '';
                $remarksText = !empty($validated['staff_remarks']) ? ('. Remarks: ' . $validated['staff_remarks']) : '';
                $profile->update([
                    'status'      => 'restricted',
                    'admin_notes' => $existingNotes . 'Administrative Investigation (' . now()->format('M d, Y') . '): Neglect confirmed in passing of pet ' . $petName . $remarksText,
                ]);
            }

            if ($adopterEmail) {
                $neglectMessage = "CAWS did not find your reported reason for {$petName}'s passing reasonable. As a result, your account has been restricted and you are not allowed to adopt another pet from our shelter.";
                if (!empty($validated['staff_remarks'])) {
                    $neglectMessage .= " Shelter note: {$validated['staff_remarks']}";
                }

                \App\Services\FirebaseNotificationService::sendToUser(
                    $adopterEmail,
                    'Account Restricted - CAWS Shelter',
                    $neglectMessage,
                    [
                        'type'           => 'pet_deceased_neglect',
                        'pet_id'         => (string) $report->pet_id,
                        'application_id' => (string) $report->adoption_application_id,
                    ]
                );
            }

            return back()->with('success', "Deceased report for {$petName} reviewed: Neglect confirmed. Adopter account has been restricted from future shelter adoptions.");
        }

        if ($adopterEmail) {
            \App\Services\FirebaseNotificationService::sendToUser(
                $adopterEmail,
                'With Deep Sympathy from CAWS',
                "We are deeply saddened to hear about the loss of {$petName}. Thank you for providing them a loving home. Your memorial record has been officially verified by CAWS shelter staff.",
                [
                    'type'           => 'pet_deceased_confirmed',
                    'pet_id'         => (string) $report->pet_id,
                    'application_id' => (string) $report->adoption_application_id,
                ]
            );
        }

        return back()->with('success', "Deceased report for {$petName} verified as accidental / natural passing. Adopter remains in good standing, and 1 adoption slot has been freed up under household limit.");
    }

    public function sendMonthlyReminder(Request $request): RedirectResponse
    {
        $actor = Auth::user();
        if (! $actor || ! in_array($actor->role, ['admin', 'staff'], true)) {
            abort(403, 'Unauthorized.');
        }

        $validated = $request->validate([
            'month'          => ['required', 'date_format:Y-m'],
            'application_id' => ['nullable', 'integer', 'exists:adoption_applications,id'],
            'send_all'       => ['nullable', 'boolean'],
        ]);

        $monthKey = $validated['month'];
        $monthStart = Carbon::createFromFormat('Y-m', $monthKey)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();
        $monthLabel = $monthStart->format('F Y');

        if (! empty($validated['application_id'])) {
            $missing = $this->getMissingMonthlySubmissions($monthStart, $monthEnd, $monthKey)
                ->first(fn ($item) => (int) $item->application->id === (int) $validated['application_id']);

            if (! $missing) {
                return back()->with('success', "No pending {$monthLabel} monthly update reminder needed for this adoption.");
            }

            $petName = $missing->pet->name ?: ('Pet no. ' . $missing->pet->id);
            $adopterName = $missing->adopter_name;
            $delivered = $missing->adopter_email
                ? FirebaseNotificationService::sendToUser(
                    $missing->adopter_email,
                    'Monthly Pet Update Needed - CAWS Shelter',
                    "Hi {$adopterName}, please submit your {$monthLabel} monthly health & photo update for {$petName} in the CAWS PetAdopt app.",
                    [
                        'type'           => 'monthly_update_reminder',
                        'pet_id'         => (string) $missing->pet->id,
                        'application_id' => (string) $missing->application->id,
                        'month'          => $monthKey,
                    ]
                )
                : false;

            Cache::put("monthly_reminder:{$monthKey}:app:{$missing->application->id}", now()->format('M d, h:i A'), now()->addDays(14));

            if ($delivered) {
                return back()->with('success', "Sent {$monthLabel} monthly update notification to {$adopterName} for {$petName}.");
            }

            return back()->with('warning', "Reminder logged for {$adopterName} ({$petName}), but they have no registered mobile push token yet.");
        }

        if ($request->boolean('send_all')) {
            $missingList = $this->getMissingMonthlySubmissions($monthStart, $monthEnd, $monthKey);
            if ($missingList->isEmpty()) {
                return back()->with('success', "All active adopters have already submitted their {$monthLabel} monthly update.");
            }

            $sentCount = 0;
            $noTokenCount = 0;

            foreach ($missingList as $item) {
                $petName = $item->pet->name ?: ('Pet no. ' . $item->pet->id);
                $adopterName = $item->adopter_name;
                $delivered = $item->adopter_email
                    ? FirebaseNotificationService::sendToUser(
                        $item->adopter_email,
                        'Monthly Pet Update Needed - CAWS Shelter',
                        "Hi {$adopterName}, please submit your {$monthLabel} monthly health & photo update for {$petName} in the CAWS PetAdopt app.",
                        [
                            'type'           => 'monthly_update_reminder',
                            'pet_id'         => (string) $item->pet->id,
                            'application_id' => (string) $item->application->id,
                            'month'          => $monthKey,
                        ]
                    )
                    : false;

                Cache::put("monthly_reminder:{$monthKey}:app:{$item->application->id}", now()->format('M d, h:i A'), now()->addDays(14));

                if ($delivered) {
                    $sentCount++;
                } else {
                    $noTokenCount++;
                }
            }

            $suffix = $noTokenCount > 0 ? " ({$noTokenCount} without registered mobile push token)" : '';

            return back()->with(
                $sentCount > 0 ? 'success' : 'warning',
                "Sent {$sentCount} {$monthLabel} monthly update notification(s).{$suffix}"
            );
        }

        return back()->with('warning', 'Please select an adopter or use Notify All Needed.');
    }

    public function markViewed(): JsonResponse
    {
        AdminNotificationService::markHealthWelfareUpdatesViewed();
        return response()->json(['success' => true]);
    }

    private function resolveMonthWindow(string $rawMonth, string $defaultMonth): array
    {
        if ($rawMonth === 'all') {
            return ['all', null, null, 'All Months'];
        }

        $candidate = preg_match('/^\d{4}-\d{2}$/', $rawMonth) ? $rawMonth : $defaultMonth;
        if ($candidate === 'all') {
            return ['all', null, null, 'All Months'];
        }

        try {
            $start = Carbon::createFromFormat('Y-m', $candidate)->startOfMonth();
        } catch (\Throwable $e) {
            $start = now()->startOfMonth();
            $candidate = $start->format('Y-m');
        }

        return [$candidate, $start, $start->copy()->endOfMonth(), $start->format('F Y')];
    }

    private function applyMonthDateFilter($query, string $dateColumn, ?Carbon $monthStart, ?Carbon $monthEnd): void
    {
        if (! $monthStart || ! $monthEnd) {
            return;
        }

        $startDate = $monthStart->toDateString();
        $endDate = $monthEnd->toDateString();

        $query->where(function ($q) use ($dateColumn, $startDate, $endDate, $monthStart, $monthEnd) {
            $q->whereBetween($dateColumn, [$startDate, $endDate])
              ->orWhere(function ($fallbackQ) use ($dateColumn, $monthStart, $monthEnd) {
                  $fallbackQ->whereNull($dateColumn)
                            ->whereBetween('created_at', [$monthStart, $monthEnd]);
              });
        });
    }

    private function buildAvailableMonths(): array
    {
        $months = [];
        $earliestUpdate = PetHealthUpdate::min('check_in_date');
        $earliestAdoption = AdoptionApplication::where('status', 'approved')
            ->whereNotNull('documents_verified_at')
            ->min('approved_at');

        $earliestDate = collect([$earliestUpdate, $earliestAdoption])
            ->filter()
            ->map(fn ($d) => Carbon::parse($d)->startOfMonth())
            ->min();

        $cursor = now()->startOfMonth();
        $floor = $earliestDate && $earliestDate->lessThan($cursor->copy()->subMonths(11))
            ? $earliestDate->copy()
            : $cursor->copy()->subMonths(11);

        $minFloor = $cursor->copy()->subMonths(23);
        if ($floor->lessThan($minFloor)) {
            $floor = $minFloor;
        }

        while ($cursor->greaterThanOrEqualTo($floor)) {
            $key = $cursor->format('Y-m');
            $months[$key] = $cursor->format('F Y');
            $cursor->subMonth();
        }

        return $months;
    }

    private function getMissingMonthlySubmissions(
        Carbon $monthStart,
        Carbon $monthEnd,
        string $monthKey,
        string $search = '',
        string $species = 'all'
    ): Collection {
        $deceasedPetIds = PetHealthUpdate::where('health_status', 'deceased')
            ->pluck('pet_id')
            ->filter()
            ->unique()
            ->all();

        $submittedQuery = PetHealthUpdate::where('health_status', '!=', 'deceased');
        $this->applyMonthDateFilter($submittedQuery, 'check_in_date', $monthStart, $monthEnd);
        $submittedPetIds = $submittedQuery->pluck('pet_id')
            ->filter()
            ->unique()
            ->all();

        $apps = AdoptionApplication::with(['pet', 'user.adoptersProfile'])
            ->where('status', 'approved')
            ->whereNotNull('documents_verified_at')
            ->latest('approved_at')
            ->get();

        $emails = $apps->pluck('applicant_email')->filter()->map(fn ($e) => strtolower(trim($e)))->unique()->all();
        $usersByEmail = User::whereIn('email', $emails)->get()->keyBy(fn ($u) => strtolower(trim($u->email)));
        $profilesByEmail = AdoptersProfile::whereIn('email', $emails)->get()->keyBy(fn ($p) => strtolower(trim($p->email)));

        $latestUpdatesByPet = PetHealthUpdate::where('health_status', '!=', 'deceased')
            ->orderByDesc('check_in_date')
            ->orderByDesc('created_at')
            ->get()
            ->unique('pet_id')
            ->keyBy('pet_id');

        $searchLower = mb_strtolower($search);

        return $apps->filter(function ($app) use ($monthStart, $deceasedPetIds, $submittedPetIds, $species) {
            $pet = $app->pet;
            if (! $pet || $pet->status === 'deceased') {
                return false;
            }
            if (in_array($pet->id, $deceasedPetIds, true) || in_array($pet->id, $submittedPetIds, true)) {
                return false;
            }

            $adoptedAt = $app->documents_verified_at ?? $app->approved_at ?? $app->signed_at ?? $app->created_at;
            if ($adoptedAt && Carbon::parse($adoptedAt)->greaterThanOrEqualTo($monthStart)) {
                return false;
            }

            if ($species !== 'all' && strtolower((string) $pet->type) !== strtolower($species)) {
                return false;
            }

            return true;
        })->map(function ($app) use ($usersByEmail, $profilesByEmail, $latestUpdatesByPet, $monthKey) {
            $pet = $app->pet;
            $emailKey = strtolower(trim((string) ($app->applicant_email ?: $app->user?->email)));
            $user = $app->user ?: $usersByEmail->get($emailKey);
            $profile = $user?->adoptersProfile ?: $profilesByEmail->get($emailKey);

            $adopterName = $profile?->full_name ?: ($app->applicant_name ?: ($user?->name ?: 'Adopter'));
            $adopterCode = $profile?->adopter_code ?: ($user ? sprintf('ADP-%04d', $user->id) : sprintf('APP-%04d', $app->id));
            $adopterEmail = $app->applicant_email ?: $user?->email;
            $adopterPhone = $profile?->phone ?: $app->applicant_phone;
            $adoptedAt = $app->documents_verified_at ?? $app->approved_at ?? $app->signed_at ?? $app->created_at;

            return (object) [
                'application'      => $app,
                'pet'              => $pet,
                'adopter_name'     => $adopterName,
                'adopter_code'     => $adopterCode,
                'adopter_email'    => $adopterEmail,
                'adopter_phone'    => $adopterPhone,
                'adopted_at'       => $adoptedAt ? Carbon::parse($adoptedAt) : null,
                'last_update'      => $latestUpdatesByPet->get($pet->id),
                'reminder_sent_at' => Cache::get("monthly_reminder:{$monthKey}:app:{$app->id}"),
                'has_fcm_token'    => ! empty($user?->fcm_token),
            ];
        })->filter(function ($item) use ($searchLower) {
            if ($searchLower === '') {
                return true;
            }

            $haystack = mb_strtolower(implode(' ', array_filter([
                $item->adopter_name,
                $item->adopter_code,
                $item->adopter_email,
                $item->adopter_phone,
                $item->pet->name ?? '',
                $item->pet->breed ?? '',
                $item->pet->type ?? '',
            ])));

            return str_contains($haystack, $searchLower);
        })->values();
    }
}
