<?php

namespace Tests\Feature;

use App\Models\AdoptionApplication;
use App\Models\Pet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdoptionApplicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_view_adoption_application_page(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Cooper',
            'type' => 'dog',
            'status' => 'available',
        ]);

        $app = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Mark Cruz',
            'applicant_email' => 'mark@example.com',
            'applicant_phone' => '09123456780',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($staff)->get(route('adoption-applications.show', $app));

        $response->assertStatus(200);
        $response->assertSee('Adoption Decision');
        $response->assertSee('Schedule Final Screening');
        $response->assertSee('Reject');
    }

    public function test_staff_can_approve_adoption_application(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Buddy',
            'type' => 'dog',
            'status' => 'available',
        ]);

        $app = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Sarah Connor',
            'applicant_email' => 'sarah@example.com',
            'applicant_phone' => '09987654321',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($staff)->patch(route('adoption-applications.update', $app), [
            'status' => 'approved',
            'scheduled_at' => now()->addDays(3)->format('Y-m-d'),
            'event_location' => 'Centrio Mall CDO',
            'event_notes' => 'Please bring carrier and valid ID.',
            'evaluation_notes' => 'Screened and approved by shelter staff member.',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('adoption_applications', [
            'id' => $app->id,
            'status' => 'approved',
            'event_location' => 'Centrio Mall CDO',
        ]);

        $pet->refresh();
        $this->assertEquals('pending', $pet->status);
    }

    public function test_staff_can_reject_adoption_application(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Daisy',
            'type' => 'cat',
            'status' => 'available',
        ]);

        $app = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'John Doe',
            'applicant_email' => 'john.doe@example.com',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($staff)->patch(route('adoption-applications.update', $app), [
            'status' => 'rejected',
            'rejection_reason' => 'Housing conditions do not permit pets at this time.',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('adoption_applications', [
            'id' => $app->id,
            'status' => 'rejected',
            'rejection_reason' => 'Housing conditions do not permit pets at this time.',
        ]);
    }

    public function test_decision_dropdown_rejects_pending_or_under_review(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Rocky',
            'type' => 'dog',
            'status' => 'available',
        ]);

        $app = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Jane Doe',
            'applicant_email' => 'jane@example.com',
            'status' => 'pending',
        ]);

        $responsePending = $this->actingAs($staff)->patch(route('adoption-applications.update', $app), [
            'status' => 'pending',
        ]);
        $responsePending->assertSessionHasErrors('status');

        $responseUnderReview = $this->actingAs($staff)->patch(route('adoption-applications.update', $app), [
            'status' => 'under_review',
        ]);
        $responseUnderReview->assertSessionHasErrors('status');
    }

    public function test_staff_rejecting_application_triggers_push_notification_dispatch(): void
    {
        \Illuminate\Support\Facades\Log::spy();

        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Milo',
            'type' => 'cat',
            'status' => 'available',
        ]);

        $applicant = User::factory()->create([
            'email' => 'milo_applicant@example.com',
            'fcm_token' => null,
        ]);

        $app = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Milo Lover',
            'applicant_email' => $applicant->email,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($staff)->patch(route('adoption-applications.update', $app), [
            'status' => 'rejected',
            'rejection_reason' => 'Applicant does not meet fenced yard criteria.',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('adoption_applications', [
            'id' => $app->id,
            'status' => 'rejected',
            'rejection_reason' => 'Applicant does not meet fenced yard criteria.',
        ]);

        // Verifies that FirebaseNotificationService::sendToUser was invoked for this rejection
        \Illuminate\Support\Facades\Log::shouldHaveReceived('info')
            ->withArgs(fn($message) => str_contains($message, 'FCM:') && str_contains($message, 'milo_applicant@example.com'));
    }

    public function test_staff_rejecting_without_reason_fails_validation(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Oliver',
            'type' => 'cat',
            'status' => 'available',
        ]);

        $app = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Sam Smith',
            'applicant_email' => 'sam@example.com',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($staff)->patch(route('adoption-applications.update', $app), [
            'status' => 'rejected',
            'rejection_reason' => '',
            'evaluation_notes' => '',
        ]);

        $response->assertSessionHasErrors('rejection_reason');
    }

    public function test_approving_without_event_location_or_instructions_fails_validation(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Charlie',
            'type' => 'dog',
            'status' => 'available',
        ]);

        $app = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Lucy Green',
            'applicant_email' => 'lucy@example.com',
            'status' => 'pending',
        ]);

        // Attempt approve without event location and instructions
        $response = $this->actingAs($staff)->patch(route('adoption-applications.update', $app), [
            'status' => 'approved',
            'event_location' => '',
            'event_notes' => '',
        ]);

        $response->assertSessionHasErrors(['event_location', 'event_notes']);
    }

    public function test_screening_recommendation_is_not_displayed_on_page(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Bella',
            'type' => 'dog',
            'status' => 'available',
        ]);

        $app = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Emma Watson',
            'applicant_email' => 'emma@example.com',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($staff)->get(route('adoption-applications.show', $app));
        $response->assertStatus(200);
        $response->assertDontSee('Screening Recommendation');
    }

    public function test_staff_cannot_access_staff_management(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $response = $this->actingAs($staff)->get(route('users.index'));

        // Staff middleware redirects non-admins or returns forbidden
        $response->assertForbidden();
    }

    public function test_admin_can_access_staff_management(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get(route('users.index'));

        $response->assertStatus(200);
    }

    public function test_contract_download_is_blocked_if_adopter_has_not_signed(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Kona',
            'type' => 'dog',
            'status' => 'adopted',
        ]);

        $app = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Alex Rivera',
            'applicant_email' => 'alex@example.com',
            'status' => 'approved',
            'signature_path' => null,
        ]);

        $response = $this->actingAs($staff)->get(route('adoption-applications.contract', $app));

        $response->assertStatus(422);
        $response->assertJsonFragment([
            'error' => 'The adoption contract must be digitally signed by the adopter before downloading or printing.'
        ]);
    }

    public function test_api_contract_download_url_is_blocked_if_adopter_has_not_signed(): void
    {
        $adopter = User::factory()->create([
            'email' => 'adopter_api@example.com',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Simba',
            'type' => 'cat',
            'status' => 'adopted',
        ]);

        $app = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Adopter API',
            'applicant_email' => $adopter->email,
            'status' => 'approved',
            'signature_path' => null,
        ]);

        $response = $this->actingAs($adopter, 'sanctum')->getJson("/api/adoption-applications/{$app->id}/contract");

        $response->assertStatus(422);
        $response->assertJson([
            'success' => false,
            'message' => 'The adoption contract must be digitally signed by the adopter before downloading.',
        ]);
    }

    public function test_show_page_displays_awaiting_signature_when_unsigned(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Luna',
            'type' => 'dog',
            'status' => 'available',
        ]);

        $app = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Luna Fan',
            'applicant_email' => 'luna@example.com',
            'status' => 'approved',
            'signature_path' => null,
        ]);

        $response = $this->actingAs($staff)->get(route('adoption-applications.show', $app));

        $response->assertStatus(200);
        $response->assertSee('Pre-Signature Pending');
        $response->assertDontSee('Print Official Contract');

        // Now attach adopter pre-signature
        $app->update(['signature_path' => 'signatures/dummy.png']);

        $responseWithSig = $this->actingAs($staff)->get(route('adoption-applications.show', $app));
        $responseWithSig->assertStatus(200);
        $responseWithSig->assertSee('Preview Contract PDF');

        // Now finalize handover
        $app->update([
            'staff_signature_path' => 'signatures/staff_dummy.png',
            'documents_verified_at' => now(),
            'id_document_verified' => true,
            'barangay_cert_verified' => true,
        ]);

        $responseWithFinalized = $this->actingAs($staff)->get(route('adoption-applications.show', $app));
        $responseWithFinalized->assertStatus(200);
        $responseWithFinalized->assertSee('Print Official Adoption Contract');
    }

    public function test_contract_download_is_locked_for_adopter_until_physical_verification_finalized(): void
    {
        $adopterUser = User::factory()->create([
            'role' => 'adopter',
            'email' => 'adopter_pre_sign@example.com',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Bantay',
            'type' => 'dog',
            'status' => 'available',
        ]);

        $app = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Adopter Pre Sign',
            'applicant_email' => $adopterUser->email,
            'status' => 'approved',
            'signature_path' => 'signatures/adopter_sig.png',
            'signed_at' => now(),
        ]);

        // 1. Unfinalized (pre-signed only): API contract endpoint returns 403
        $apiResponse = $this->actingAs($adopterUser, 'sanctum')
            ->getJson("/api/adoption-applications/{$app->id}/contract");

        $apiResponse->assertStatus(403);
        $apiResponse->assertJsonFragment([
            'success' => false,
        ]);

        // 2. Direct contract download route returns 403 for adopter
        $downloadResponse = $this->actingAs($adopterUser)->get(route('contract.download', [
            'id' => $app->id,
        ]));
        $downloadResponse->assertStatus(403);

        // 3. Staff verifies documents and finalizes handover
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);
        \App\Models\StaffProfile::create([
            'user_id' => $staff->id,
            'staff_code' => 'STF-0099',
            'full_name' => $staff->name,
            'status' => 'active',
            'digital_signature_path' => 'signatures/staff_saved.png',
        ]);
        \Illuminate\Support\Facades\Storage::disk('public')->put('signatures/staff_saved.png', 'fake_staff_sig');

        $finalizeResponse = $this->actingAs($staff)->post(route('adoption-applications.finalize-handover', $app), [
            'id_document_verified' => '1',
            'barangay_cert_verified' => '1',
            'use_saved_signature' => '1',
        ]);

        $finalizeResponse->assertRedirect();
        $this->assertTrue($app->fresh()->is_finalized);

        // 4. Now API contract endpoint unlocks for adopter
        $apiUnlocked = $this->actingAs($adopterUser, 'sanctum')
            ->getJson("/api/adoption-applications/{$app->id}/contract");
        $apiUnlocked->assertStatus(200);
        $apiUnlocked->assertJsonStructure(['url']);
    }

    public function test_signed_contract_download_works_across_fluctuating_proxy_scheme_headers(): void
    {
        $adopterUser = User::factory()->create([
            'role' => 'adopter',
            'email' => 'adopter_proxy@example.com',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Kobe',
            'type' => 'dog',
            'status' => 'adopted',
        ]);

        $app = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Adopter Proxy Test',
            'applicant_email' => $adopterUser->email,
            'status' => 'approved',
            'signature_path' => 'signatures/adopter_sig.png',
            'signed_at' => now(),
            'documents_verified_at' => now(),
            'staff_signature_path' => 'signatures/staff_sig.png',
            'staff_signed_at' => now(),
        ]);

        // Simulate Vercel sending X-Forwarded-Host with fluctuating X-Forwarded-Proto=http
        $apiResponse = $this->actingAs($adopterUser, 'sanctum')
            ->withHeaders([
                'X-Forwarded-Host' => 'caws-petadoption.vercel.app',
                'X-Forwarded-Proto' => 'http',
            ])
            ->getJson("/api/adoption-applications/{$app->id}/contract");

        $apiResponse->assertStatus(200);
        $signedUrl = $apiResponse->json('url');
        $this->assertStringStartsWith('https://caws-petadoption.vercel.app/contract/' . $app->id . '/download?', $signedUrl);

        $parts = parse_url($signedUrl);
        $pathAndQuery = $parts['path'] . '?' . ($parts['query'] ?? '');

        // Both X-Forwarded-Proto=http and X-Forwarded-Proto=https must validate cleanly
        $httpProtoResponse = $this->withHeaders([
            'X-Forwarded-Host' => 'caws-petadoption.vercel.app',
            'X-Forwarded-Proto' => 'http',
        ])->get($pathAndQuery);
        $httpProtoResponse->assertStatus(200);

        $httpsProtoResponse = $this->withHeaders([
            'X-Forwarded-Host' => 'caws-petadoption.vercel.app',
            'X-Forwarded-Proto' => 'https',
        ])->get($pathAndQuery);
        $httpsProtoResponse->assertStatus(200);

        // Tampered signature must still fail with 403
        $tamperedResponse = $this->get($pathAndQuery . 'tampered');
        $tamperedResponse->assertStatus(403);
    }

    public function test_sidebar_displays_red_circle_when_new_request_exists(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Bruno',
            'type' => 'dog',
            'status' => 'available',
        ]);

        AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'John Doe',
            'applicant_email' => 'john@example.com',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($staff)->get(route('dashboard'));

        $response->assertStatus(200);
        $response->assertSee('data-testid="new-adoption-request-indicator"', false);
    }

    public function test_sidebar_does_not_display_red_circle_when_no_new_requests(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $response = $this->actingAs($staff)->get(route('dashboard'));

        $response->assertStatus(200);
        $response->assertDontSee('data-testid="new-adoption-request-indicator"', false);
    }

    public function test_sidebar_red_circle_disappears_when_adoption_requests_viewed_and_reappears_on_new_request(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Bruno',
            'type' => 'dog',
            'status' => 'available',
        ]);

        $app1 = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'John Doe',
            'applicant_email' => 'john@example.com',
            'status' => 'pending',
        ]);

        // Indicator visible before visiting
        $beforeVisit = $this->actingAs($staff)->get(route('dashboard'));
        $beforeVisit->assertSee('data-testid="new-adoption-request-indicator"', false);

        // Staff visits Adoption Requests (simulating click / navigation)
        $visit = $this->actingAs($staff)->get(route('adoption-applications.index'));
        $visit->assertStatus(200);

        // Indicator should now disappear on Dashboard and across other pages
        $afterVisit = $this->actingAs($staff)->get(route('dashboard'));
        $afterVisit->assertDontSee('data-testid="new-adoption-request-indicator"', false);

        // A new adoption application arrives later
        AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Jane Smith',
            'applicant_email' => 'jane@example.com',
            'status' => 'pending',
        ]);

        // Indicator should reappear
        $afterNewApp = $this->actingAs($staff)->get(route('dashboard'));
        $afterNewApp->assertSee('data-testid="new-adoption-request-indicator"', false);

        // Staff clicks it via mark-viewed endpoint
        $this->actingAs($staff)->post(route('adoption-applications.mark-viewed'));

        // Indicator disappears again
        $afterDismiss = $this->actingAs($staff)->get(route('dashboard'));
        $afterDismiss->assertDontSee('data-testid="new-adoption-request-indicator"', false);
    }

    public function test_adopter_can_update_pet_name_via_api(): void
    {
        $adopter = User::factory()->create([
            'role' => 'adopter',
            'email' => 'milo_parent@example.com',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => null,
            'type' => 'dog',
            'breed' => 'Aspin',
            'status' => 'adopted',
        ]);

        $app = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Milo Parent',
            'applicant_email' => $adopter->email,
            'status' => 'approved',
            'message' => "Address: Carmen, CDO\nHome Type: House",
        ]);

        $response = $this->actingAs($adopter, 'sanctum')->postJson("/api/pets/{$pet->id}/update-name", [
            'name' => 'Rocky Balboa',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'pet_name' => 'Rocky Balboa',
            'pet' => [
                'id' => $pet->id,
                'name' => 'Rocky Balboa',
            ],
        ]);

        // Verify Pet database record was updated
        $pet->refresh();
        $this->assertEquals('Rocky Balboa', $pet->name);

        // Verify application message updated with Proposed Pet Name
        $app->refresh();
        $this->assertStringContainsString('Proposed Pet Name: Rocky Balboa', $app->message);

        // Verify unauthorized user cannot update someone else's pet
        $stranger = User::factory()->create(['role' => 'adopter', 'email' => 'stranger@example.com']);
        $unauthResponse = $this->actingAs($stranger, 'sanctum')->postJson("/api/pets/{$pet->id}/update-name", [
            'name' => 'Hacked Name',
        ]);
        $unauthResponse->assertStatus(403);
    }

    public function test_application_stores_recommendation_source_and_compatibility_score(): void
    {
        $adopter = User::factory()->create(['role' => 'adopter']);
        $pet = Pet::create([
            'name' => 'Charlie',
            'type' => 'dog',
            'status' => 'available',
        ]);

        $response = $this->actingAs($adopter, 'sanctum')->postJson('/api/adoption-applications', [
            'pet_id'               => $pet->id,
            'full_name'            => 'Jane Doe',
            'phone'                => '09123456789',
            'address'              => 'Cagayan de Oro City',
            'application_source'   => 'recommendation',
            'compatibility_score'  => 92.5,
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('adoption_applications', [
            'pet_id'              => $pet->id,
            'applicant_name'      => 'Jane Doe',
            'application_source'  => 'recommendation',
            'compatibility_score' => 92.5,
        ]);
    }

    public function test_application_defaults_to_recommendation(): void
    {
        $adopter = User::factory()->create(['role' => 'adopter']);
        $pet = Pet::create([
            'name' => 'Bella',
            'type' => 'cat',
            'status' => 'available',
        ]);

        $response = $this->actingAs($adopter, 'sanctum')->postJson('/api/adoption-applications', [
            'pet_id'    => $pet->id,
            'full_name' => 'John Smith',
            'phone'     => '09987654321',
            'address'   => 'Iligan City',
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('adoption_applications', [
            'pet_id'              => $pet->id,
            'applicant_name'      => 'John Smith',
            'application_source'  => 'recommendation',
            'compatibility_score' => null,
        ]);
    }

    public function test_adopter_can_get_prefill_data_from_quiz_preferences(): void
    {
        $adopter = User::factory()->create([
            'role'  => 'adopter',
            'name'  => 'Alice Walker',
        ]);

        \App\Models\AdoptersProfile::create([
            'user_id'      => $adopter->id,
            'email'        => $adopter->email,
            'adopter_code' => 'ADP-9999',
            'full_name'    => 'Alice Walker',
            'phone'        => '09171234567',
            'address'      => 'Barangay Macasandig, CDO',
            'city'         => 'Cagayan de Oro City',
            'province'     => 'Misamis Oriental',
            'status'       => 'active',
        ]);

        \App\Models\AdopterCompatibilityProfile::create([
            'user_id'            => $adopter->id,
            'preferred_species'  => 'dog',
            'living_environment' => 'apartment',
            'pet_experience'     => 'experienced',
            'has_other_pets'     => true,
            'has_children'       => false,
            'activity_level'     => 'moderate',
        ]);

        $pet = Pet::create([
            'name'   => 'Cooper',
            'type'   => 'dog',
            'status' => 'available',
        ]);

        $response = $this->actingAs($adopter, 'sanctum')
            ->getJson('/api/adoption-applications/prefill?pet_id=' . $pet->id);

        $response->assertStatus(200);
        $response->assertJson([
            'success'            => true,
            'has_quiz_completed' => true,
            'prefill'            => [
                'full_name'          => 'Alice Walker',
                'email'              => $adopter->email,
                'phone'              => '09171234567',
                'address'            => 'Barangay Macasandig, CDO',
                'home_type'          => 'Apartment / Condo',
                'living_environment' => 'apartment',
                'has_other_pets'     => true,
                'has_experience'     => true,
            ],
            'existing_application' => null,
        ]);
    }

    public function test_application_automatically_populates_missing_fields_from_quiz_preference(): void
    {
        $adopter = User::factory()->create([
            'role'  => 'adopter',
            'name'  => 'Bob Builder',
        ]);

        \App\Models\AdoptersProfile::create([
            'user_id'      => $adopter->id,
            'email'        => $adopter->email,
            'adopter_code' => 'ADP-8888',
            'full_name'    => 'Bob Builder',
            'phone'        => '09223334444',
            'address'      => 'Carmen, CDO',
            'status'       => 'active',
        ]);

        \App\Models\AdopterCompatibilityProfile::create([
            'user_id'            => $adopter->id,
            'preferred_species'  => 'cat',
            'living_environment' => 'house_with_yard',
            'pet_experience'     => 'experienced',
            'has_other_pets'     => false,
            'has_children'       => true,
            'activity_level'     => 'calm',
        ]);

        $pet = Pet::create([
            'name'   => 'Whiskers',
            'type'   => 'cat',
            'status' => 'available',
        ]);

        $response = $this->actingAs($adopter, 'sanctum')->postJson('/api/adoption-applications', [
            'pet_id'    => $pet->id,
            'full_name' => 'Bob Builder',
            'phone'     => '09223334444',
            'address'   => 'Carmen, CDO',
        ]);

        $response->assertStatus(201);
        $app = AdoptionApplication::where('pet_id', $pet->id)->first();
        $this->assertNotNull($app);
        $this->assertEquals('recommendation', $app->application_source);
        $this->assertStringContainsString('Home Type: House with Yard', $app->message);
        $this->assertStringContainsString('Has Other Pets: No', $app->message);
        $this->assertStringContainsString('Has Pet Experience: Yes', $app->message);
    }

    public function test_admin_and_staff_see_recommendation_match_on_show_page(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $pet = Pet::create([
            'name' => 'Rocky',
            'type' => 'dog',
            'status' => 'available',
        ]);

        $app = AdoptionApplication::create([
            'pet_id'              => $pet->id,
            'applicant_name'      => 'Elena Gilbert',
            'applicant_email'     => 'elena@example.com',
            'applicant_phone'     => '09112223334',
            'status'              => 'pending',
            'application_source'  => 'recommendation',
            'compatibility_score' => 88.0,
        ]);

        $response = $this->actingAs($admin)->get(route('adoption-applications.show', $app));

        $response->assertStatus(200);
        $response->assertSee('Pet Recommendation Match');
        $response->assertSee('Quiz Match');
        $response->assertSee('88%');
        $response->assertSee('High Compatibility');
    }

    public function test_admin_and_staff_do_not_see_manual_browsing_indicator_on_show_page(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $pet = Pet::create([
            'name' => 'Luna',
            'type' => 'cat',
            'status' => 'available',
        ]);

        $app = AdoptionApplication::create([
            'pet_id'              => $pet->id,
            'applicant_name'      => 'Damon Salvatore',
            'applicant_email'     => 'damon@example.com',
            'applicant_phone'     => '09223334445',
            'status'              => 'pending',
            'application_source'  => 'manual_browsing',
        ]);

        $response = $this->actingAs($staff)->get(route('adoption-applications.show', $app));

        $response->assertStatus(200);
        $response->assertDontSee('Manual Catalog Browsing');
        $response->assertDontSee('Manual Origin');
        $response->assertDontSee('Catalog Search');
    }

    public function test_admin_and_staff_see_origin_badges_on_index_page(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $pet1 = Pet::create(['name' => 'Pet One', 'type' => 'dog', 'status' => 'available']);
        $pet2 = Pet::create(['name' => 'Pet Two', 'type' => 'cat', 'status' => 'available']);

        AdoptionApplication::create([
            'pet_id'              => $pet1->id,
            'applicant_name'      => 'Rec User',
            'applicant_email'     => 'rec@example.com',
            'status'              => 'pending',
            'application_source'  => 'recommendation',
            'compatibility_score' => 95.0,
        ]);

        AdoptionApplication::create([
            'pet_id'              => $pet2->id,
            'applicant_name'      => 'Manual User',
            'applicant_email'     => 'manual@example.com',
            'status'              => 'pending',
            'application_source'  => 'manual_browsing',
        ]);

        $response = $this->actingAs($staff)->get(route('adoption-applications.index'));

        $response->assertStatus(200);
        $response->assertSee('Quiz Match');
        $response->assertSee('95%');
        $response->assertDontSee('Direct Browse');
    }

    public function test_competing_applications_are_placed_on_priority_waitlist_when_primary_is_approved(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name'   => 'Max',
            'type'   => 'dog',
            'status' => 'available',
        ]);

        $appPrimary = AdoptionApplication::create([
            'pet_id'              => $pet->id,
            'applicant_name'      => 'Alice Primary',
            'applicant_email'     => 'alice@example.com',
            'status'              => 'pending',
            'compatibility_score' => 92.0,
        ]);

        $appSecondary = AdoptionApplication::create([
            'pet_id'              => $pet->id,
            'applicant_name'      => 'Bob Backup',
            'applicant_email'     => 'bob@example.com',
            'status'              => 'pending',
            'compatibility_score' => 78.0,
        ]);

        $response = $this->actingAs($staff)->patch(route('adoption-applications.update', $appPrimary), [
            'status'         => 'approved',
            'scheduled_at'   => now()->addDays(5)->format('Y-m-d'),
            'event_location' => 'Centrio Mall CDO',
            'event_notes'    => 'Bring valid ID for screening.',
        ]);

        $response->assertRedirect();

        // Primary is approved/scheduled
        $this->assertEquals('approved', $appPrimary->fresh()->status);

        // Secondary is placed on priority waitlist (under_review), NOT rejected
        $this->assertEquals('under_review', $appSecondary->fresh()->status);
    }

    public function test_show_page_displays_applicant_queue_when_multiple_applicants_exist(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name'   => 'Bella',
            'type'   => 'dog',
            'status' => 'available',
        ]);

        $app1 = AdoptionApplication::create([
            'pet_id'              => $pet->id,
            'applicant_name'      => 'First Applicant',
            'applicant_email'     => 'first@example.com',
            'status'              => 'pending',
            'compatibility_score' => 88.0,
        ]);

        $app2 = AdoptionApplication::create([
            'pet_id'              => $pet->id,
            'applicant_name'      => 'Second Applicant',
            'applicant_email'     => 'second@example.com',
            'status'              => 'pending',
            'compatibility_score' => 75.0,
        ]);

        $response = $this->actingAs($staff)->get(route('adoption-applications.show', $app1));

        $response->assertStatus(200);
        $response->assertSee('Applicant Queue and Priority Ranking');
        $response->assertSee('2 Total Applicants');
        $response->assertSee('Second Applicant');
        $response->assertSee('75% Match');
        $response->assertSee('Schedule Final Screening');
    }

    public function test_adopter_and_staff_signatures_render_with_dark_mode_visibility_classes_on_show_page(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name'   => 'Bella',
            'type'   => 'dog',
            'status' => 'available',
        ]);

        $app = AdoptionApplication::create([
            'pet_id'                 => $pet->id,
            'applicant_name'         => 'Test Adopter',
            'applicant_email'        => 'adopter@example.com',
            'status'                 => 'approved',
            'signature_path'         => 'signatures/adopter_sig.png',
            'staff_signature_path'   => 'signatures/staff_sig.png',
            'id_document_verified'   => true,
            'barangay_cert_verified' => true,
            'documents_verified_at'  => now(),
        ]);

        $response = $this->actingAs($staff)->get(route('adoption-applications.show', $app));

        $response->assertStatus(200);
        $response->assertSee('filter dark:invert dark:brightness-200');
        $response->assertSee('Adopter Digital Signature');
        $response->assertSee('Staff Digital Signature');
    }

    public function test_staff_can_finalize_handover_by_drawing_new_signature_and_saving_to_profile(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Milo',
            'type' => 'cat',
            'status' => 'available',
        ]);

        $app = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Sarah Connor',
            'applicant_email' => 'sarah@example.com',
            'status' => 'approved',
            'signature_path' => 'signatures/adopter_sig.png',
        ]);

        // 1x1 transparent PNG base64
        $fakeBase64 = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

        $response = $this->actingAs($staff)->post(route('adoption-applications.finalize-handover', $app), [
            'id_document_verified' => '1',
            'barangay_cert_verified' => '1',
            'use_saved_signature' => '0',
            'signature_data' => $fakeBase64,
            'save_signature_to_profile' => '1',
        ]);

        $response->assertRedirect();
        $this->assertTrue($app->fresh()->is_finalized);
        $this->assertEquals('adopted', $pet->fresh()->status);
        $this->assertNotNull($app->fresh()->staff_signature_path);

        // Verify it synced to staff profile
        $staffProfile = $staff->fresh()->staffProfile;
        $this->assertNotNull($staffProfile);
        $this->assertEquals($app->fresh()->staff_signature_path, $staffProfile->digital_signature_path);
    }

    public function test_show_page_displays_handover_signing_modal_for_approved_application(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Charlie',
            'type' => 'dog',
            'status' => 'available',
        ]);

        $app = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'John Wick',
            'applicant_email' => 'wick@example.com',
            'status' => 'approved',
            'signature_path' => 'signatures/wick_sig.png',
        ]);

        $response = $this->actingAs($staff)->get(route('adoption-applications.show', $app));

        $response->assertStatus(200);
        $response->assertSee('Adoption Handover');
        $response->assertSee('handoverSignatureCanvas');
        $response->assertSee('Valid Government ID');
        $response->assertSee('Barangay Certificate of Residency');
        $response->assertSee('Sign Handover');
    }

    public function test_staff_can_reset_finalized_handover_to_retest(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Ghost',
            'type' => 'dog',
            'status' => 'adopted',
        ]);

        $app = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Jon Snow',
            'applicant_email' => 'jon@example.com',
            'status' => 'approved',
            'signature_path' => 'signatures/adopter_sig.png',
            'staff_signature_path' => 'signatures/staff_sig.png',
            'staff_id' => $staff->id,
            'staff_name' => $staff->name,
            'staff_signed_at' => now(),
            'documents_verified_at' => now(),
            'id_document_verified' => true,
            'barangay_cert_verified' => true,
        ]);

        $this->assertTrue($app->is_finalized);

        $response = $this->actingAs($staff)->post(route('adoption-applications.reset-handover', $app));

        $response->assertRedirect();
        $this->assertFalse($app->fresh()->is_finalized);
        $this->assertNull($app->fresh()->staff_signature_path);
        $this->assertNull($app->fresh()->documents_verified_at);
        $this->assertEquals('pending', $pet->fresh()->status);
    }

    public function test_user_can_remove_saved_signature_from_profile(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $profile = \App\Models\StaffProfile::create([
            'user_id' => $staff->id,
            'staff_code' => 'STF-TEST',
            'full_name' => $staff->name,
            'status' => 'active',
            'digital_signature_path' => 'signatures/saved_sig.png',
        ]);
        \Illuminate\Support\Facades\Storage::disk('public')->put('signatures/saved_sig.png', 'fake_sig_content');

        $response = $this->actingAs($staff)->delete(route('profile.signature.destroy'));

        $response->assertRedirect(route('profile.edit'));
        $response->assertSessionHas('status', 'signature-deleted');
        $this->assertNull($profile->fresh()->digital_signature_path);
        \Illuminate\Support\Facades\Storage::disk('public')->assertMissing('signatures/saved_sig.png');
    }

    public function test_approving_application_fails_if_another_applicant_is_already_scheduled(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $pet = Pet::create(['name' => 'Cooper', 'type' => 'dog', 'status' => 'available']);

        $app1 = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'First Adopter',
            'applicant_email' => 'first@example.com',
            'status' => 'approved',
        ]);

        $app2 = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Second Adopter',
            'applicant_email' => 'second@example.com',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($staff)->patch(route('adoption-applications.update', $app2), [
            'status' => 'approved',
            'scheduled_at' => now()->addDays(2)->format('Y-m-d H:i:s'),
            'event_location' => 'Centrio Mall CDO',
            'event_notes' => 'Bring documents',
        ]);

        $response->assertSessionHasErrors('status');
        $this->assertEquals('pending', $app2->fresh()->status);
    }

    public function test_approving_application_fails_if_pet_is_already_adopted_or_finalized(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $pet = Pet::create(['name' => 'Cooper', 'type' => 'dog', 'status' => 'adopted']);

        $appFinalized = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Final Adopter',
            'applicant_email' => 'final@example.com',
            'status' => 'approved',
            'staff_signature_path' => 'signatures/staff.png',
            'documents_verified_at' => now(),
        ]);

        $appCompeting = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Late Adopter',
            'applicant_email' => 'late@example.com',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($staff)->patch(route('adoption-applications.update', $appCompeting), [
            'status' => 'approved',
            'scheduled_at' => now()->addDays(2)->format('Y-m-d H:i:s'),
            'event_location' => 'Centrio Mall CDO',
            'event_notes' => 'Bring documents',
        ]);

        $response->assertSessionHasErrors('status');
        $this->assertEquals('pending', $appCompeting->fresh()->status);
    }

    public function test_finalizing_handover_auto_rejects_competing_applications(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $staff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $pet = Pet::create(['name' => 'Bella', 'type' => 'dog', 'status' => 'available']);

        $appPrimary = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Winner Adopter',
            'applicant_email' => 'winner@example.com',
            'status' => 'approved',
            'signature_path' => 'signatures/winner.png',
        ]);

        $appWaitlisted1 = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Waitlist User 1',
            'applicant_email' => 'wait1@example.com',
            'status' => 'under_review',
        ]);

        $appWaitlisted2 = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Waitlist User 2',
            'applicant_email' => 'wait2@example.com',
            'status' => 'pending',
        ]);

        $fakeBase64 = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

        $response = $this->actingAs($staff)->post(route('adoption-applications.finalize-handover', $appPrimary), [
            'id_document_verified' => '1',
            'barangay_cert_verified' => '1',
            'use_saved_signature' => '0',
            'signature_data' => $fakeBase64,
        ]);

        $response->assertRedirect();
        $this->assertTrue($appPrimary->fresh()->is_finalized);
        $this->assertEquals('adopted', $pet->fresh()->status);

        // Verify competing applications were automatically marked as rejected
        $this->assertEquals('rejected', $appWaitlisted1->fresh()->status);
        $this->assertStringContainsString('adopted by another applicant', $appWaitlisted1->fresh()->rejection_reason);

        $this->assertEquals('rejected', $appWaitlisted2->fresh()->status);
        $this->assertStringContainsString('adopted by another applicant', $appWaitlisted2->fresh()->rejection_reason);
    }

    public function test_index_status_tab_filters_and_counts(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $pet = Pet::create(['name' => 'Bruno', 'type' => 'dog', 'status' => 'available']);

        $pendingApp = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Pending Adopter',
            'applicant_email' => 'pending@example.com',
            'status' => 'pending',
        ]);

        $approvedApp = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Scheduled Adopter',
            'applicant_email' => 'scheduled@example.com',
            'status' => 'approved',
        ]);

        $rejectedApp = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Rejected Adopter',
            'applicant_email' => 'rejected@example.com',
            'status' => 'rejected',
        ]);

        // Default view opens 'pending' tab
        $responseDefault = $this->actingAs($staff)->get(route('adoption-applications.index'));
        $responseDefault->assertStatus(200);
        $this->assertEquals('pending', $responseDefault->viewData('activeTab'));
        $appsDefault = $responseDefault->viewData('applications');
        $this->assertTrue($appsDefault->contains('applicant_name', 'Pending Adopter'));
        $this->assertFalse($appsDefault->contains('applicant_name', 'Scheduled Adopter'));
        $this->assertFalse($appsDefault->contains('applicant_name', 'Rejected Adopter'));

        // 'all' query param automatically redirects to 'pending' tab
        $responseAll = $this->actingAs($staff)->get(route('adoption-applications.index', ['status' => 'all']));
        $responseAll->assertRedirect(route('adoption-applications.index', ['status' => 'pending']));

        // 'pending' filter
        $responsePending = $this->actingAs($staff)->get(route('adoption-applications.index', ['status' => 'pending']));
        $responsePending->assertStatus(200);
        $appsPending = $responsePending->viewData('applications');
        $this->assertTrue($appsPending->contains('applicant_name', 'Pending Adopter'));
        $this->assertFalse($appsPending->contains('applicant_name', 'Scheduled Adopter'));
        $this->assertFalse($appsPending->contains('applicant_name', 'Rejected Adopter'));

        // 'scheduled' filter
        $responseScheduled = $this->actingAs($staff)->get(route('adoption-applications.index', ['status' => 'scheduled']));
        $responseScheduled->assertStatus(200);
        $appsScheduled = $responseScheduled->viewData('applications');
        $this->assertFalse($appsScheduled->contains('applicant_name', 'Pending Adopter'));
        $this->assertTrue($appsScheduled->contains('applicant_name', 'Scheduled Adopter'));
        $this->assertFalse($appsScheduled->contains('applicant_name', 'Rejected Adopter'));

        // 'rejected' filter
        $responseRejected = $this->actingAs($staff)->get(route('adoption-applications.index', ['status' => 'rejected']));
        $responseRejected->assertStatus(200);
        $appsRejected = $responseRejected->viewData('applications');
        $this->assertFalse($appsRejected->contains('applicant_name', 'Pending Adopter'));
        $this->assertFalse($appsRejected->contains('applicant_name', 'Scheduled Adopter'));
        $this->assertTrue($appsRejected->contains('applicant_name', 'Rejected Adopter'));

        // Tab counts check
        $counts = $responsePending->viewData('counts');
        $this->assertEquals(3, $counts['all']);
        $this->assertEquals(1, $counts['pending']);
        $this->assertEquals(1, $counts['scheduled']);
        $this->assertEquals(1, $counts['rejected']);
    }

    public function test_staff_can_destroy_adoption_application(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $pet = Pet::create(['name' => 'Spike', 'type' => 'dog', 'status' => 'available']);

        $app = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Spam Bot',
            'applicant_email' => 'spam@example.com',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($staff)->delete(route('adoption-applications.destroy', $app));
        $response->assertRedirect();
        $this->assertDatabaseMissing('adoption_applications', ['id' => $app->id]);
    }

    public function test_pending_tab_red_dot_and_new_badge_lifecycle(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $pet = Pet::create(['name' => 'Cooper', 'type' => 'dog', 'status' => 'available']);

        $app1 = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'First Adopter',
            'applicant_email' => 'first@example.com',
            'status' => 'pending',
            'created_at' => now(),
        ]);

        // 1. Visiting non-pending view (e.g. scheduled) shows unseen pending indicator (red dot & badge)
        $response1 = $this->actingAs($staff)->get(route('adoption-applications.index', ['status' => 'scheduled']));
        $response1->assertStatus(200);
        $this->assertTrue($response1->viewData('hasUnseenPending'));
        $this->assertEquals(1, $response1->viewData('newBadgeCount'));

        // 2. Visiting the 'pending' tab dismisses the indicator
        $response2 = $this->actingAs($staff)->get(route('adoption-applications.index', ['status' => 'pending']));
        $response2->assertStatus(200);
        $this->assertFalse($response2->viewData('hasUnseenPending'));

        // 3. Returning to non-pending view keeps indicator removed because it was already viewed
        $response3 = $this->actingAs($staff)->get(route('adoption-applications.index', ['status' => 'scheduled']));
        $response3->assertStatus(200);
        $this->assertFalse($response3->viewData('hasUnseenPending'));

        // 4. When a new application arrives, indicator is triggered again
        $app2 = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Second Adopter',
            'applicant_email' => 'second@example.com',
            'status' => 'pending',
            'created_at' => now(),
        ]);

        $response4 = $this->actingAs($staff)->get(route('adoption-applications.index', ['status' => 'scheduled']));
        $response4->assertStatus(200);
        $this->assertTrue($response4->viewData('hasUnseenPending'));
        $this->assertEquals(2, $response4->viewData('newBadgeCount'));
    }

    public function test_application_displays_archived_when_pet_adopted_vs_rejected_for_disqualification(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $pet = Pet::create(['name' => 'Simba', 'type' => 'dog', 'status' => 'adopted']);

        // Case 1: Application rejected because pet was adopted by another applicant -> Archived
        $archivedApp = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Archived Candidate',
            'applicant_email' => 'archived@example.com',
            'status' => 'rejected',
            'rejection_reason' => 'This pet has officially been adopted by another applicant.',
        ]);

        $this->assertTrue($archivedApp->is_archived_due_to_adoption);
        $this->assertEquals('Archived', $archivedApp->display_status);

        // Case 2: Application rejected due to document/applicant issues -> Rejected
        $disqualifiedApp = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Disqualified Candidate',
            'applicant_email' => 'disqualified@example.com',
            'status' => 'rejected',
            'rejection_reason' => 'Invalid ID and landlord does not allow pets.',
        ]);

        $this->assertFalse($disqualifiedApp->is_archived_due_to_adoption);
        $this->assertEquals('Rejected', $disqualifiedApp->display_status);

        // Verify index view displays Archived badge for Case 1 and Rejected badge for Case 2
        $indexResponse = $this->actingAs($staff)->get(route('adoption-applications.index', ['status' => 'rejected']));
        $indexResponse->assertStatus(200);
        $indexResponse->assertSee('Archived');
        $indexResponse->assertSee('Rejected');

        // Verify show view for archived candidate
        $showArchivedResponse = $this->actingAs($staff)->get(route('adoption-applications.show', $archivedApp));
        $showArchivedResponse->assertStatus(200);
        $showArchivedResponse->assertSee('Archived Notice');

        // Verify show view for disqualified candidate
        $showDisqualifiedResponse = $this->actingAs($staff)->get(route('adoption-applications.show', $disqualifiedApp));
        $showDisqualifiedResponse->assertStatus(200);
        $showDisqualifiedResponse->assertSee('Rejection Reason Given to Adopter');
    }

    public function test_competing_applications_queue_and_waitlist_indicators(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $pet = Pet::create(['name' => 'Rocky', 'type' => 'dog', 'status' => 'available']);

        // Application 1: Higher score
        $app1 = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Candidate One',
            'applicant_email' => 'one@example.com',
            'status' => 'pending',
            'compatibility_score' => 95.0,
        ]);

        // Application 2: Lower score
        $app2 = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Candidate Two',
            'applicant_email' => 'two@example.com',
            'status' => 'pending',
            'compatibility_score' => 80.0,
        ]);

        $pet->load('adoptionApplications');

        // Before any approval: App 1 is lead, App 2 is queue #2
        $this->assertEquals(2, $app1->competing_active_count);
        $this->assertTrue($app1->is_lead_candidate);
        $this->assertEquals(1, $app1->queue_position);

        $this->assertEquals(2, $app2->competing_active_count);
        $this->assertFalse($app2->is_lead_candidate);
        $this->assertEquals(2, $app2->queue_position);
        $this->assertFalse($app2->is_waitlisted_backup);

        // Staff schedules Candidate 1
        $app1->update(['status' => 'approved', 'scheduled_at' => now()->addDays(2)]);
        $pet->refresh()->load('adoptionApplications');

        // Now Candidate 2 is automatically waitlisted backup
        $this->assertTrue($app2->fresh()->is_waitlisted_backup);
        $this->assertEquals('Waitlisted', $app2->fresh()->display_status);

        // Verify index view renders Primary for App 1 on scheduled tab and Waitlisted / Backup for App 2 on pending tab
        $responseScheduled = $this->actingAs($staff)->get(route('adoption-applications.index', ['status' => 'scheduled']));
        $responseScheduled->assertStatus(200);
        $responseScheduled->assertSee('Primary');

        $responsePending = $this->actingAs($staff)->get(route('adoption-applications.index', ['status' => 'pending']));
        $responsePending->assertStatus(200);
        $responsePending->assertSee('Waitlisted');
        $responsePending->assertSee('Backup #2');
    }

    public function test_realtime_check_endpoint_detects_new_applications_and_returns_counts(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $pet = Pet::create(['name' => 'Milo', 'type' => 'cat', 'status' => 'available']);

        // Initially create an existing application
        $existingApp = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Initial Applicant',
            'applicant_email' => 'initial@example.com',
            'status' => 'pending',
        ]);

        // When client queries with latest_id = existingApp->id, has_new should be false
        $response = $this->actingAs($staff)->getJson(route('adoption-applications.realtime-check', [
            'latest_id' => $existingApp->id,
        ]));

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'latest_id' => $existingApp->id,
            'has_new' => false,
            'new_count' => 0,
            'counts' => [
                'all' => 1,
                'pending' => 1,
            ],
        ]);

        // Now simulate a new adoption application arriving from mobile or web
        $newApp = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Jane Doe',
            'applicant_email' => 'jane@example.com',
            'status' => 'pending',
        ]);

        // Client heartbeat checks with the previous latest_id
        $responseNew = $this->actingAs($staff)->getJson(route('adoption-applications.realtime-check', [
            'latest_id' => $existingApp->id,
        ]));

        $responseNew->assertStatus(200);
        $responseNew->assertJson([
            'success' => true,
            'latest_id' => $newApp->id,
            'has_new' => true,
            'new_count' => 1,
            'has_unseen_pending' => true,
            'counts' => [
                'all' => 2,
                'pending' => 2,
            ],
        ]);
        $this->assertEquals('Jane Doe', $responseNew->json('new_applications.0.applicant_name'));
        $this->assertEquals('Milo', $responseNew->json('new_applications.0.pet_name'));
    }

    public function test_mark_viewed_endpoint_persists_latest_pending_id(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $pet = Pet::create(['name' => 'Bella', 'type' => 'dog', 'status' => 'available']);

        $app = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Applicant One',
            'applicant_email' => 'one@example.com',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($staff)->postJson(route('adoption-applications.mark-viewed'));

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'last_viewed_pending_id' => $app->id,
        ]);
        $this->assertEquals($app->id, session('last_viewed_pending_id'));
    }

    public function test_adoption_request_ranking_prioritizes_match_score_with_first_come_first_served_tie_breaker(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $pet = Pet::create(['name' => 'Charlie', 'type' => 'dog', 'status' => 'available']);

        // App A: 75% match, submitted 3 days ago
        $appA = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Applicant A (75% match, 3d ago)',
            'applicant_email' => 'a@example.com',
            'applicant_phone' => '09111111111',
            'status' => 'pending',
            'compatibility_score' => 75.0,
        ]);
        $appA->created_at = now()->subDays(3);
        $appA->save();

        // App B: 95.4% match, submitted 1 day ago (most recent, but highest match with decimal)
        $appB = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Applicant B (95.4% match, 1d ago)',
            'applicant_email' => 'b@example.com',
            'applicant_phone' => '09222222222',
            'status' => 'pending',
            'compatibility_score' => 95.4,
        ]);
        $appB->created_at = now()->subDays(1);
        $appB->save();

        // App C: 85% match, submitted 2 days ago (same score as D, but later)
        $appC = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Applicant C (85% match, 2d ago)',
            'applicant_email' => 'c@example.com',
            'applicant_phone' => '09333333333',
            'status' => 'pending',
            'compatibility_score' => 85.0,
        ]);
        $appC->created_at = now()->subDays(2);
        $appC->save();

        // App D: 85% match, submitted 4 days ago (same score as C, but earlier -> first-come, first-served)
        $appD = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Applicant D (85% match, 4d ago)',
            'applicant_email' => 'd@example.com',
            'applicant_phone' => '09444444444',
            'status' => 'pending',
            'compatibility_score' => 85.0,
        ]);
        $appD->created_at = now()->subDays(4);
        $appD->save();

        // Check queue positions via model attribute
        $this->assertEquals(1, $appB->fresh()->queue_position);
        $this->assertEquals(2, $appD->fresh()->queue_position);
        $this->assertEquals(3, $appC->fresh()->queue_position);
        $this->assertEquals(4, $appA->fresh()->queue_position);

        // Check controller show page competing applications order
        $responseShow = $this->actingAs($staff)->get(route('adoption-applications.show', $appB));
        $responseShow->assertStatus(200);

        /** @var \Illuminate\Database\Eloquent\Collection $competing */
        $competing = $responseShow->viewData('competingApplications');
        $this->assertCount(3, $competing);
        $this->assertEquals($appD->id, $competing->values()[0]->id);
        $this->assertEquals($appC->id, $competing->values()[1]->id);
        $this->assertEquals($appA->id, $competing->values()[2]->id);

        // Check formatted compatibility score accessor
        $this->assertEquals('95.4', $appB->fresh()->formatted_compatibility_score);
        $this->assertEquals('85', $appC->fresh()->formatted_compatibility_score);

        // Check index page groups and displays App B as #1 Lead with decimal
        $responseIndex = $this->actingAs($staff)->get(route('adoption-applications.index'));
        $responseIndex->assertStatus(200);
        $responseIndex->assertSee('Applicant B (95.4% match, 1d ago)');
        $responseIndex->assertSee('95.4% Match');
    }

    public function test_batch_companion_pets_all_appear_on_application_review_page(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $pet1 = Pet::create(['name' => 'Claude', 'type' => 'cat', 'status' => 'adopted']);
        $pet2 = Pet::create(['name' => 'King', 'type' => 'dog', 'status' => 'adopted']);
        $pet3 = Pet::create(['name' => 'Plong', 'type' => 'cat', 'status' => 'pending']);

        $email = 'companion.adopter@example.com';

        $app1 = AdoptionApplication::create([
            'pet_id'                 => $pet1->id,
            'applicant_name'         => 'Test Companion Adopter',
            'applicant_email'        => $email,
            'status'                 => 'approved',
            'documents_verified_at'  => now(),
            'staff_signature_path'   => 'signatures/test_staff_1.png',
        ]);

        $app2 = AdoptionApplication::create([
            'pet_id'                 => $pet2->id,
            'applicant_name'         => 'Test Companion Adopter',
            'applicant_email'        => $email,
            'status'                 => 'approved',
            'documents_verified_at'  => now(),
            'staff_signature_path'   => 'signatures/test_staff_2.png',
        ]);

        $app3 = AdoptionApplication::create([
            'pet_id'                 => $pet3->id,
            'applicant_name'         => 'Test Companion Adopter',
            'applicant_email'        => $email,
            'status'                 => 'approved',
        ]);

        // When viewing Claude's page: Claude, King, and Plong should all appear
        $response1 = $this->actingAs($staff)->get(route('adoption-applications.show', $app1));
        $response1->assertStatus(200);
        $response1->assertSee('3 Pets');
        $response1->assertSee('Claude');
        $response1->assertSee('King');
        $response1->assertSee('Plong');

        // When viewing Plong's page: all 3 should also appear
        $response3 = $this->actingAs($staff)->get(route('adoption-applications.show', $app3));
        $response3->assertStatus(200);
        $response3->assertSee('3 Pets');
        $response3->assertSee('Claude');
        $response3->assertSee('King');
        $response3->assertSee('Plong');
    }

    public function test_finalized_handover_sets_requires_naming_flag_and_allows_naming_via_api(): void
    {
        \Illuminate\Support\Facades\Http::fake([
            'https://oauth2.googleapis.com/*' => \Illuminate\Support\Facades\Http::response(['access_token' => 'mock_token', 'expires_in' => 3600]),
            'https://fcm.googleapis.com/*'    => \Illuminate\Support\Facades\Http::response(['name' => 'projects/mock/messages/123']),
        ]);

        $adopter = User::factory()->create([
            'role'              => 'adopter',
            'email_verified_at' => now(),
            'fcm_token'         => 'fake_fcm_token_adopter',
        ]);

        $pet = Pet::create([
            'name'   => null,
            'type'   => 'dog',
            'breed'  => 'Aspin',
            'status' => 'pending',
        ]);

        $staff = User::factory()->create([
            'role'              => 'staff',
            'email_verified_at' => now(),
        ]);
        \App\Models\StaffProfile::create([
            'user_id'                => $staff->id,
            'staff_code'             => 'STF-0101',
            'full_name'              => $staff->name,
            'status'                 => 'active',
            'digital_signature_path' => 'signatures/staff_sig.png',
        ]);
        \Illuminate\Support\Facades\Storage::disk('public')->put('signatures/staff_sig.png', 'fake_sig');

        $app = AdoptionApplication::create([
            'pet_id'                 => $pet->id,
            'applicant_name'         => $adopter->name,
            'applicant_email'        => $adopter->email,
            'status'                 => 'approved',
            'signature_path'         => 'signatures/adopter_sig.png',
            'signed_at'              => now(),
        ]);

        // Handover is finalized by staff
        $response = $this->actingAs($staff)->post(route('adoption-applications.finalize-handover', $app), [
            'id_document_verified'   => '1',
            'barangay_cert_verified' => '1',
            'use_saved_signature'    => '1',
        ]);
        $response->assertRedirect();
        $this->assertTrue($app->fresh()->is_finalized);

        // Verify push notification sent to FCM with name_pet action and my_adopted_pets screen
        \Illuminate\Support\Facades\Http::assertSent(function ($request) {
            if (!str_contains($request->url(), 'fcm.googleapis.com')) {
                return false;
            }
            $data = $request['message']['data'] ?? [];
            return ($data['action'] ?? '') === 'name_pet'
                && ($data['screen'] ?? '') === 'my_adopted_pets'
                && ($data['requires_naming'] ?? '') === '1';
        });

        // Mobile API query for my applications returns requires_naming as true because pet has no name yet
        $myAppsResponse = $this->actingAs($adopter, 'sanctum')->getJson('/api/my-applications');
        $myAppsResponse->assertStatus(200);
        $appData = collect($myAppsResponse->json('data'))->firstWhere('id', $app->id);
        $this->assertNotNull($appData);
        $this->assertTrue($appData['requires_naming']);
        $this->assertTrue($appData['requiresNaming']);

        // Adopter names pet via API (tapped from notification)
        $namingResponse = $this->actingAs($adopter, 'sanctum')->postJson("/api/pets/{$pet->id}/update-name", [
            'name' => 'Cooper',
        ]);
        $namingResponse->assertStatus(200);
        $this->assertEquals('Cooper', $pet->fresh()->name);

        // Now requires_naming becomes false
        $myAppsResponseAfter = $this->actingAs($adopter, 'sanctum')->getJson('/api/my-applications');
        $appDataAfter = collect($myAppsResponseAfter->json('data'))->firstWhere('id', $app->id);
        $this->assertFalse($appDataAfter['requires_naming']);
        $this->assertFalse($appDataAfter['requiresNaming']);
    }

    public function test_finalize_handover_supports_kapon_scheduling_choices(): void
    {
        \Illuminate\Support\Facades\Http::fake([
            'oauth2.googleapis.com/*' => \Illuminate\Support\Facades\Http::response(['access_token' => 'mock_token'], 200),
            'fcm.googleapis.com/*'    => \Illuminate\Support\Facades\Http::response(['name' => 'projects/mock/messages/123'], 200),
        ]);

        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);
        \App\Models\StaffProfile::create([
            'user_id'                => $staff->id,
            'staff_code'             => 'STF-TEST',
            'full_name'              => $staff->name,
            'status'                 => 'active',
            'digital_signature_path' => 'signatures/staff_mock.png',
        ]);
        \Illuminate\Support\Facades\Storage::disk('public')->put('signatures/staff_mock.png', 'mock_bytes');

        $adopter = User::factory()->create(['role' => 'user', 'email_verified_at' => now()]);
        $unneuteredPet = Pet::create(['name' => 'Rocky', 'type' => 'dog', 'status' => 'available', 'is_neutered' => false]);

        $app = AdoptionApplication::create([
            'pet_id'                 => $unneuteredPet->id,
            'applicant_name'         => $adopter->name,
            'applicant_email'        => $adopter->email,
            'status'                 => 'approved',
            'scheduled_at'           => now()->addDays(2),
            'id_document_verified'   => true,
            'barangay_cert_verified' => true,
        ]);

        // Handover with immediate Kapon schedule
        $response = $this->actingAs($staff)->post(route('adoption-applications.finalize-handover', $app), [
            'id_document_verified'   => '1',
            'barangay_cert_verified' => '1',
            'use_saved_signature'    => '1',
            'kapon_decision'         => 'schedule_now',
            'kapon_scheduled_date'   => now()->addDays(7)->format('Y-m-d H:i:s'),
            'kapon_venue'            => 'CAWS Shelter Main Clinic',
        ]);
        $response->assertRedirect();

        $app->refresh();
        $this->assertEquals('scheduled', $app->kapon_status);
        $this->assertEquals('CAWS Shelter Main Clinic', $app->kapon_venue);
        $this->assertNotNull($app->kapon_scheduled_date);
    }

    public function test_vaccine_reminders_filters_window_and_includes_overdue(): void
    {
        $adopter = User::factory()->create(['role' => 'user', 'email_verified_at' => now()]);

        $petAdopted = Pet::create(['name' => 'Snowy', 'type' => 'dog', 'status' => 'adopted']);
        $petRejected = Pet::create(['name' => 'Brownie', 'type' => 'dog', 'status' => 'available']);

        // Adopter finalized adoption
        AdoptionApplication::create([
            'pet_id' => $petAdopted->id,
            'applicant_name' => $adopter->name,
            'applicant_email' => $adopter->email,
            'status' => 'approved',
            'is_finalized' => true,
        ]);

        // Rejected application for another pet
        AdoptionApplication::create([
            'pet_id' => $petRejected->id,
            'applicant_name' => $adopter->name,
            'applicant_email' => $adopter->email,
            'status' => 'rejected',
            'is_finalized' => false,
        ]);

        // 1. Due soon (e.g. 10 days from now) -> should be returned
        \App\Models\MedicalLog::create([
            'pet_id' => $petAdopted->id,
            'category' => 'vaccination',
            'date' => now()->subMonths(11)->toDateString(),
            'next_due_date' => now()->addDays(10)->toDateString(),
            'is_external' => false,
        ]);

        // 2. Overdue (e.g. 5 days ago) -> should be returned as overdue
        \App\Models\MedicalLog::create([
            'pet_id' => $petAdopted->id,
            'category' => 'deworming',
            'date' => now()->subMonths(3)->subDays(5)->toDateString(),
            'next_due_date' => now()->subDays(5)->toDateString(),
            'is_external' => false,
        ]);

        // 3. Due far in future (e.g. 160 days from now) -> MUST NOT be returned in alerts
        \App\Models\MedicalLog::create([
            'pet_id' => $petAdopted->id,
            'category' => 'vaccination',
            'date' => now()->subDays(10)->toDateString(),
            'next_due_date' => now()->addDays(160)->toDateString(),
            'is_external' => false,
        ]);

        // 4. Log for pet of rejected application -> MUST NOT be returned
        \App\Models\MedicalLog::create([
            'pet_id' => $petRejected->id,
            'category' => 'vaccination',
            'date' => now()->subMonths(11)->toDateString(),
            'next_due_date' => now()->addDays(5)->toDateString(),
            'is_external' => false,
        ]);

        $response = $this->actingAs($adopter, 'sanctum')->getJson('/api/vaccine-reminders');
        $response->assertStatus(200);
        $data = $response->json('data');

        $this->assertCount(2, $data);

        // First item should be the overdue deworming
        $overdueItem = collect($data)->firstWhere('category', 'Deworming');
        $this->assertNotNull($overdueItem);
        $this->assertTrue($overdueItem['is_overdue']);
        $this->assertEquals(-5, $overdueItem['days_until_due']);

        // Second item should be due soon rabies
        $dueSoonItem = collect($data)->firstWhere('category', 'Vaccination');
        $this->assertNotNull($dueSoonItem);
        $this->assertFalse($dueSoonItem['is_overdue']);
        $this->assertEquals(10, $dueSoonItem['days_until_due']);
    }

    public function test_kapon_queue_displays_enhanced_metrics_wait_time_and_scheduling_columns(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);
        \App\Models\StaffProfile::create([
            'user_id' => $staff->id,
            'staff_code' => 'STF-001',
            'full_name' => $staff->name,
            'position_title' => 'Shelter Officer',
            'status' => 'active',
        ]);

        $petAwaiting = Pet::create([
            'name' => 'Brownie',
            'type' => 'dog',
            'status' => 'adopted',
            'is_neutered' => false,
        ]);

        $appAwaiting = AdoptionApplication::create([
            'pet_id' => $petAwaiting->id,
            'applicant_name' => 'Maria Santos',
            'applicant_email' => 'maria@example.com',
            'applicant_phone' => '09123456781',
            'status' => 'approved',
            'documents_verified_at' => now()->subDays(16),
            'id_document_verified' => true,
            'barangay_cert_verified' => true,
            'kapon_status' => 'awaiting_schedule',
        ]);

        $petScheduled = Pet::create([
            'name' => 'Blackie',
            'type' => 'cat',
            'status' => 'adopted',
            'is_neutered' => false,
        ]);

        $appScheduled = AdoptionApplication::create([
            'pet_id' => $petScheduled->id,
            'applicant_name' => 'Juan Dela Cruz',
            'applicant_email' => 'juan@example.com',
            'applicant_phone' => '09123456782',
            'status' => 'approved',
            'documents_verified_at' => now()->subDays(3),
            'id_document_verified' => true,
            'barangay_cert_verified' => true,
            'kapon_status' => 'scheduled',
            'kapon_scheduled_date' => now()->addDays(4)->setTime(9, 30),
            'kapon_venue' => 'CAWS Shelter Clinic',
            'kapon_instructions' => 'Fast 8 hours',
        ]);

        $requestsIndex = $this->actingAs($staff)->get(route('adoption-applications.index'));
        $requestsIndex->assertStatus(200);
        $requestsIndex->assertDontSeeText('Kapon Queue');

        $redirectResponse = $this->actingAs($staff)->get(route('adoption-applications.index', ['status' => 'kapon']));
        $redirectResponse->assertRedirect(route('health-welfare-updates.index', ['tab' => 'kapon_queue']));

        $response = $this->actingAs($staff)->get(route('health-welfare-updates.index', ['tab' => 'kapon_queue']));
        $response->assertStatus(200);

        // Header & Titles
        $response->assertSee('Post-Adoption Kapon (Spay / Neuter) Queue');
        $response->assertSee('All in Kapon Queue');
        $response->assertSee('Awaiting Schedule');
        $response->assertSee('Confirmed Appointments');

        // Column Headers
        $response->assertSee('Adopted Pet');
        $response->assertSee('Adopter Details');
        $response->assertSee('Handover Date');
        $response->assertSee('Kapon Status &amp; Wait Time', false);
        $response->assertSee('Event Schedule');

        // Content
        $response->assertSee('Brownie');
        $response->assertSee('Maria Santos');
        $response->assertSee('Waiting 16 days');
        $response->assertSee('Priority');
        $response->assertSee('Schedule Kapon');

        $response->assertSee('Blackie');
        $response->assertSee('Juan Dela Cruz');
        $response->assertSee('Scheduled');
        $response->assertSee('Reschedule');
        $response->assertSee('Mark Done');
    }

    public function test_kapon_queue_subfilter_awaiting_and_scheduled(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);
        \App\Models\StaffProfile::create([
            'user_id' => $staff->id,
            'staff_code' => 'STF-002',
            'full_name' => $staff->name,
            'position_title' => 'Shelter Officer',
            'status' => 'active',
        ]);

        $petAwaiting = Pet::create([
            'name' => 'Simba',
            'type' => 'cat',
            'status' => 'adopted',
            'is_neutered' => false,
        ]);

        AdoptionApplication::create([
            'pet_id' => $petAwaiting->id,
            'applicant_name' => 'Elena Cruz',
            'applicant_email' => 'elena@example.com',
            'applicant_phone' => '09123456783',
            'status' => 'approved',
            'documents_verified_at' => now()->subDays(5),
            'id_document_verified' => true,
            'barangay_cert_verified' => true,
            'kapon_status' => 'awaiting_schedule',
        ]);

        $petScheduled = Pet::create([
            'name' => 'Nala',
            'type' => 'cat',
            'status' => 'adopted',
            'is_neutered' => false,
        ]);

        AdoptionApplication::create([
            'pet_id' => $petScheduled->id,
            'applicant_name' => 'Carlos Reyes',
            'applicant_email' => 'carlos@example.com',
            'applicant_phone' => '09123456784',
            'status' => 'approved',
            'documents_verified_at' => now()->subDays(2),
            'id_document_verified' => true,
            'barangay_cert_verified' => true,
            'kapon_status' => 'scheduled',
            'kapon_scheduled_date' => now()->addDays(2),
            'kapon_venue' => 'CAWS Shelter Clinic',
        ]);

        // Filter: awaiting
        $responseAwaiting = $this->actingAs($staff)->get(route('health-welfare-updates.index', ['tab' => 'kapon_queue', 'kapon_filter' => 'awaiting']));
        $responseAwaiting->assertStatus(200);
        $responseAwaiting->assertSee('Simba');
        $responseAwaiting->assertDontSee('Nala');

        // Filter: scheduled
        $responseScheduled = $this->actingAs($staff)->get(route('health-welfare-updates.index', ['tab' => 'kapon_queue', 'kapon_filter' => 'scheduled']));
        $responseScheduled->assertStatus(200);
        $responseScheduled->assertSee('Nala');
        $responseScheduled->assertDontSee('Simba');
    }

    public function test_adopter_cannot_apply_for_multiple_pets_simultaneously(): void
    {
        $adopter = User::factory()->create(['role' => 'adopter']);
        $pet1 = Pet::create(['name' => 'Pet One', 'type' => 'dog', 'status' => 'available']);
        $pet2 = Pet::create(['name' => 'Pet Two', 'type' => 'cat', 'status' => 'available']);

        $response = $this->actingAs($adopter, 'sanctum')->postJson('/api/adoption-applications', [
            'pet_ids'   => [$pet1->id, $pet2->id],
            'full_name' => 'Jane Doe',
            'phone'     => '09123456789',
            'address'   => 'Cagayan de Oro City',
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'You may apply for only 1 companion at a time so other adopters also have a fair opportunity.',
            ]);
    }

    public function test_adopter_cannot_submit_second_concurrent_pending_application_until_first_is_finalized(): void
    {
        $adopter = User::factory()->create(['role' => 'adopter']);
        $pet1 = Pet::create(['name' => 'Pet First', 'type' => 'dog', 'status' => 'available']);
        $pet2 = Pet::create(['name' => 'Pet Second', 'type' => 'cat', 'status' => 'available']);

        $first = $this->actingAs($adopter, 'sanctum')->postJson('/api/adoption-applications', [
            'pet_id'    => $pet1->id,
            'full_name' => 'Jane Doe',
            'phone'     => '09123456789',
            'address'   => 'Cagayan de Oro City',
        ]);
        $first->assertStatus(201);

        $secondBlocked = $this->actingAs($adopter, 'sanctum')->postJson('/api/adoption-applications', [
            'pet_id'    => $pet2->id,
            'full_name' => 'Jane Doe',
            'phone'     => '09123456789',
            'address'   => 'Cagayan de Oro City',
        ]);
        $secondBlocked->assertStatus(422)
            ->assertJson(['success' => false]);

        AdoptionApplication::where('pet_id', $pet1->id)->update([
            'status'                => 'approved',
            'documents_verified_at' => now(),
        ]);

        $secondAllowed = $this->actingAs($adopter, 'sanctum')->postJson('/api/adoption-applications', [
            'pet_id'    => $pet2->id,
            'full_name' => 'Jane Doe',
            'phone'     => '09123456789',
            'address'   => 'Cagayan de Oro City',
        ]);
        $secondAllowed->assertStatus(201);
    }

    public function test_vaccine_reminders_endpoint_returns_ok_without_unknown_column_error(): void
    {
        $adopter = User::factory()->create(['role' => 'adopter']);
        $pet = Pet::create(['name' => 'Buddy', 'type' => 'dog', 'status' => 'adopted']);
        AdoptionApplication::create([
            'pet_id'                => $pet->id,
            'applicant_name'        => 'Jane Doe',
            'applicant_email'       => $adopter->email,
            'applicant_phone'       => '09123456789',
            'status'                => 'approved',
            'staff_signature_path'  => 'signatures/staff.png',
            'documents_verified_at' => now(),
        ]);

        $response = $this->actingAs($adopter, 'sanctum')->getJson('/api/vaccine-reminders');
        $response->assertStatus(200)->assertJson(['success' => true]);
    }

    public function test_proposed_pet_name_does_not_overwrite_pet_until_handover_or_leak_to_competing_applicants(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $pet = Pet::create([
            'name'   => null,
            'type'   => 'dog',
            'breed'  => 'Aspin',
            'status' => 'available',
        ]);

        $joannaApp = AdoptionApplication::create([
            'pet_id'          => $pet->id,
            'applicant_name'  => 'Joanna',
            'applicant_email' => 'joanna@example.com',
            'applicant_phone' => '09170001111',
            'status'          => 'pending',
            'message'         => "Proposed Pet Name: Lunatic\nAddress: CDO",
        ]);

        $ricaApp = AdoptionApplication::create([
            'pet_id'          => $pet->id,
            'applicant_name'  => 'Rica',
            'applicant_email' => 'rica@example.com',
            'applicant_phone' => '09170002222',
            'status'          => 'under_review',
            'message'         => "Proposed Pet Name: Roach\nAddress: CDO",
        ]);

        // Pre-approving/scheduling Joanna must NOT overwrite pets.name yet
        $this->actingAs($staff)->patch(route('adoption-applications.update', $joannaApp), [
            'status'         => 'approved',
            'scheduled_at'   => now()->addDays(2)->format('Y-m-d H:i'),
            'event_location' => 'CAWS Shelter',
            'event_notes'    => 'Bring original ID.',
        ])->assertRedirect();

        $this->assertNull($pet->fresh()->name);
        $this->assertSame('Lunatic', $joannaApp->fresh()->resolved_pet_name);
        $this->assertSame('Roach', $ricaApp->fresh()->resolved_pet_name);

        // Under Review list for Rica must show Roach, never Lunatic
        $underReviewPage = $this->actingAs($staff)->get(route('adoption-applications.index', ['status' => 'under_review']));
        $underReviewPage->assertStatus(200);
        $underReviewPage->assertSeeText('Rica');
        $underReviewPage->assertSeeText('Roach');
        $underReviewPage->assertDontSeeText('Lunatic');
    }

    public function test_staff_can_approve_and_finalize_new_application_for_returned_reclaimed_pet_while_preserving_return_history(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        $staff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);

        $pet = Pet::create([
            'name' => null,
            'type' => 'cat',
            'breed' => 'Puspin (Mixed Breed)',
            'status' => 'available',
            'intake_condition' => 'Reclaimed after home visit: Pet returned to shelter.',
        ]);

        // Prior returned adoption still has documents_verified_at and staff_signature_path for audit history
        $returnedApp = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Maple yumii',
            'applicant_email' => 'maple@example.com',
            'applicant_phone' => '09171112222',
            'status' => 'returned',
            'documents_verified_at' => now()->subDays(2),
            'staff_signature_path' => 'signatures/maple_staff.png',
            'returned_at' => now()->subDay(),
            'return_reason' => 'Reclaimed after home visit',
        ]);

        $newApp = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Lance Rieg Magbanua',
            'applicant_email' => 'lance@example.com',
            'applicant_phone' => '09173334444',
            'status' => 'pending',
            'signature_path' => 'signatures/lance_sig.png',
        ]);
        \Illuminate\Support\Facades\Storage::disk('public')->put('signatures/lance_sig.png', 'fake-sig');

        $this->assertFalse($returnedApp->fresh()->is_finalized);

        // 1. Reviewing the new application must NOT show the finalized-lock warning or disable scheduling
        $showResp = $this->actingAs($staff)->get(route('adoption-applications.show', $newApp));
        $showResp->assertStatus(200);
        $showResp->assertDontSee('New approvals for this pet are closed.');
        $showResp->assertDontSee('Schedule Final Screening (Disabled - Pet Already Adopted)');

        // 2. Approving/scheduling the new applicant must succeed cleanly
        $approveResp = $this->actingAs($staff)->patch(route('adoption-applications.update', $newApp), [
            'status' => 'approved',
            'scheduled_at' => now()->addDays(2)->format('Y-m-d H:i'),
            'event_location' => 'Limketkai Mall (CAWS Booth)',
            'event_notes' => 'Bring original physical ID.',
        ]);
        $approveResp->assertSessionHasNoErrors();
        $approveResp->assertRedirect();
        $this->assertSame('approved', $newApp->fresh()->status);
        $this->assertSame('pending', $pet->fresh()->status);

        $fakeBase64 = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

        // 3. Finalizing the new handover must NOT overwrite the prior adopter's returned record to rejected
        $finalizeResp = $this->actingAs($staff)->post(route('adoption-applications.finalize-handover', $newApp), [
            'id_document_verified' => '1',
            'barangay_cert_verified' => '1',
            'use_saved_signature' => '0',
            'signature_data' => $fakeBase64,
            'kapon_decision' => 'defer_later',
        ]);
        $finalizeResp->assertSessionHasNoErrors();

        $this->assertSame('adopted', $pet->fresh()->status);
        $this->assertTrue($newApp->fresh()->is_finalized);
        $this->assertSame('returned', $returnedApp->fresh()->status);
    }
}

