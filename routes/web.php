<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PetController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\MedicalLogController;
use App\Http\Controllers\PetHistoryController;
use App\Http\Controllers\ReportController;
use App\Models\AdoptionApplication;
use App\Models\MedicalLog;
use App\Models\Pet;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

Route::get('/download-app', function (Request $request) {
    $externalUrl = trim((string) config('services.mobile_apk_url', ''));
    if ($externalUrl !== '') {
        return redirect()->away($externalUrl);
    }

    $apkPath = public_path('downloads/caws-petadopt.apk');
    if (! file_exists($apkPath)) {
        abort(404, 'Mobile application installer not found.');
    }

    // Bypass Vercel Edge reverse-proxy limits for large 60MB+ APK downloads by sending the browser directly to the active tunnel static file
    $isVercelProxy = $request->hasHeader('x-vercel-id') || str_contains((string) $request->header('host'), 'vercel.app');
    if ($isVercelProxy) {
        $vercelJsonPath = base_path('caws-portal-entry/vercel.json');
        if (file_exists($vercelJsonPath)) {
            $vercelConfig = json_decode((string) file_get_contents($vercelJsonPath), true);
            $dest = $vercelConfig['rewrites'][0]['destination'] ?? '';
            if (preg_match('#^(https://[^/]+)#i', $dest, $m)) {
                return redirect()->away(rtrim($m[1], '/') . '/downloads/caws-petadopt.apk');
            }
        }
    }

    return redirect('/downloads/caws-petadopt.apk');
})->name('mobile.download');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/pets', [PetController::class, 'index'])->name('pets.index');
    Route::get('/pets/{pet}', [PetController::class, 'show'])->name('pets.show')->whereNumber('pet');
});

