<?php

namespace Tests\Feature;

use App\Models\AdoptionApplication;
use App\Models\MedicalLog;
use App\Models\Pet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KaponSchedulingTest extends TestCase
{
    use RefreshDatabase;

    private function createAdminUser(): User
    {
        return User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);
    }

    private function createAdopterUser(): User
    {
        return User::factory()->create([
            'role' => 'adopter',
            'email_verified_at' => now(),
        ]);
    }

    private function createPet(array $overrides = []): Pet
    {
        return Pet::create(array_merge([
            'name' => 'Rocky',
            'type' => 'dog',
            'breed' => 'Mixed',
            'status' => 'adopted',
            'is_neutered' => false,
        ], $overrides));
    }

    private function makeApplication(array $overrides = []): AdoptionApplication
    {
        return AdoptionApplication::create(array_merge([
            'applicant_name' => 'Juan Dela Cruz',
            'applicant_email' => 'juan@example.com',
            'applicant_phone' => '09171234567',
            'status' => 'approved',
            'documents_verified_at' => now(),
            'kapon_status' => 'awaiting_schedule',
        ], $overrides));
    }

    public function test_guest_cannot_update_kapon_schedule(): void
    {
        $pet = $this->createPet();
        $application = $this->makeApplication(['pet_id' => $pet->id]);

        $response = $this->patch("/adoption-applications/{$application->id}/kapon", [
            'kapon_action' => 'schedule',
            'kapon_scheduled_date' => now()->addDays(5)->toDateTimeString(),
        ]);

        $response->assertRedirect('/login');
    }

    public function test_staff_can_schedule_kapon_session(): void
    {
        $admin = $this->createAdminUser();
        $pet = $this->createPet(['is_neutered' => false]);
        $adopter = $this->createAdopterUser();

        $application = $this->makeApplication([
            'pet_id' => $pet->id,
            'user_id' => $adopter->id,
            'applicant_email' => $adopter->email,
            'kapon_status' => 'awaiting_schedule',
        ]);

        $scheduledDate = now()->addDays(7)->format('Y-m-d H:i:s');
        $venue = 'CAWS Main Clinic';
        $instructions = 'Fast companion 8 hours prior to procedure.';

        $response = $this->actingAs($admin)->patch("/adoption-applications/{$application->id}/kapon", [
            'kapon_action' => 'schedule',
            'kapon_scheduled_date' => $scheduledDate,
            'kapon_venue' => $venue,
            'kapon_instructions' => $instructions,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $application->refresh();
        $this->assertEquals('scheduled', $application->kapon_status);
        $this->assertEquals($venue, $application->kapon_venue);
        $this->assertEquals($instructions, $application->kapon_instructions);
    }

    public function test_staff_can_mark_kapon_completed_and_updates_pet_and_medical_log(): void
    {
        $admin = $this->createAdminUser();
        $pet = $this->createPet(['is_neutered' => false]);
        $adopter = $this->createAdopterUser();

        $application = $this->makeApplication([
            'pet_id' => $pet->id,
            'user_id' => $adopter->id,
            'applicant_email' => $adopter->email,
            'kapon_status' => 'scheduled',
            'kapon_scheduled_date' => now()->subDay(),
        ]);

        $completedDate = now()->toDateTimeString();
        $vetName = 'Dr. Maria Santos, DVM';

        $response = $this->actingAs($admin)->patch("/adoption-applications/{$application->id}/kapon", [
            'kapon_action' => 'complete',
            'kapon_completed_at' => $completedDate,
            'kapon_attending_vet' => $vetName,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $application->refresh();
        $pet->refresh();

        $this->assertEquals('completed', $application->kapon_status);
        $this->assertEquals($vetName, $application->kapon_attending_vet);
        $this->assertTrue((bool) $pet->is_neutered);

        // Verify surgical MedicalLog was created for pet medical passport
        $this->assertDatabaseHas('medical_logs', [
            'pet_id' => $pet->id,
            'category' => 'surgery',
            'vaccine_name' => 'Spay / Neuter (Kapon)',
            'administered_by' => $vetName,
            'verification_status' => 'verified',
        ]);
    }

    public function test_staff_can_mark_kapon_not_required(): void
    {
        $admin = $this->createAdminUser();
        $pet = $this->createPet(['is_neutered' => false]);

        $application = $this->makeApplication([
            'pet_id' => $pet->id,
            'kapon_status' => 'awaiting_schedule',
        ]);

        $response = $this->actingAs($admin)->patch("/adoption-applications/{$application->id}/kapon", [
            'kapon_action' => 'not_required',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $application->refresh();
        $pet->refresh();

        $this->assertEquals('not_required', $application->kapon_status);
        $this->assertTrue((bool) $pet->is_neutered);
    }

    public function test_api_my_applications_returns_kapon_fields_to_adopter(): void
    {
        $adopter = $this->createAdopterUser();
        $pet = $this->createPet([
            'name' => 'Luna',
            'is_neutered' => false,
        ]);

        $scheduledDate = now()->addDays(4);

        $this->makeApplication([
            'pet_id' => $pet->id,
            'user_id' => $adopter->id,
            'applicant_name' => $adopter->name,
            'applicant_email' => $adopter->email,
            'status' => 'approved',
            'documents_verified_at' => now(),
            'kapon_status' => 'scheduled',
            'kapon_scheduled_date' => $scheduledDate,
            'kapon_venue' => 'CAWS Shelter Clinic',
            'kapon_instructions' => 'Strictly fast 8-10 hours prior to surgery.',
        ]);

        $response = $this->actingAs($adopter)->getJson('/api/my-applications');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'data' => [
                '*' => [
                    'id',
                    'petName',
                    'kapon_status',
                    'kapon_scheduled_date',
                    'kapon_venue',
                    'kapon_instructions',
                    'is_neutered',
                ],
            ],
        ]);

        $data = $response->json('data.0');
        $this->assertEquals('scheduled', $data['kapon_status']);
        $this->assertEquals('CAWS Shelter Clinic', $data['kapon_venue']);
        $this->assertStringContainsString('Strictly fast', $data['kapon_instructions']);
    }

    public function test_sidebar_does_not_display_kapon_queue_link(): void
    {
        $admin = $this->createAdminUser();
        $petAwaiting = $this->createPet(['name' => 'Bantay', 'is_neutered' => false]);

        $this->makeApplication([
            'pet_id' => $petAwaiting->id,
            'applicant_name' => 'Awaiting Adopter',
            'applicant_email' => 'awaiting@example.com',
            'kapon_status' => 'awaiting_schedule',
        ]);

        $response = $this->actingAs($admin)->get(route('adopters.index'));

        $response->assertStatus(200);
        $response->assertDontSee('Kapon Queue');
        $response->assertDontSee('kapon_filter=awaiting', false);
        $response->assertSee('Awaiting Kapon (1)');
    }

    public function test_adopters_awaiting_kapon_filter_and_quick_kapon_controls(): void
    {
        $admin = $this->createAdminUser();
        $adopterAwaiting = $this->createAdopterUser();
        $adopterScheduled = $this->createAdopterUser();
        $adopterCompleted = $this->createAdopterUser();

        $petAwaiting = $this->createPet(['name' => 'Choco', 'is_neutered' => false]);
        $petScheduled = $this->createPet(['name' => 'Milo', 'is_neutered' => false]);
        $petCompleted = $this->createPet(['name' => 'Toby', 'is_neutered' => true]);

        $this->makeApplication([
            'pet_id' => $petAwaiting->id,
            'user_id' => $adopterAwaiting->id,
            'applicant_name' => 'Maria Awaiting',
            'applicant_email' => $adopterAwaiting->email,
            'kapon_status' => 'awaiting_schedule',
        ]);

        $this->makeApplication([
            'pet_id' => $petScheduled->id,
            'user_id' => $adopterScheduled->id,
            'applicant_name' => 'Pedro Scheduled',
            'applicant_email' => $adopterScheduled->email,
            'kapon_status' => 'scheduled',
            'kapon_scheduled_date' => now()->addDays(5),
        ]);

        $this->makeApplication([
            'pet_id' => $petCompleted->id,
            'user_id' => $adopterCompleted->id,
            'applicant_name' => 'Ana Completed',
            'applicant_email' => $adopterCompleted->email,
            'kapon_status' => 'completed',
        ]);

        $filteredResponse = $this->actingAs($admin)->get(route('adopters.index', ['filter' => 'awaiting_kapon']));
        $filteredResponse->assertStatus(200);
        $filteredResponse->assertSee('Maria Awaiting');
        $filteredResponse->assertSee('Choco');
        $filteredResponse->assertSee('Kapon: Awaiting Schedule');
        $filteredResponse->assertSee('Schedule Kapon');
        $filteredResponse->assertSee('Schedule Kapon Procedure', false);
        $filteredResponse->assertDontSee('Mark Completed');
        $filteredResponse->assertDontSee('Pedro Scheduled');
        $filteredResponse->assertDontSee('Ana Completed');

        $allResponse = $this->actingAs($admin)->get(route('adopters.index'));
        $allResponse->assertStatus(200);
        $allResponse->assertSee('Pedro Scheduled');
        $allResponse->assertSee('Schedule Kapon');
        $allResponse->assertSee('Kapon Completed');

        $neuteredOnlyResponse = $this->actingAs($admin)->get(route('adopters.index', ['search' => 'Ana Completed']));
        $neuteredOnlyResponse->assertStatus(200);
        $neuteredOnlyResponse->assertSee('Ana Completed');
        $neuteredOnlyResponse->assertDontSee('>Schedule Kapon<', false);

        // Legacy adopted pet with is_neutered = false even if kapon_status defaulted to not_required must show Schedule Kapon
        $adopterLegacy = $this->createAdopterUser();
        $petLegacy = $this->createPet(['name' => 'Mikky', 'is_neutered' => false]);
        $this->makeApplication([
            'pet_id' => $petLegacy->id,
            'user_id' => $adopterLegacy->id,
            'applicant_name' => 'Legacy Adopter',
            'applicant_email' => $adopterLegacy->email,
            'kapon_status' => 'not_required',
        ]);

        $legacyResponse = $this->actingAs($admin)->get(route('adopters.index', ['search' => 'Legacy Adopter']));
        $legacyResponse->assertStatus(200);
        $legacyResponse->assertSee('Mikky');
        $legacyResponse->assertSee('Kapon: Awaiting Schedule');
        $legacyResponse->assertSee('>Schedule Kapon<', false);
    }

    public function test_kapon_completion_records_and_displays_signed_in_staff_or_admin_name(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'name' => 'Elena Staff',
            'email_verified_at' => now(),
        ]);
        $pet = $this->createPet(['name' => 'Nori', 'is_neutered' => false]);
        $adopter = $this->createAdopterUser();

        $application = $this->makeApplication([
            'pet_id' => $pet->id,
            'user_id' => $adopter->id,
            'applicant_email' => $adopter->email,
            'kapon_status' => 'scheduled',
            'kapon_scheduled_date' => now()->subDay(),
        ]);

        // Submitting blank or generic placeholder records the signed-in staff/admin's name
        $response = $this->actingAs($staff)->patch("/adoption-applications/{$application->id}/kapon", [
            'kapon_action' => 'complete',
            'kapon_completed_at' => now()->toDateTimeString(),
            'kapon_attending_vet' => 'CAWS Attending Veterinarian',
        ]);
        $response->assertRedirect();

        $application->refresh();
        $this->assertSame('Elena Staff', $application->kapon_attending_vet);
        $this->assertDatabaseHas('medical_logs', [
            'pet_id' => $pet->id,
            'category' => 'surgery',
            'administered_by' => 'Elena Staff',
        ]);

        // Legacy placeholder logs also resolve to creator name in Medical Logs UI
        $legacyPet = $this->createPet(['name' => 'Legacy Kapon', 'is_neutered' => true]);
        \App\Models\MedicalLog::create([
            'pet_id' => $legacyPet->id,
            'date' => now()->toDateString(),
            'category' => 'surgery',
            'vaccine_name' => 'Spay / Neuter (Kapon)',
            'administered_by' => 'CAWS Attending Veterinarian',
            'created_by' => $staff->id,
            'verified_by' => $staff->id,
            'verification_status' => 'verified',
        ]);

        $logsResp = $this->actingAs($staff)->get(route('medical-logs.index'));
        $logsResp->assertOk();
        $logsResp->assertSee('Elena Staff');
        $logsResp->assertDontSee('CAWS Attending Veterinarian');
    }
}
