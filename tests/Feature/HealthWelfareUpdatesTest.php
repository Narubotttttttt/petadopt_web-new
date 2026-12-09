<?php

namespace Tests\Feature;

use App\Models\AdoptersProfile;
use App\Models\Pet;
use App\Models\PetHealthUpdate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HealthWelfareUpdatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_health_welfare_updates(): void
    {
        $this->get('/health-welfare-updates')->assertRedirect('/login');
        $this->patch('/health-welfare-updates/1/review')->assertRedirect('/login');
    }

    public function test_admin_and_staff_can_view_health_welfare_updates_page(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $responseAdmin = $this->actingAs($admin)->get('/health-welfare-updates');
        $responseAdmin->assertStatus(200);
        $responseAdmin->assertSeeText('Monthly Pet Updates');
        $responseAdmin->assertSeeText('Vaccination updates');
        $responseAdmin->assertSeeText('Pet Dedications');
        $responseAdmin->assertSeeText('Health & Welfare');

        $responseStaff = $this->actingAs($staff)->get('/health-welfare-updates');
        $responseStaff->assertStatus(200);
        $responseStaff->assertSeeText('Monthly Pet Updates');
    }

    public function test_staff_can_review_deceased_report_via_health_welfare_route(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $adopterUser = User::factory()->create([
            'role' => 'adopter',
            'name' => 'Carla Diaz',
            'email' => 'carla@example.com',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Bella',
            'type' => 'cat',
            'breed' => 'Puspin',
            'status' => 'deceased',
            'age' => 5,
            'gender' => 'female',
            'size' => 'small',
            'added_by_user_id' => $staff->id,
        ]);

        $report = PetHealthUpdate::create([
            'pet_id' => $pet->id,
            'user_id' => $adopterUser->id,
            'photo_path' => 'pet-updates/bella.jpg',
            'health_status' => 'deceased',
            'notes' => 'Passed away due to old age.',
            'check_in_date' => now()->toDateString(),
            'status' => 'memorial_recorded',
            'review_decision' => 'pending',
        ]);

        $response = $this->actingAs($staff)->patch("/health-welfare-updates/{$report->id}/review", [
            'decision' => 'cleared_accidental',
            'staff_remarks' => 'Confirmed old age.',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('pet_health_updates', [
            'id' => $report->id,
            'review_decision' => 'cleared_accidental',
            'staff_remarks' => 'Confirmed old age.',
            'status' => 'memorial_cleared',
        ]);
    }

    public function test_sidebar_contains_health_and_welfare_updates_link(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get('/adopters');
        $response->assertStatus(200);
        $response->assertSeeText('Health & Welfare');
        $response->assertSee(route('health-welfare-updates.index'));
    }

    public function test_sidebar_displays_red_dot_when_new_health_welfare_update_is_submitted(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $adopter = User::factory()->create([
            'role' => 'adopter',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Charlie',
            'type' => 'dog',
            'breed' => 'Aspin',
            'status' => 'adopted',
            'age' => 2,
            'gender' => 'male',
            'size' => 'medium',
            'added_by_user_id' => $admin->id,
        ]);

        // First, mark current updates viewed so baseline is established
        \App\Services\AdminNotificationService::markHealthWelfareUpdatesViewed();

        // Baseline: no new updates
        $response = $this->actingAs($admin)->get('/adopters');
        $response->assertDontSee('data-testid="new-health-welfare-indicator"', false);

        // Submitting 1: Routine Monthly Pet Health Update
        PetHealthUpdate::create([
            'pet_id' => $pet->id,
            'user_id' => $adopter->id,
            'photo_path' => 'pet-updates/charlie.jpg',
            'health_status' => 'healthy',
            'notes' => 'Charlie is energetic and eating well.',
            'check_in_date' => now()->toDateString(),
            'status' => 'submitted',
        ]);

        // Red dot indicator appears on sidebar
        $response = $this->actingAs($admin)->get('/adopters');
        $response->assertSee('data-testid="new-health-welfare-indicator"', false);

        // Visiting Health & Welfare page marks updates as viewed
        $this->actingAs($admin)->get('/health-welfare-updates')->assertStatus(200);

        // Red dot disappears
        $response = $this->actingAs($admin)->get('/adopters');
        $response->assertDontSee('data-testid="new-health-welfare-indicator"', false);
    }

    public function test_health_welfare_mark_viewed_endpoint(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $response = $this->actingAs($admin)->postJson('/health-welfare-updates/mark-viewed');
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
    }

    public function test_health_welfare_photo_urls_use_proxied_request_host_instead_of_localhost(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $adopter = User::factory()->create([
            'role' => 'adopter',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Mochi',
            'type' => 'cat',
            'breed' => 'Puspin',
            'status' => 'adopted',
            'age' => 2,
            'gender' => 'female',
            'size' => 'small',
            'added_by_user_id' => $staff->id,
        ]);

        PetHealthUpdate::create([
            'pet_id' => $pet->id,
            'user_id' => $adopter->id,
            'photo_path' => 'health_updates/mochi_checkin.jpg',
            'health_status' => 'healthy',
            'notes' => 'Healthy check-in.',
            'check_in_date' => now()->toDateString(),
            'status' => 'submitted',
        ]);

        PetHealthUpdate::create([
            'pet_id' => $pet->id,
            'user_id' => $adopter->id,
            'photo_path' => 'http://localhost:8000/storage/health_updates/legacy_memorial.jpg',
            'health_status' => 'deceased',
            'notes' => 'Memorial submission.',
            'check_in_date' => now()->toDateString(),
            'status' => 'memorial_recorded',
            'review_decision' => 'pending',
        ]);

        \App\Models\MedicalLog::create([
            'pet_id' => $pet->id,
            'date' => now()->toDateString(),
            'category' => 'vaccination',
            'vaccine_name' => 'Anti-Rabies',
            'is_external' => true,
            'clinic_name' => 'City Vet',
            'proof_photo_path' => 'medical_proofs/mochi_vax.png',
            'verification_status' => 'pending',
            'created_by' => $adopter->id,
        ]);

        $proxyHeaders = [
            'X-Forwarded-Host' => 'caws-petadoption.vercel.app',
            'X-Forwarded-Proto' => 'https',
        ];

        $monthlyResponse = $this->actingAs($staff)
            ->withHeaders($proxyHeaders)
            ->get('/health-welfare-updates?tab=monthly_updates');
        $monthlyResponse->assertStatus(200);
        $monthlyResponse->assertSee('https://caws-petadoption.vercel.app/storage/health_updates/mochi_checkin.jpg', false);
        $monthlyResponse->assertDontSee('http://localhost:8000/storage/health_updates/mochi_checkin.jpg', false);

        $vetResponse = $this->actingAs($staff)
            ->withHeaders($proxyHeaders)
            ->get('/health-welfare-updates?tab=vet_proofs');
        $vetResponse->assertStatus(200);
        $vetResponse->assertSee('https://caws-petadoption.vercel.app/storage/medical_proofs/mochi_vax.png', false);

        $dedicationResponse = $this->actingAs($staff)
            ->withHeaders($proxyHeaders)
            ->get('/health-welfare-updates?tab=pet_dedications');
        $dedicationResponse->assertStatus(200);
        $dedicationResponse->assertSee('https://caws-petadoption.vercel.app/storage/health_updates/legacy_memorial.jpg', false);
        $dedicationResponse->assertDontSee('http://localhost:8000/storage/health_updates/legacy_memorial.jpg', false);
    }

    public function test_monthly_updates_separate_submitted_and_missing_adopters_for_selected_month(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        // 1. Adopted in October, SUBMITTED in November -> shows under Submitted for Nov 2026
        $adopterSubmitted = User::factory()->create([
            'role' => 'adopter',
            'name' => 'Elena Submitted',
            'email' => 'elena@example.com',
            'email_verified_at' => now(),
        ]);
        $petSubmitted = Pet::create([
            'name' => 'Brownie',
            'type' => 'dog',
            'breed' => 'Aspin',
            'status' => 'adopted',
            'added_by_user_id' => $staff->id,
        ]);
        \App\Models\AdoptionApplication::create([
            'pet_id' => $petSubmitted->id,
            'user_id' => $adopterSubmitted->id,
            'applicant_name' => 'Elena Submitted',
            'applicant_email' => $adopterSubmitted->email,
            'status' => 'approved',
            'approved_at' => '2026-10-15 10:00:00',
            'documents_verified_at' => '2026-10-15 10:00:00',
            'staff_signature_path' => 'signatures/staff.png',
        ]);
        PetHealthUpdate::create([
            'pet_id' => $petSubmitted->id,
            'user_id' => $adopterSubmitted->id,
            'photo_path' => 'pet-updates/brownie_nov.jpg',
            'health_status' => 'healthy',
            'notes' => 'Brownie November check-in completed.',
            'check_in_date' => '2026-11-18',
            'status' => 'submitted',
        ]);

        // 2. Adopted in October, MISSING November check-in -> shows under Did Not Submit for Nov 2026
        $adopterMissing = User::factory()->create([
            'role' => 'adopter',
            'name' => 'Marco Missing',
            'email' => 'marco@example.com',
            'email_verified_at' => now(),
        ]);
        $petMissing = Pet::create([
            'name' => 'Nala',
            'type' => 'cat',
            'breed' => 'Puspin',
            'status' => 'adopted',
            'added_by_user_id' => $staff->id,
        ]);
        \App\Models\AdoptionApplication::create([
            'pet_id' => $petMissing->id,
            'user_id' => $adopterMissing->id,
            'applicant_name' => 'Marco Missing',
            'applicant_email' => $adopterMissing->email,
            'status' => 'approved',
            'approved_at' => '2026-10-20 10:00:00',
            'documents_verified_at' => '2026-10-20 10:00:00',
            'staff_signature_path' => 'signatures/staff.png',
        ]);

        // 3. Adopted in December -> must NOT appear as missing in November
        $adopterDec = User::factory()->create([
            'role' => 'adopter',
            'name' => 'Nina December',
            'email' => 'nina@example.com',
            'email_verified_at' => now(),
        ]);
        $petDec = Pet::create([
            'name' => 'Coco',
            'type' => 'dog',
            'breed' => 'Aspin',
            'status' => 'adopted',
            'added_by_user_id' => $staff->id,
        ]);
        \App\Models\AdoptionApplication::create([
            'pet_id' => $petDec->id,
            'user_id' => $adopterDec->id,
            'applicant_name' => 'Nina December',
            'applicant_email' => $adopterDec->email,
            'status' => 'approved',
            'approved_at' => '2026-12-03 10:00:00',
            'documents_verified_at' => '2026-12-03 10:00:00',
            'staff_signature_path' => 'signatures/staff.png',
        ]);

        // 3b. Pet adopted IN November itself -> should NOT appear in November Did Not Submit yet
        $adopterSameMonth = User::factory()->create([
            'role' => 'adopter',
            'name' => 'Sam SameMonth',
            'email' => 'sam.nov@example.com',
            'email_verified_at' => now(),
        ]);
        $petSameMonth = Pet::create([
            'name' => 'Sunny',
            'type' => 'dog',
            'breed' => 'Aspin',
            'status' => 'adopted',
            'added_by_user_id' => $staff->id,
        ]);
        \App\Models\AdoptionApplication::create([
            'pet_id' => $petSameMonth->id,
            'user_id' => $adopterSameMonth->id,
            'applicant_name' => 'Sam SameMonth',
            'applicant_email' => $adopterSameMonth->email,
            'status' => 'approved',
            'approved_at' => '2026-11-08 10:00:00',
            'documents_verified_at' => '2026-11-08 10:00:00',
            'staff_signature_path' => 'signatures/staff.png',
        ]);

        // 4. Deceased pet -> must NOT appear in Did Not Submit
        $adopterDeceased = User::factory()->create([
            'role' => 'adopter',
            'name' => 'Leo Memorial',
            'email' => 'leo@example.com',
            'email_verified_at' => now(),
        ]);
        $petDeceased = Pet::create([
            'name' => 'Shadow',
            'type' => 'cat',
            'breed' => 'Puspin',
            'status' => 'deceased',
            'added_by_user_id' => $staff->id,
        ]);
        \App\Models\AdoptionApplication::create([
            'pet_id' => $petDeceased->id,
            'user_id' => $adopterDeceased->id,
            'applicant_name' => 'Leo Memorial',
            'applicant_email' => $adopterDeceased->email,
            'status' => 'approved',
            'approved_at' => '2026-10-10 10:00:00',
            'documents_verified_at' => '2026-10-10 10:00:00',
            'staff_signature_path' => 'signatures/staff.png',
        ]);
        PetHealthUpdate::create([
            'pet_id' => $petDeceased->id,
            'user_id' => $adopterDeceased->id,
            'photo_path' => 'pet-updates/shadow_memorial.jpg',
            'health_status' => 'deceased',
            'notes' => 'Passed peacefully.',
            'check_in_date' => '2026-11-05',
            'status' => 'memorial_recorded',
        ]);

        $response = $this->actingAs($staff)->get('/health-welfare-updates?tab=monthly_updates&month=2026-11');
        $response->assertStatus(200);
        $response->assertSeeText('Submitted for November 2026 (1)');
        $response->assertSeeText('Elena Submitted');
        $response->assertSeeText('Brownie');
        $response->assertSeeText('Did Not Submit for November 2026 (1)');
        $response->assertSeeText('Marco Missing');
        $response->assertSeeText('Nala');
        $response->assertSeeText('Send Reminder');
        $response->assertSeeText('Notify All Needed (1)');
        $response->assertDontSeeText('Nina December');
        $response->assertDontSeeText('Sam SameMonth');
        $response->assertDontSeeText('Leo Memorial');

        $missingOnly = $this->actingAs($staff)->get('/health-welfare-updates?tab=monthly_updates&month=2026-11&submission=missing');
        $missingOnly->assertStatus(200);
        $missingOnly->assertSeeText('Marco Missing');
        $missingOnly->assertDontSeeText('Elena Submitted');
    }

    public function test_staff_can_send_monthly_reminder_notification_to_missing_adopter_and_bulk(): void
    {
        \Illuminate\Support\Facades\Http::fake([
            'https://oauth2.googleapis.com/*' => \Illuminate\Support\Facades\Http::response(['access_token' => 'mock_token', 'expires_in' => 3600]),
            'https://fcm.googleapis.com/*'    => \Illuminate\Support\Facades\Http::response(['name' => 'projects/mock/messages/123']),
        ]);

        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $adopter = User::factory()->create([
            'role' => 'adopter',
            'name' => 'Marco Missing',
            'email' => 'marco.push@example.com',
            'email_verified_at' => now(),
            'fcm_token' => 'fake_fcm_token_marco',
        ]);

        $pet = Pet::create([
            'name' => 'Nala',
            'type' => 'cat',
            'breed' => 'Puspin',
            'status' => 'adopted',
            'added_by_user_id' => $staff->id,
        ]);

        $app = \App\Models\AdoptionApplication::create([
            'pet_id' => $pet->id,
            'user_id' => $adopter->id,
            'applicant_name' => 'Marco Missing',
            'applicant_email' => $adopter->email,
            'status' => 'approved',
            'approved_at' => '2026-10-20 10:00:00',
            'documents_verified_at' => '2026-10-20 10:00:00',
            'staff_signature_path' => 'signatures/staff.png',
        ]);

        // Guest and non-staff cannot trigger reminder notifications
        $this->post('/health-welfare-updates/send-monthly-reminder', [
            'month' => '2026-11',
            'application_id' => $app->id,
        ])->assertRedirect('/login');

        $this->actingAs($adopter)->post('/health-welfare-updates/send-monthly-reminder', [
            'month' => '2026-11',
            'application_id' => $app->id,
        ])->assertStatus(403);

        // Single adopter reminder
        $singleResponse = $this->actingAs($staff)->post('/health-welfare-updates/send-monthly-reminder', [
            'month' => '2026-11',
            'application_id' => $app->id,
        ]);
        $singleResponse->assertRedirect();
        $singleResponse->assertSessionHas('success');

        \Illuminate\Support\Facades\Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'fcm.googleapis.com')) {
                return false;
            }
            $data = $request->data();
            return ($data['message']['data']['type'] ?? null) === 'monthly_update_reminder'
                && ($data['message']['data']['month'] ?? null) === '2026-11'
                && str_contains($data['message']['notification']['body'] ?? '', 'November 2026')
                && str_contains($data['message']['notification']['body'] ?? '', 'Nala');
        });

        // Bulk reminder for remaining missing adopters
        $bulkResponse = $this->actingAs($staff)->post('/health-welfare-updates/send-monthly-reminder', [
            'month' => '2026-11',
            'send_all' => '1',
        ]);
        $bulkResponse->assertRedirect();
        $bulkResponse->assertSessionHas('success');

        // UI now reflects Resend Reminder after notification recorded
        $afterPage = $this->actingAs($staff)->get('/health-welfare-updates?tab=monthly_updates&month=2026-11');
        $afterPage->assertSeeText('Resend Reminder');
    }

    public function test_vet_proofs_and_dedications_support_month_filtering(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $adopter = User::factory()->create([
            'role' => 'adopter',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Rocky',
            'type' => 'dog',
            'breed' => 'Aspin',
            'status' => 'adopted',
            'added_by_user_id' => $staff->id,
        ]);

        \App\Models\MedicalLog::create([
            'pet_id' => $pet->id,
            'date' => '2026-11-12',
            'category' => 'vaccination',
            'vaccine_name' => 'November Rabies Boost',
            'is_external' => true,
            'clinic_name' => 'CDO Vet Clinic',
            'verification_status' => 'pending',
            'created_by' => $adopter->id,
        ]);

        \App\Models\MedicalLog::create([
            'pet_id' => $pet->id,
            'date' => '2026-12-04',
            'category' => 'vaccination',
            'vaccine_name' => 'December 5-in-1 Boost',
            'is_external' => true,
            'clinic_name' => 'CDO Vet Clinic',
            'verification_status' => 'pending',
            'created_by' => $adopter->id,
        ]);

        $vetNov = $this->actingAs($staff)->get('/health-welfare-updates?tab=vet_proofs&month=2026-11');
        $vetNov->assertStatus(200);
        $vetNov->assertSeeText('November Rabies Boost');
        $vetNov->assertDontSeeText('December 5-in-1 Boost');

        PetHealthUpdate::create([
            'pet_id' => $pet->id,
            'user_id' => $adopter->id,
            'photo_path' => 'pet-updates/rocky_nov_memorial.jpg',
            'health_status' => 'deceased',
            'notes' => 'November memorial story.',
            'check_in_date' => '2026-11-20',
            'status' => 'memorial_recorded',
            'review_decision' => 'pending',
        ]);

        PetHealthUpdate::create([
            'pet_id' => $pet->id,
            'user_id' => $adopter->id,
            'photo_path' => 'pet-updates/rocky_dec_memorial.jpg',
            'health_status' => 'deceased',
            'notes' => 'December memorial story.',
            'check_in_date' => '2026-12-02',
            'status' => 'memorial_recorded',
            'review_decision' => 'pending',
        ]);

        $dedicationNov = $this->actingAs($staff)->get('/health-welfare-updates?tab=pet_dedications&month=2026-11');
        $dedicationNov->assertStatus(200);
        $dedicationNov->assertSeeText('November memorial story.');
        $dedicationNov->assertDontSeeText('December memorial story.');
    }

    public function test_mobile_api_reports_monthly_update_submission_status_for_current_month(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $adopter = User::factory()->create([
            'role' => 'adopter',
            'name' => 'Mobile Adopter',
            'email' => 'mobile.monthly@example.com',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Milo',
            'type' => 'dog',
            'breed' => 'Aspin',
            'status' => 'adopted',
            'added_by_user_id' => $staff->id,
        ]);

        $app = \App\Models\AdoptionApplication::create([
            'pet_id' => $pet->id,
            'user_id' => $adopter->id,
            'applicant_name' => 'Mobile Adopter',
            'applicant_email' => $adopter->email,
            'status' => 'approved',
            'approved_at' => now()->subMonth(),
            'documents_verified_at' => now()->subMonth(),
            'staff_signature_path' => 'signatures/staff.png',
        ]);

        // Before current-month check-in (even with last month check-in)
        PetHealthUpdate::create([
            'adoption_application_id' => $app->id,
            'pet_id' => $pet->id,
            'user_id' => $adopter->id,
            'photo_path' => 'pet-updates/milo_prev.jpg',
            'health_status' => 'healthy',
            'notes' => 'Previous month update.',
            'check_in_date' => now()->subMonthNoOverflow()->toDateString(),
            'status' => 'submitted',
        ]);

        $beforeResp = $this->actingAs($adopter, 'sanctum')->getJson('/api/my-applications');
        $beforeResp->assertOk();
        $beforeApp = collect($beforeResp->json('data'))->firstWhere('id', $app->id);
        $this->assertNotNull($beforeApp);
        $this->assertFalse($beforeApp['monthly_update_submitted_this_month']);
        $this->assertSame(now()->format('F Y'), $beforeApp['current_month_label']);
        $this->assertSame(1, $beforeApp['monthly_updates_count']);

        // After current-month check-in
        PetHealthUpdate::create([
            'adoption_application_id' => $app->id,
            'pet_id' => $pet->id,
            'user_id' => $adopter->id,
            'photo_path' => 'pet-updates/milo_current.jpg',
            'health_status' => 'recovering',
            'notes' => 'Current month update.',
            'check_in_date' => now()->toDateString(),
            'status' => 'submitted',
        ]);

        $afterResp = $this->actingAs($adopter, 'sanctum')->getJson('/api/my-applications');
        $afterResp->assertOk();
        $afterApp = collect($afterResp->json('data'))->firstWhere('id', $app->id);
        $this->assertTrue($afterApp['monthly_update_submitted_this_month']);
        $this->assertSame('recovering', $afterApp['current_month_update_status']);
        $this->assertSame(now()->format('M d, Y'), $afterApp['current_month_update_date']);
        $this->assertSame(2, $afterApp['monthly_updates_count']);
        $this->assertFalse($afterApp['adopted_this_month']);

        // Same-month finalized adoption should defer first required monthly update to next month
        $petThisMonth = Pet::create([
            'name' => 'JojuTest',
            'type' => 'dog',
            'breed' => 'Aspin',
            'status' => 'adopted',
            'added_by_user_id' => $staff->id,
        ]);
        $sameMonthApp = \App\Models\AdoptionApplication::create([
            'pet_id' => $petThisMonth->id,
            'user_id' => $adopter->id,
            'applicant_name' => 'Mobile Adopter',
            'applicant_email' => $adopter->email,
            'status' => 'approved',
            'approved_at' => now(),
            'documents_verified_at' => now(),
            'staff_signature_path' => 'signatures/staff.png',
        ]);

        $sameMonthResp = $this->actingAs($adopter, 'sanctum')->getJson('/api/my-applications');
        $sameMonthResp->assertOk();
        $sameMonthData = collect($sameMonthResp->json('data'))->firstWhere('id', $sameMonthApp->id);
        $this->assertTrue($sameMonthData['adopted_this_month']);
        $this->assertFalse($sameMonthData['monthly_update_due_this_month']);
        $this->assertSame(now()->startOfMonth()->addMonth()->format('F Y'), $sameMonthData['first_monthly_update_month_label']);
    }

    public function test_mobile_api_exposes_deceased_review_decisions_for_home_visit_and_neglect(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $adopter = User::factory()->create([
            'role' => 'adopter',
            'name' => 'Adopter Deceased Test',
            'email' => 'deceased.notif@example.com',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Kobe',
            'type' => 'dog',
            'breed' => 'Aspin',
            'status' => 'deceased',
            'added_by_user_id' => $staff->id,
        ]);

        $app = \App\Models\AdoptionApplication::create([
            'pet_id' => $pet->id,
            'user_id' => $adopter->id,
            'applicant_name' => 'Adopter Deceased Test',
            'applicant_email' => $adopter->email,
            'status' => 'approved',
            'approved_at' => now()->subMonths(2),
            'documents_verified_at' => now()->subMonths(2),
            'staff_signature_path' => 'signatures/staff.png',
        ]);

        $update = PetHealthUpdate::create([
            'adoption_application_id' => $app->id,
            'pet_id' => $pet->id,
            'user_id' => $adopter->id,
            'photo_path' => 'pet-updates/kobe_memorial.jpg',
            'health_status' => 'deceased',
            'notes' => 'Passed suddenly.',
            'check_in_date' => now()->toDateString(),
            'status' => 'memorial_investigating',
            'review_decision' => 'investigation_pending',
            'staff_remarks' => 'Need to visit home this week.',
            'reviewed_by' => $staff->id,
            'reviewed_at' => now(),
        ]);

        $visitResp = $this->actingAs($adopter, 'sanctum')->getJson('/api/my-applications');
        $visitResp->assertOk();
        $visitApp = collect($visitResp->json('data'))->firstWhere('id', $app->id);
        $this->assertTrue($visitApp['is_deceased']);
        $this->assertSame('investigation_pending', $visitApp['deceased_review_decision']);
        $this->assertSame('Need to visit home this week.', $visitApp['deceased_staff_remarks']);
        $this->assertNotEmpty($visitApp['deceased_reviewed_at']);

        $update->update([
            'status' => 'memorial_neglect',
            'review_decision' => 'neglect_confirmed',
            'staff_remarks' => 'Unsafe living conditions found.',
        ]);

        $neglectResp = $this->actingAs($adopter, 'sanctum')->getJson('/api/my-applications');
        $neglectResp->assertOk();
        $neglectApp = collect($neglectResp->json('data'))->firstWhere('id', $app->id);
        $this->assertSame('neglect_confirmed', $neglectApp['deceased_review_decision']);
        $this->assertSame('Unsafe living conditions found.', $neglectApp['deceased_staff_remarks']);
    }

    public function test_dedications_pill_counts_match_active_month_and_search_filters(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $adopter = User::factory()->create(['role' => 'adopter', 'email_verified_at' => now()]);

        $petNovNatural = Pet::create([
            'name' => 'King',
            'type' => 'dog',
            'breed' => 'Aspin',
            'status' => 'deceased',
            'added_by_user_id' => $staff->id,
        ]);

        $petDecNeglect = Pet::create([
            'name' => 'Joju',
            'type' => 'dog',
            'breed' => 'Aspin',
            'status' => 'deceased',
            'added_by_user_id' => $staff->id,
        ]);

        PetHealthUpdate::create([
            'pet_id' => $petNovNatural->id,
            'user_id' => $adopter->id,
            'photo_path' => 'pet-updates/king_memorial.jpg',
            'health_status' => 'deceased',
            'notes' => 'Natural old age passing in Nov.',
            'check_in_date' => '2026-11-20',
            'status' => 'memorial_cleared',
            'review_decision' => 'cleared_accidental',
        ]);

        PetHealthUpdate::create([
            'pet_id' => $petDecNeglect->id,
            'user_id' => $adopter->id,
            'photo_path' => 'pet-updates/joju_memorial.jpg',
            'health_status' => 'deceased',
            'notes' => 'Neglect confirmed in Dec.',
            'check_in_date' => '2026-12-09',
            'status' => 'memorial_neglect',
            'review_decision' => 'neglect_confirmed',
        ]);

        // December month filter should scope Natural to (0) and Neglect to (1) instead of all-time (1)
        $decResp = $this->actingAs($staff)->get('/health-welfare-updates?tab=pet_dedications&month=2026-12');
        $decResp->assertStatus(200);
        $decResp->assertViewHas('totalDedicationsCount', 1);
        $decResp->assertViewHas('clearedDeceasedCount', 0);
        $decResp->assertViewHas('neglectDeceasedCount', 1);
        $decResp->assertViewHas('allTimeDedicationsCount', 2);
        $decResp->assertSeeText('All (1)');
        $decResp->assertSeeText('Natural (0)');
        $decResp->assertSeeText('Neglect (1)');

        // Search filter should scope pill counts to the matching records
        $searchResp = $this->actingAs($staff)->get('/health-welfare-updates?tab=pet_dedications&search=King');
        $searchResp->assertStatus(200);
        $searchResp->assertViewHas('totalDedicationsCount', 1);
        $searchResp->assertViewHas('clearedDeceasedCount', 1);
        $searchResp->assertViewHas('neglectDeceasedCount', 0);
        $searchResp->assertSeeText('Natural (1)');
        $searchResp->assertSeeText('Neglect (0)');
    }
}