Route::middleware(['auth', 'verified', 'staff'])->group(function () {
    Route::get('/dashboard', function (Request $request) {
        $selectedYear = (int) $request->query('year', now()->year);

        $isSqlite = DB::getDriverName() === 'sqlite';
        $monthAdoption = $isSqlite ? "CAST(strftime('%m', COALESCE(documents_verified_at, approved_at, updated_at)) AS INTEGER)" : 'MONTH(COALESCE(documents_verified_at, approved_at, updated_at))';
        $yearAdoption  = $isSqlite ? "CAST(strftime('%Y', COALESCE(documents_verified_at, approved_at, updated_at)) AS INTEGER)" : 'YEAR(COALESCE(documents_verified_at, approved_at, updated_at))';

        // Adoption Trends (Finalized handovers only)
        $adoptionTrends = AdoptionApplication::selectRaw("{$monthAdoption} as month, COUNT(*) as total")
            ->where('status', 'approved')
            ->whereNotNull('documents_verified_at')
            ->whereRaw("{$yearAdoption} = ?", [$selectedYear])
            ->groupBy('month')
            ->pluck('total', 'month');

        $chartMonths = [];
        $chartCounts = [];

        foreach (range(1, 12) as $m) {
            $chartMonths[] = Carbon::create()->month($m)->format('M');
            $chartCounts[] = (int) ($adoptionTrends->get($m, 0));
        }

        // Available years for dropdown
        $adoptionYears = AdoptionApplication::where('status', 'approved')
            ->whereNotNull('documents_verified_at')
            ->selectRaw("DISTINCT {$yearAdoption} as yr")
            ->pluck('yr')
            ->map(fn($y) => (int)$y)
            ->toArray();

        $availableYears = array_values(array_unique(array_merge([now()->year], $adoptionYears)));
        rsort($availableYears);

        $totalYearAdoptions = array_sum($chartCounts);

        $peakCount = !empty($chartCounts) ? max($chartCounts) : 0;
        $peakMonthIdx = array_search($peakCount, $chartCounts);
        $peakMonth = ($peakCount > 0 && $peakMonthIdx !== false) ? $chartMonths[$peakMonthIdx] : 'None';

        return view('dashboard', [
            'totalPets'              => Pet::where('status', '!=', 'adopted')->count(),
            'totalUsers'             => User::whereIn('role', ['admin', 'staff'])->count(),
            'totalAdoptions'         => AdoptionApplication::where('status', 'approved')->whereNotNull('documents_verified_at')->count(),
            'latestPet'              => Pet::latest('created_at')->first(),
            'recentApplications'     => AdoptionApplication::with(['pet', 'user.adoptersProfile'])->latest('created_at')->take(10)->get(),
            'chartMonths'            => $chartMonths,
            'chartCounts'            => $chartCounts,
            'selectedYear'           => $selectedYear,
            'availableYears'         => $availableYears,
            'totalYearAdoptions'     => $totalYearAdoptions,
            'peakMonth'              => $peakMonth,
            'peakCount'              => $peakCount,
        ]);
    })->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/signature', [ProfileController::class, 'updateSignature'])->name('profile.signature.update');
    Route::delete('/profile/signature', [ProfileController::class, 'destroySignature'])->name('profile.signature.destroy');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/pets/create', [PetController::class, 'create'])->name('pets.create');
    Route::post('/pets', [PetController::class, 'store'])->name('pets.store');
    Route::get('/pets/{pet}/edit', [PetController::class, 'edit'])->name('pets.edit');
    Route::match(['put','patch'],'/pets/{pet}', [PetController::class, 'update'])->name('pets.update');
    Route::post('/pets/{pet}/mark-available', [PetController::class, 'markAvailable'])->name('pets.mark-available');

    Route::get('/adoption-applications', [\App\Http\Controllers\AdoptionApplicationController::class, 'index'])->name('adoption-applications.index');
    Route::get('/adoption-applications/realtime-check', [\App\Http\Controllers\AdoptionApplicationController::class, 'realtimeCheck'])->name('adoption-applications.realtime-check');
    Route::post('/adoption-applications/mark-viewed', [\App\Http\Controllers\AdoptionApplicationController::class, 'markViewed'])->name('adoption-applications.mark-viewed');
    Route::get('/adoption-applications/{application}', [\App\Http\Controllers\AdoptionApplicationController::class, 'show'])->name('adoption-applications.show');
    Route::patch('/adoption-applications/{application}', [\App\Http\Controllers\AdoptionApplicationController::class, 'update'])->name('adoption-applications.update');
    Route::post('/adoption-applications/{application}/finalize-handover', [\App\Http\Controllers\AdoptionApplicationController::class, 'finalizeHandover'])->name('adoption-applications.finalize-handover');
    Route::post('/adoption-applications/{application}/sign-as-staff', [\App\Http\Controllers\AdoptionApplicationController::class, 'signAsStaff'])->name('adoption-applications.sign-as-staff');
    Route::post('/adoption-applications/{application}/reset-handover', [\App\Http\Controllers\AdoptionApplicationController::class, 'resetHandover'])->name('adoption-applications.reset-handover');
    Route::patch('/adoption-applications/{application}/kapon', [\App\Http\Controllers\AdoptionApplicationController::class, 'updateKaponSchedule'])->name('adoption-applications.update-kapon');
    Route::get('/adoption-applications/{application}/contract', [\App\Http\Controllers\AdoptionApplicationController::class, 'downloadContract'])->name('adoption-applications.contract');
    Route::delete('/adoption-applications/{application}', [\App\Http\Controllers\AdoptionApplicationController::class, 'destroy'])->name('adoption-applications.destroy');

    Route::get('/adopters', [\App\Http\Controllers\AdopterProfileController::class, 'index'])->name('adopters.index');
    Route::post('/adopters/applications/{application}/home-visit-reclaim', [\App\Http\Controllers\AdopterProfileController::class, 'recordHomeVisitOrReclaim'])->name('adopters.home-visit-reclaim');

    // Health & Welfare Updates (Dedicated Post-Adoption Monitoring for Admin & Staff)
    Route::get('/health-welfare-updates', [\App\Http\Controllers\HealthWelfareUpdateController::class, 'index'])->name('health-welfare-updates.index');
    Route::post('/health-welfare-updates/mark-viewed', [\App\Http\Controllers\HealthWelfareUpdateController::class, 'markViewed'])->name('health-welfare-updates.mark-viewed');
    Route::post('/health-welfare-updates/send-monthly-reminder', [\App\Http\Controllers\HealthWelfareUpdateController::class, 'sendMonthlyReminder'])->name('health-welfare-updates.send-monthly-reminder');
    Route::patch('/health-welfare-updates/{id}/review', [\App\Http\Controllers\HealthWelfareUpdateController::class, 'reviewDeceasedReport'])->name('health-welfare-updates.review');

    // Backward-compatibility alias routes for adopters/reports
    Route::get('/adopters/reports', [\App\Http\Controllers\HealthWelfareUpdateController::class, 'index'])->name('adopters.reports');
    Route::patch('/adopters/reports/{id}/review', [\App\Http\Controllers\HealthWelfareUpdateController::class, 'reviewDeceasedReport'])->name('adopters.reports.review');

    Route::get('/medical-logs', [MedicalLogController::class, 'index'])->name('medical-logs.index');
    Route::get('/medical-logs/create', [MedicalLogController::class, 'create'])->name('medical-logs.create');
    Route::post('/medical-logs', [MedicalLogController::class, 'store'])->name('medical-logs.store');
    Route::get('/pets/{pet}/medical-logs/create', [MedicalLogController::class, 'create'])->name('medical-logs.create-for-pet');
    Route::get('/medical-logs/{medicalLog}/edit', [MedicalLogController::class, 'edit'])->name('medical-logs.edit');
    Route::match(['put', 'patch'], '/medical-logs/{medicalLog}', [MedicalLogController::class, 'update'])->name('medical-logs.update');
    Route::patch('/medical-logs/{medicalLog}/verify', [MedicalLogController::class, 'verify'])->name('medical-logs.verify');

    Route::get('/pet-history', [PetHistoryController::class, 'index'])->name('pet-history.index');

    // System Reports & Analytics
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');

    // Admin Notification Routes
    Route::get('/admin/notifications', [\App\Http\Controllers\NotificationController::class, 'index'])->name('admin.notifications.index');
    Route::post('/admin/notifications/mark-all-read', [\App\Http\Controllers\NotificationController::class, 'markAllRead'])->name('admin.notifications.markAllRead');
    Route::post('/admin/notifications/mark-read', [\App\Http\Controllers\NotificationController::class, 'markRead'])->name('admin.notifications.markRead');
});

