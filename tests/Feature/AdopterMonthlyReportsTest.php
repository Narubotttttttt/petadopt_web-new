<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Pet;
use App\Models\PetHealthUpdate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdopterMonthlyReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_adopters_or_reports(): void
    {
        $this->get('/adopters')->assertRedirect('/login');
        $this->get('/adopters/reports')->assertRedirect('/login');
    }

    public function test_staff_can_view_adopter_profiles_without_vaccine_overdue(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get('/adopters');

        $response->assertStatus(200);
        $response->assertSeeText('Adopter Profiles');
        $response->assertDontSeeText('Vaccines Overdue');
    }

    public function test_staff_can_view_monthly_pet_updates_report_page(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get('/adopters/reports');

        $response->assertStatus(200);
        $response->assertSeeText('Monthly Pet Updates Report');
        $response->assertSeeText('Total Updates');
        $response->assertSeeText('Healthy & Active');
        $response->assertSeeText('Needs Attention');
    }

    public function test_monthly_pet_updates_supports_filters(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get('/adopters/reports?status=healthy&species=dog');

        $response->assertStatus(200);
    }

    public function test_monthly_pet_updates_displays_adopter_name_first_and_pet_info(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $adopterUser = User::factory()->create([
            'role' => 'adopter',
            'name' => 'Maria Santos',
            'email' => 'maria.santos@example.com',
            'email_verified_at' => now(),
        ]);

        \App\Models\AdoptersProfile::create([
            'user_id' => $adopterUser->id,
            'adopter_code' => 'ADP-9901',
            'full_name' => 'Maria Santos',
            'email' => 'maria.santos@example.com',
            'phone' => '09123456789',
            'status' => 'active',
        ]);

        $pet = \App\Models\Pet::create([
            'name' => 'Barnaby',
            'type' => 'dog',
            'breed' => 'Golden Retriever',
            'status' => 'adopted',
            'age' => 2,
            'gender' => 'male',
            'size' => 'large',
            'added_by_user_id' => $admin->id,
        ]);

        \App\Models\PetHealthUpdate::create([
            'pet_id' => $pet->id,
            'user_id' => $adopterUser->id,
            'photo_path' => 'pet-updates/test.jpg',
            'health_status' => 'healthy',
            'weight' => 24.5,
            'notes' => 'Barnaby is doing wonderful and active!',
            'check_in_date' => now()->toDateString(),
            'status' => 'submitted',
        ]);

        $response = $this->actingAs($admin)->get('/adopters/reports');

        $response->assertStatus(200);
        $response->assertSeeText('Maria Santos');
        $response->assertSeeText('ADP-9901');
        $response->assertSeeText('Adopted Pet:');
        $response->assertSeeText('Barnaby');
        $response->assertSeeText('Barnaby is doing wonderful and active!');
    }

    public function test_monthly_pet_updates_consolidates_multiple_pets_for_same_adopter(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $adopterUser = User::factory()->create([
            'role' => 'adopter',
            'name' => 'Mayang Santos',
            'email' => 'mayang@example.com',
            'email_verified_at' => now(),
        ]);

        \App\Models\AdoptersProfile::create([
            'user_id' => $adopterUser->id,
            'adopter_code' => 'ADP-0006',
            'full_name' => 'Mayang Santos',
            'email' => 'mayang@example.com',
            'phone' => '09334545411',
            'status' => 'active',
        ]);

        $pet1 = \App\Models\Pet::create([
            'name' => 'King',
            'type' => 'dog',
            'breed' => 'Aspin',
            'status' => 'adopted',
            'age' => 3,
            'gender' => 'male',
            'size' => 'medium',
            'added_by_user_id' => $admin->id,
        ]);

        $pet2 = \App\Models\Pet::create([
            'name' => 'Claude',
            'type' => 'cat',
            'breed' => 'Puspin',
            'status' => 'adopted',
            'age' => 1,
            'gender' => 'male',
            'size' => 'small',
            'added_by_user_id' => $admin->id,
        ]);

        \App\Models\PetHealthUpdate::create([
            'pet_id' => $pet1->id,
            'user_id' => $adopterUser->id,
            'photo_path' => 'pet-updates/king.jpg',
            'health_status' => 'healthy',
            'weight' => 15.0,
            'notes' => 'King is healthy and active.',
            'check_in_date' => now()->toDateString(),
            'status' => 'submitted',
        ]);

        \App\Models\PetHealthUpdate::create([
            'pet_id' => $pet2->id,
            'user_id' => $adopterUser->id,
            'photo_path' => 'pet-updates/claude.jpg',
            'health_status' => 'healthy',
            'weight' => 4.2,
            'notes' => 'Claude is doing well.',
            'check_in_date' => now()->toDateString(),
            'status' => 'submitted',
        ]);

        $response = $this->actingAs($admin)->get('/adopters/reports?tab=monthly_updates');

        $response->assertStatus(200);
        $response->assertSeeText('Mayang Santos');
        $response->assertSeeText('ADP-0006');
        $response->assertSeeText('2 Pets');
        $response->assertSeeText('Pet:');
        $response->assertSeeText('King');
        $response->assertSeeText('Claude');
    }

    public function test_vaccination_proofs_consolidates_multiple_pets_for_same_adopter(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $adopterUser = User::factory()->create([
            'role' => 'adopter',
            'name' => 'Mayang Santos',
            'email' => 'mayang.vet@example.com',
            'email_verified_at' => now(),
        ]);

        \App\Models\AdoptersProfile::create([
            'user_id' => $adopterUser->id,
            'adopter_code' => 'ADP-0007',
            'full_name' => 'Mayang Santos',
            'email' => 'mayang.vet@example.com',
            'phone' => '09334545412',
            'status' => 'active',
        ]);

        $pet1 = \App\Models\Pet::create([
            'name' => 'King',
            'type' => 'dog',
            'breed' => 'Aspin',
            'status' => 'adopted',
            'age' => 3,
            'gender' => 'male',
            'size' => 'medium',
            'added_by_user_id' => $admin->id,
        ]);

        $pet2 = \App\Models\Pet::create([
            'name' => 'Claude',
            'type' => 'cat',
            'breed' => 'Puspin',
            'status' => 'adopted',
            'age' => 1,
            'gender' => 'male',
            'size' => 'small',
            'added_by_user_id' => $admin->id,
        ]);

        \App\Models\MedicalLog::create([
            'pet_id' => $pet1->id,
            'created_by' => $adopterUser->id,
            'category' => 'vaccination',
            'vaccine_name' => 'Rabies Vaccine',
            'clinic_name' => 'PetVet Clinic',
            'administered_by' => 'Dr. Santos',
            'date' => now()->toDateString(),
            'is_external' => true,
            'verification_status' => 'pending',
            'proof_photo_path' => 'vet-proofs/king_rabies.jpg',
        ]);

        \App\Models\MedicalLog::create([
            'pet_id' => $pet2->id,
            'created_by' => $adopterUser->id,
            'category' => 'vaccination',
            'vaccine_name' => 'FVRCP Vaccine',
            'clinic_name' => 'PetVet Clinic',
            'administered_by' => 'Dr. Santos',
            'date' => now()->toDateString(),
            'is_external' => true,
            'verification_status' => 'pending',
            'proof_photo_path' => 'vet-proofs/claude_fvrcp.jpg',
        ]);

        $response = $this->actingAs($admin)->get('/adopters/reports?tab=vet_proofs');

        $response->assertStatus(200);
        $response->assertSeeText('Mayang Santos');
        $response->assertSeeText('ADP-0007');
        $response->assertSeeText('2 Pets');
        $response->assertSeeText('Pet:');
        $response->assertSeeText('King');
        $response->assertSeeText('Claude');
    }

    public function test_monthly_pet_updates_excludes_deceased_pets(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $adopterUser = User::factory()->create([
            'role' => 'adopter',
            'name' => 'Carla Reyes',
            'email' => 'carla@example.com',
            'email_verified_at' => now(),
        ]);

        \App\Models\AdoptersProfile::create([
            'user_id' => $adopterUser->id,
            'adopter_code' => 'ADP-0008',
            'full_name' => 'Carla Reyes',
            'email' => 'carla@example.com',
            'phone' => '09170001122',
            'status' => 'active',
        ]);

        $pet = \App\Models\Pet::create([
            'name' => 'Rusty',
            'type' => 'dog',
            'breed' => 'Shih Tzu',
            'status' => 'deceased',
            'age' => 5,
            'gender' => 'male',
            'size' => 'small',
            'added_by_user_id' => $admin->id,
        ]);

        \App\Models\PetHealthUpdate::create([
            'pet_id' => $pet->id,
            'user_id' => $adopterUser->id,
            'photo_path' => 'pet-updates/rusty.jpg',
            'health_status' => 'deceased',
            'notes' => 'Rusty peacefully crossed the rainbow bridge after an extended illness.',
            'check_in_date' => now()->toDateString(),
            'status' => 'memorial_recorded',
            'review_decision' => 'pending',
        ]);

        $response = $this->actingAs($admin)->get('/adopters/reports?tab=monthly_updates');

        $response->assertStatus(200);
        $response->assertDontSeeText('Rusty peacefully crossed the rainbow bridge');
    }

    public function test_staff_can_view_pet_dedications_tab_and_memorials(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $adopterUser = User::factory()->create([
            'role' => 'adopter',
            'name' => 'Danilo Ramos',
            'email' => 'danilo@example.com',
            'email_verified_at' => now(),
        ]);

        \App\Models\AdoptersProfile::create([
            'user_id' => $adopterUser->id,
            'adopter_code' => 'ADP-0009',
            'full_name' => 'Danilo Ramos',
            'email' => 'danilo@example.com',
            'phone' => '09180003344',
            'status' => 'active',
        ]);

        $pet = \App\Models\Pet::create([
            'name' => 'Oreo',
            'type' => 'cat',
            'breed' => 'Tuxedo Cat',
            'status' => 'deceased',
            'age' => 4,
            'gender' => 'male',
            'size' => 'small',
            'added_by_user_id' => $admin->id,
        ]);

        \App\Models\PetHealthUpdate::create([
            'pet_id' => $pet->id,
            'user_id' => $adopterUser->id,
            'photo_path' => 'pet-updates/oreo.jpg',
            'health_status' => 'deceased',
            'notes' => 'Oreo was a cherished member of our family. Passed away naturally in his sleep.',
            'check_in_date' => now()->toDateString(),
            'status' => 'memorial_recorded',
            'review_decision' => 'pending',
        ]);

        $response = $this->actingAs($admin)->get('/adopters/reports?tab=pet_dedications');

        $response->assertStatus(200);
        $response->assertSeeText('Pet Dedications & Memorials');
        $response->assertSeeText('Oreo');
        $response->assertSeeText('Danilo Ramos');
        $response->assertSeeText('ADP-0009');
        $response->assertSeeText('Pending Review');
        $response->assertSeeText('Oreo was a cherished member of our family');
    }

    public function test_staff_can_review_deceased_report_without_remarks(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $adopterUser = User::factory()->create([
            'role' => 'adopter',
            'name' => 'Danilo Ramos',
            'email' => 'danilo2@example.com',
            'email_verified_at' => now(),
        ]);

        $pet = \App\Models\Pet::create([
            'name' => 'Milo',
            'type' => 'dog',
            'breed' => 'Aspin',
            'status' => 'deceased',
            'age' => 3,
            'gender' => 'male',
            'size' => 'medium',
            'added_by_user_id' => $admin->id,
        ]);

        $report = \App\Models\PetHealthUpdate::create([
            'pet_id' => $pet->id,
            'user_id' => $adopterUser->id,
            'photo_path' => 'pet-updates/milo.jpg',
            'health_status' => 'deceased',
            'notes' => 'Passed away peacefully.',
            'check_in_date' => now()->toDateString(),
            'status' => 'memorial_recorded',
            'review_decision' => 'pending',
        ]);

        $response = $this->actingAs($admin)->patch("/adopters/reports/{$report->id}/review", [
            'decision' => 'cleared_accidental',
            'staff_remarks' => '',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('pet_health_updates', [
            'id' => $report->id,
            'review_decision' => 'cleared_accidental',
            'staff_remarks' => null,
            'status' => 'memorial_cleared',
        ]);
    }

    public function test_staff_can_review_deceased_report_with_neglect_and_restrict_adopter(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $adopterUser = User::factory()->create([
            'role' => 'adopter',
            'name' => 'Maria Santos',
            'email' => 'maria@example.com',
            'email_verified_at' => now(),
        ]);

        $profile = \App\Models\AdoptersProfile::create([
            'user_id' => $adopterUser->id,
            'adopter_code' => 'ADP-0010',
            'full_name' => 'Maria Santos',
            'email' => 'maria@example.com',
            'phone' => '09191234567',
            'status' => 'active',
        ]);

        $pet = \App\Models\Pet::create([
            'name' => 'Buster',
            'type' => 'dog',
            'breed' => 'Shih Tzu',
            'status' => 'deceased',
            'age' => 2,
            'gender' => 'male',
            'size' => 'small',
            'added_by_user_id' => $admin->id,
        ]);

        $report = \App\Models\PetHealthUpdate::create([
            'pet_id' => $pet->id,
            'user_id' => $adopterUser->id,
            'photo_path' => 'pet-updates/buster.jpg',
            'health_status' => 'deceased',
            'notes' => 'Left unattended outside.',
            'check_in_date' => now()->toDateString(),
            'status' => 'memorial_recorded',
            'review_decision' => 'pending',
        ]);

        $response = $this->actingAs($admin)->patch("/adopters/reports/{$report->id}/review", [
            'decision' => 'neglect_confirmed',
            'staff_remarks' => 'Pet was left without shelter.',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('pet_health_updates', [
            'id' => $report->id,
            'review_decision' => 'neglect_confirmed',
            'staff_remarks' => 'Pet was left without shelter.',
            'status' => 'memorial_neglect',
        ]);

        $profile->refresh();
        $this->assertEquals('restricted', $profile->status);
        $this->assertStringContainsString('Administrative Investigation', $profile->admin_notes);
        $this->assertStringContainsString('Pet was left without shelter.', $profile->admin_notes);
    }

    public function test_staff_can_review_deceased_report_with_staff_remarks(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'King',
            'type' => 'dog',
            'breed' => 'Aspin',
            'status' => 'deceased',
            'age' => 2,
            'gender' => 'male',
            'size' => 'medium',
            'added_by_user_id' => $admin->id,
        ]);

        $adopterUser = User::factory()->create([
            'role' => 'adopter',
            'email_verified_at' => now(),
        ]);

        $report = PetHealthUpdate::create([
            'pet_id' => $pet->id,
            'user_id' => $adopterUser->id,
            'photo_path' => 'pet-updates/king.jpg',
            'health_status' => 'deceased',
            'notes' => '[PET LIFE EVENT: DECEASED REPORT]\nDate of Passing: 2026-11-20\nCause Category: Severe Illness\nReason & Circumstances: namatay sa parvo virus',
            'check_in_date' => now()->toDateString(),
            'status' => 'memorial_recorded',
            'review_decision' => 'pending',
        ]);

        $response = $this->actingAs($admin)->patch("/adopters/reports/{$report->id}/review", [
            'decision' => 'cleared_accidental',
            'staff_remarks' => 'Cross-verified with attending vet Dr. Valdez. Proper care was provided.',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $report->refresh();
        $this->assertEquals('cleared_accidental', $report->review_decision);
        $this->assertEquals('Cross-verified with attending vet Dr. Valdez. Proper care was provided.', $report->staff_remarks);
    }

    public function test_staff_can_place_deceased_report_on_hold_for_onsite_investigation(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $adopterUser = User::factory()->create([
            'role' => 'adopter',
            'name' => 'Adopter Test',
            'email' => 'adopter.inquiry@example.com',
            'email_verified_at' => now(),
        ]);

        $profile = \App\Models\AdoptersProfile::create([
            'user_id' => $adopterUser->id,
            'adopter_code' => 'ADP-0099',
            'full_name' => 'Adopter Test',
            'email' => 'adopter.inquiry@example.com',
            'phone' => '09171234567',
            'status' => 'active',
        ]);

        $pet = Pet::create([
            'name' => 'Rocky',
            'type' => 'dog',
            'breed' => 'Beagle',
            'status' => 'deceased',
            'age' => 4,
            'gender' => 'male',
            'size' => 'medium',
            'added_by_user_id' => $admin->id,
        ]);

        $report = PetHealthUpdate::create([
            'pet_id' => $pet->id,
            'user_id' => $adopterUser->id,
            'photo_path' => 'pet-updates/rocky.jpg',
            'health_status' => 'deceased',
            'notes' => 'Pet passed away under uncertain circumstances.',
            'check_in_date' => now()->toDateString(),
            'status' => 'memorial_recorded',
            'review_decision' => 'pending',
        ]);

        $response = $this->actingAs($admin)->patch("/adopters/reports/{$report->id}/review", [
            'decision' => 'investigation_pending',
            'staff_remarks' => 'Shelter officer scheduled home visit for Nov 25.',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $report->refresh();
        $this->assertEquals('investigation_pending', $report->review_decision);
        $this->assertEquals('memorial_investigating', $report->status);
        $this->assertEquals('Shelter officer scheduled home visit for Nov 25.', $report->staff_remarks);

        $profile->refresh();
        // Adopter is NOT blacklisted/restricted; remains active
        $this->assertEquals('active', $profile->status);
        $this->assertStringContainsString('On-Site Verification Requested', $profile->admin_notes);
        $this->assertStringContainsString('Rocky', $profile->admin_notes);

        // Check that dedication filter investigating includes this report
        $filterResponse = $this->actingAs($admin)->get('/adopters/reports?tab=pet_dedications&dedication_filter=investigating');
        $filterResponse->assertStatus(200);
        $filterResponse->assertSeeText('Rocky');
        $filterResponse->assertSeeText('On-Site Visit Requested');
        $filterResponse->assertSeeText('Visit Pending');
    }

    public function test_staff_can_view_pet_vaccination_health_card_details_on_pet_dedications(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'name' => 'Dr. Elena Cruz',
            'email_verified_at' => now(),
        ]);

        $adopterUser = User::factory()->create([
            'role' => 'adopter',
            'name' => 'Marco Santos',
            'email' => 'marco@example.com',
            'email_verified_at' => now(),
        ]);

        \App\Models\AdoptersProfile::create([
            'user_id' => $adopterUser->id,
            'adopter_code' => 'ADP-0105',
            'full_name' => 'Marco Santos',
            'email' => 'marco@example.com',
            'phone' => '09175551234',
            'status' => 'active',
        ]);

        $pet = Pet::create([
            'name' => 'Bantay',
            'type' => 'dog',
            'breed' => 'Aspin',
            'status' => 'deceased',
            'age' => 3,
            'gender' => 'male',
            'size' => 'medium',
            'is_neutered' => true,
            'rescue_date' => '2026-10-01',
            'added_by_user_id' => $admin->id,
        ]);

        $application = \App\Models\AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Marco Santos',
            'applicant_email' => 'marco@example.com',
            'applicant_phone' => '09175551234',
            'status' => 'adopted',
            'documents_verified_at' => '2026-10-20 10:00:00',
        ]);

        \App\Models\MedicalLog::create([
            'pet_id' => $pet->id,
            'date' => '2026-10-10',
            'category' => 'vaccination',
            'vaccine_name' => '5-in-1 (DHPP)',
            'administered_by' => 'Dr. Elena Cruz',
            'is_external' => false,
            'clinic_name' => 'CAWS Shelter Clinic',
            'verification_status' => 'verified',
            'verified_by' => $admin->id,
            'verified_at' => '2026-10-10 14:00:00',
            'next_due_date' => '2027-04-10',
            'created_by' => $admin->id,
        ]);

        \App\Models\MedicalLog::create([
            'pet_id' => $pet->id,
            'date' => '2026-11-05',
            'category' => 'vaccination',
            'vaccine_name' => 'Rabies Vaccine',
            'administered_by' => 'Dr. Reyes',
            'is_external' => true,
            'clinic_name' => 'PetVet Clinic',
            'proof_photo_path' => 'medical-proofs/rabies.jpg',
            'verification_status' => 'verified',
            'verified_by' => $admin->id,
            'verified_at' => '2026-11-06 09:00:00',
            'created_by' => $adopterUser->id,
        ]);

        PetHealthUpdate::create([
            'pet_id' => $pet->id,
            'user_id' => $adopterUser->id,
            'adoption_application_id' => $application->id,
            'photo_path' => 'pet-updates/bantay.jpg',
            'health_status' => 'deceased',
            'notes' => 'Passed away due to parvo infection.',
            'check_in_date' => '2026-11-20',
            'status' => 'memorial_recorded',
            'review_decision' => 'pending',
        ]);

        $response = $this->actingAs($admin)->get('/health-welfare-updates?tab=pet_dedications');

        $response->assertStatus(200);
        $response->assertSee('Open Health Card', false);
        $response->assertSee('Pet Vaccination Health Card:', false);
        $response->assertSee('1. Under CAWS Shelter Care', false);
        $response->assertSee('2. Under Adopter Care', false);
        $response->assertSee('View Vet Proof', false);
        $response->assertSee('Back to Review', false);
        $response->assertSee('Oct 01, 2026', false);
        $response->assertSee('Oct 20, 2026', false);
        $response->assertSee('5-in-1 (DHPP)', false);
        $response->assertSee('Rabies Vaccine', false);
        $response->assertSee('Dr. Reyes', false);
        $response->assertSee('Dr. Elena Cruz', false);
    }
}
