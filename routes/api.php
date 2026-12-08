<?php

use App\Http\Controllers\Api\AuthController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\AdoptionApiController;
use App\Http\Controllers\Api\PetApiController;
use App\Http\Controllers\Api\RecommendationApiController;

Route::get('/ping', function () {
    return response()->json(['status' => 'ok', 'timestamp' => now()->timestamp]);
});

Route::prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login']);
    Route::post('send-reset-otp', [AuthController::class, 'sendResetOtp'])->middleware('throttle:10,1');
    Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1');
    Route::post('check-email', [AuthController::class, 'checkEmail']);
    Route::post('send-email-otp', [AuthController::class, 'sendEmailOtp'])->middleware('throttle:10,1');
    Route::post('verify-email-otp', [AuthController::class, 'verifyEmailOtp'])->middleware('throttle:10,1');
});

Route::get('/pets', [PetApiController::class, 'index']);
Route::get('/pets/{id}', [PetApiController::class, 'show']);
Route::post('/recommendations/match', [RecommendationApiController::class, 'getRecommendations']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/recommendations/my-preferences', [RecommendationApiController::class, 'getPreferences']);
    Route::post('/user/update-profile', function (Request $request) {
        $request->validate(['name' => 'required|string|max:255']);
        $user = $request->user();
        \Illuminate\Support\Facades\DB::table('users')
            ->where('id', $user->id)
            ->update(['name' => trim($request->name)]);
        $updatedUser = \App\Models\User::find($user->id);
        return response()->json(['success' => true, 'user' => $updatedUser]);
    });
    Route::post('/user/update-avatar', function (Request $request) {
        $request->validate([
            'avatar' => 'required|image|mimes:jpeg,png,jpg,webp|max:5120',
        ]);
        $user = $request->user();
        $path = $request->file('avatar')->store('avatars', 'public');
        $avatarUrl = asset('storage/' . $path);

        $profile = \App\Models\AdoptersProfile::firstOrCreate(
            ['email' => $user->email],
            [
                'user_id'      => $user->id,
                'adopter_code' => sprintf('ADP-%04d', $user->id),
                'full_name'    => $user->name,
                'status'       => 'active',
            ]
        );
        $profile->avatar = $path;
        if (empty($profile->user_id)) {
            $profile->user_id = $user->id;
        }
        $profile->save();

        $updatedUser = \App\Models\User::find($user->id);
        return response()->json([
            'success'    => true,
            'avatar_url' => $avatarUrl,
            'user'       => $updatedUser,
        ]);
    });
    Route::get('/user', function (Request $request) {
        $user = $request->user();
        $profile = \App\Models\AdoptersProfile::where('email', $user->email)
            ->orWhere('user_id', $user->id)
            ->first();

        if ($profile && empty($profile->address)) {
            $latestApp = \App\Models\AdoptionApplication::where('applicant_email', $user->email)
                ->latest()
                ->first();
            if ($latestApp) {
                $addr = $latestApp->address;
                if (empty($addr) && !empty($latestApp->message) && preg_match('/Address:\s*(.+?)(?=\n[A-Za-z\s]+:|$)/is', $latestApp->message, $m)) {
                    $addr = trim($m[1]);
                }
                if (!empty($addr)) {
                    $profile->address = $addr;
                    if (empty($profile->phone) && !empty($latestApp->phone)) {
                        $profile->phone = $latestApp->phone;
                    }
                    $profile->save();
                }
            }
        }

        $userData = $user->toArray();
        $userData['digital_signature_url'] = $user->digital_signature_url;
        if ($profile) {
            $userData['avatar'] = $profile->avatar;
            $userData['avatar_url'] = $profile->avatar_url;
            $userData['adopter_code'] = $profile->adopter_code;
            $userData['phone'] = $profile->phone;
            $userData['address'] = $profile->address;
            $userData['city'] = $profile->city;
            $userData['province'] = $profile->province;
            $userData['status'] = $profile->status;
            $userData['admin_notes'] = $profile->admin_notes;
            if (empty($userData['digital_signature_url'])) {
                $userData['digital_signature_url'] = $profile->digital_signature_url;
            }
        }

        $pref = \App\Models\AdopterCompatibilityProfile::where('user_id', $user->id)->first();
        $userData['has_quiz_completed'] = !empty($pref);

        return response()->json($userData);
    });

    Route::post('/user/update-address', function (Request $request) {
        $request->validate([
            'address'  => 'required|string|max:500',
            'city'     => 'nullable|string|max:100',
            'province' => 'nullable|string|max:100',
            'phone'    => 'nullable|string|max:50',
        ]);

        $user = $request->user();
        $code = sprintf('ADP-%04d', $user->id);

        $existingProf = \App\Models\AdoptersProfile::where('email', $user->email)->first();
        $currentStatus = $existingProf?->status ?? 'active';

        $profile = \App\Models\AdoptersProfile::updateOrCreate(
            ['email' => $user->email],
            [
                'user_id'      => $user->id,
                'adopter_code' => $code,
                'full_name'    => $user->name,
                'phone'        => $request->phone ?: ($existingProf?->phone ?? null),
                'address'      => $request->address,
                'city'         => $request->city ?: 'Cagayan de Oro City',
                'province'     => $request->province ?: 'Misamis Oriental',
                'status'       => $currentStatus,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Address updated successfully.',
            'profile' => $profile,
        ]);
    });
    Route::get('/adoption-applications/prefill', [AdoptionApiController::class, 'getPrefillData']);
    Route::post('/adoption-applications', [AdoptionApiController::class, 'store']);
    Route::get('/my-applications', [AdoptionApiController::class, 'myApplications']);
    Route::post('/adoption-applications/{id}/sign', [AdoptionApiController::class, 'signContract']);
    Route::post('/user/update-signature', [AdoptionApiController::class, 'updateUserSignature']);
    Route::get('/adoption-applications/{id}/contract', function (Request $request, $id) {
        $app = \App\Models\AdoptionApplication::findOrFail($id);
        // Check ownership via applicant_email since there is no user_id column
        if ($app->applicant_email !== auth()->user()->email) abort(403);
        if (empty($app->signature_path)) {
            return response()->json([
                'success' => false,
                'message' => 'The adoption contract must be digitally signed by the adopter before downloading.',
            ], 422);
        }
        if (!$app->is_finalized) {
            return response()->json([
                'success' => false,
                'message' => 'Official adoption contract is locked until CAWS staff physically verifies your original documents and finalizes the handover at the meet-and-greet event.',
            ], 403);
        }
        $relativeSignedPath = \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'contract.download',
            now()->addMinutes(60),
            ['id' => $id],
            false
        );

        $scheme = (
            $request->isSecure()
            || $request->header('x-forwarded-proto') === 'https'
            || str_contains((string) $request->header('host'), 'vercel.app')
            || str_contains((string) $request->header('x-forwarded-host'), 'vercel.app')
            || str_contains((string) $request->header('host'), 'trycloudflare.com')
        ) ? 'https' : $request->getScheme();

        $root = $scheme . '://' . $request->getHttpHost();

        return response()->json([
            'url' => rtrim($root, '/') . $relativeSignedPath,
        ]);
    });
    Route::get('/vaccine-reminders', [AdoptionApiController::class, 'vaccineReminders']);
    Route::post('/health-updates', [AdoptionApiController::class, 'storeHealthUpdate']);
    Route::get('/my-health-updates', [AdoptionApiController::class, 'getHealthUpdates']);
    Route::get('/pets/{id}/medical-passport', [AdoptionApiController::class, 'petMedicalPassport']);
    Route::get('/pets/{id}/medical-card', [AdoptionApiController::class, 'petMedicalPassport']);
    Route::post('/pets/{id}/external-medical-log', [AdoptionApiController::class, 'storeExternalMedicalLog']);
    Route::patch('/medical-logs/{id}/verify', [AdoptionApiController::class, 'verifyMedicalLog']);
    Route::post('/pets/{id}/update-name', [AdoptionApiController::class, 'updatePetName']);
    Route::post('/save-fcm-token', function (Request $request) {
        $request->validate(['fcm_token' => 'required|string']);
        $user = $request->user();

        // Disassociate this device token from any other accounts on the same device
        \Illuminate\Support\Facades\DB::table('users')
            ->where('fcm_token', $request->fcm_token)
            ->where('id', '!=', $user->id)
            ->update(['fcm_token' => null]);

        \Illuminate\Support\Facades\DB::table('users')
            ->where('id', $user->id)
            ->update(['fcm_token' => $request->fcm_token]);

        return response()->json(['success' => true, 'message' => 'FCM token saved successfully.']);
    });
});