Route::middleware(['auth', 'verified', 'admin'])->group(function () {
    // Admin Exclusive Reports Export
    Route::get('/reports/export/pdf', [ReportController::class, 'exportPdf'])->name('reports.export.pdf');

    // Admin Exclusive Actions
    Route::delete('/pets/{pet}', [PetController::class, 'destroy'])->name('pets.destroy');
    Route::delete('/medical-logs/{medicalLog}', [MedicalLogController::class, 'destroy'])->name('medical-logs.destroy');
    Route::patch('/adopters/{id}/status', [\App\Http\Controllers\AdopterProfileController::class, 'updateStatus'])->name('adopters.update-status');

    // Staff Management
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::patch('/users/{user}/staff-profile', [UserController::class, 'updateStaffProfile'])->name('users.update-staff-profile');
    Route::post('/users/{user}/toggle-status', [UserController::class, 'toggleStaffStatus'])->name('users.toggle-status');
    Route::post('/users/{user}/resend-verification', [UserController::class, 'resendVerification'])->name('users.resend-verification');
});

// Public signed route for contract downloads — accessible by mobile browsers without web session
Route::get('/contract/{id}/download', [\App\Http\Controllers\AdoptionApplicationController::class, 'downloadContract'])->name('contract.download')->middleware('signed:relative');

require __DIR__.'/auth.php';