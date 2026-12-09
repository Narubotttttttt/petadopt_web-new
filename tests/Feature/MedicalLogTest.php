<?php

namespace Tests\Feature;

use App\Models\MedicalLog;
use App\Models\Pet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MedicalLogTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);
    }

    public function test_medical_logs_create_page_renders_with_pet_selection_data(): void
    {
        $pet = Pet::create([
            'name' => 'Charlie',
            'breed' => 'Golden Retriever',
            'color' => 'Golden',
            'gender' => 'male',
            'type' => 'dog',
            'status' => 'available',
        ]);

        $response = $this->actingAs($this->staff)->get(route('medical-logs.create'));

        $response->assertStatus(200);
        $response->assertSee('Add Medical Log');
        $response->assertSee('Search by Pet ID or Name');
        $response->assertSee('Charlie');
        $response->assertSee((string) $pet->id);
    }

    public function test_medical_logs_create_with_preselected_pet(): void
    {
        $pet = Pet::create([
            'name' => 'Milo',
            'breed' => 'Beagle',
            'color' => 'Tri-color',
            'gender' => 'male',
            'type' => 'dog',
            'status' => 'available',
        ]);

        $response = $this->actingAs($this->staff)->get(route('medical-logs.create-for-pet', $pet));

        $response->assertStatus(200);
        $response->assertSee('Milo');
        $response->assertSee((string) $pet->id);
    }

    public function test_store_medical_log_successfully(): void
    {
        $pet = Pet::create([
            'name' => 'Luna',
            'breed' => 'Siamese',
            'color' => 'Cream',
            'gender' => 'female',
            'type' => 'cat',
            'status' => 'available',
        ]);

        $response = $this->actingAs($this->staff)->post(route('medical-logs.store'), [
            'pet_id' => $pet->id,
            'date' => now()->toDateString(),
            'category' => 'vaccination',
            'administered_by' => 'Dr. Reyes',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('medical_logs', [
            'pet_id' => $pet->id,
            'category' => 'vaccination',
            'administered_by' => 'Dr. Reyes',
        ]);
    }

    public function test_store_medical_log_validation_requires_pet_id(): void
    {
        $response = $this->actingAs($this->staff)->post(route('medical-logs.store'), [
            'pet_id' => '',
            'date' => now()->toDateString(),
            'category' => 'vaccination',
        ]);

        $response->assertSessionHasErrors(['pet_id']);
    }

    public function test_edit_medical_log_page_renders_with_preselected_pet(): void
    {
        $pet = Pet::create([
            'name' => 'Cooper',
            'breed' => 'Poodle',
            'color' => 'White',
            'gender' => 'male',
            'type' => 'dog',
            'status' => 'available',
        ]);

        $log = MedicalLog::create([
            'pet_id' => $pet->id,
            'date' => now()->toDateString(),
            'category' => 'deworming',
            'administered_by' => 'Dr. Santos',
            'created_by' => $this->staff->id,
        ]);

        $response = $this->actingAs($this->staff)->get(route('medical-logs.edit', $log));

        $response->assertStatus(200);
        $response->assertSee('Edit Medical Log');
        $response->assertSee('Search by Pet ID or Name');
        $response->assertSee('Cooper');
        $response->assertSee((string) $pet->id);
    }

    public function test_update_medical_log_successfully(): void
    {
        $pet1 = Pet::create([
            'name' => 'Cooper',
            'breed' => 'Poodle',
            'color' => 'White',
            'gender' => 'male',
            'type' => 'dog',
            'status' => 'available',
        ]);

        $pet2 = Pet::create([
            'name' => 'Rocky',
            'breed' => 'Bulldog',
            'color' => 'Brown',
            'gender' => 'male',
            'type' => 'dog',
            'status' => 'available',
        ]);

        $log = MedicalLog::create([
            'pet_id' => $pet1->id,
            'date' => now()->toDateString(),
            'category' => 'deworming',
            'administered_by' => 'Dr. Santos',
            'created_by' => $this->staff->id,
        ]);

        $response = $this->actingAs($this->staff)->patch(route('medical-logs.update', $log), [
            'pet_id' => $pet2->id,
            'date' => now()->toDateString(),
            'category' => 'treatment',
            'administered_by' => 'Dr. Garcia',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('medical_logs', [
            'id' => $log->id,
            'pet_id' => $pet2->id,
            'category' => 'treatment',
            'administered_by' => 'Dr. Garcia',
        ]);
    }

    public function test_pet_medical_passport_endpoint_returns_clinical_passport_data(): void
    {
        $pet = Pet::create([
            'name' => 'Bantay',
            'breed' => 'Aspin',
            'color' => 'Brown',
            'gender' => 'male',
            'type' => 'dog',
            'status' => 'adopted',
        ]);

        $log = MedicalLog::create([
            'pet_id' => $pet->id,
            'date' => now()->toDateString(),
            'category' => 'vaccination',
            'administered_by' => 'Dr. Reyes',
            'next_due_date' => now()->addMonths(6)->toDateString(),
            'created_by' => $this->staff->id,
        ]);

        $adopter = User::factory()->create([
            'role' => 'adopter',
            'email' => 'adopter@test.com',
        ]);

        \App\Models\AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Juan Dela Cruz',
            'applicant_email' => $adopter->email,
            'applicant_phone' => '09123456789',
            'status' => 'approved',
            'message' => 'Loving home',
        ]);

        $response = $this->actingAs($adopter, 'sanctum')->getJson("/api/pets/{$pet->id}/medical-passport");

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'passport' => [
                'pet' => [
                    'id' => $pet->id,
                    'name' => 'Bantay',
                ],
                'clinical_summary' => [
                    'vaccine_status' => 'Up to Date',
                ],
            ],
        ]);
    }

    public function test_adoption_application_show_displays_medical_clearance_card(): void
    {
        $pet = Pet::create([
            'name' => 'Brownie',
            'breed' => 'Aspin',
            'color' => 'Brown',
            'gender' => 'male',
            'type' => 'dog',
            'status' => 'available',
        ]);

        MedicalLog::create([
            'pet_id' => $pet->id,
            'date' => now()->toDateString(),
            'category' => 'vaccination',
            'administered_by' => 'Dr. Cruz',
            'next_due_date' => now()->addMonths(6)->toDateString(),
            'created_by' => $this->staff->id,
        ]);

        $application = \App\Models\AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Maria Santos',
            'applicant_email' => 'maria@test.com',
            'applicant_phone' => '09987654321',
            'status' => 'under_review',
            'message' => 'Adoption application',
        ]);

        $response = $this->actingAs($this->staff)->get(route('adoption-applications.show', $application));

        $response->assertStatus(200);
        $response->assertSee('Clinical & Vaccination Clearance', false);
        $response->assertSee('Vaccination Status');
        $response->assertSee('Deworming Status');
    }

    public function test_new_vaccination_log_fulfills_and_clears_prior_overdue_due_date(): void
    {
        $pet = Pet::create([
            'name' => 'Max',
            'breed' => 'Shih Tzu',
            'color' => 'White',
            'gender' => 'male',
            'type' => 'dog',
            'status' => 'available',
        ]);

        // Prior vaccination with an overdue due date
        $oldLog = MedicalLog::create([
            'pet_id' => $pet->id,
            'date' => now()->subMonths(7)->toDateString(),
            'category' => 'vaccination',
            'administered_by' => 'Shelter Vet',
            'next_due_date' => now()->subMonth()->toDateString(),
            'created_by' => $this->staff->id,
        ]);

        $this->assertEquals(1, MedicalLog::whereNotNull('next_due_date')->whereDate('next_due_date', '<', now()->startOfDay())->count());

        // Now staff records the new booster administered at an outside clinic
        $response = $this->actingAs($this->staff)->post(route('medical-logs.store'), [
            'pet_id' => $pet->id,
            'date' => now()->toDateString(),
            'category' => 'vaccination',
            'administered_by' => 'Dr. Cruz (ABC Animal Clinic)',
        ]);

        $response->assertRedirect();

        // The old log's next_due_date is now fulfilled and cleared
        $this->assertNull($oldLog->fresh()->next_due_date);

        // There are now 0 overdue records in the system
        $this->assertEquals(0, MedicalLog::whereNotNull('next_due_date')->whereDate('next_due_date', '<', now()->startOfDay())->count());

        // The new log has a future due date (6 months ahead)
        $newLog = MedicalLog::where('pet_id', $pet->id)->latest('id')->first();
        $this->assertNotNull($newLog->next_due_date);
        $this->assertTrue($newLog->next_due_date->isFuture());
    }

    public function test_store_medical_log_with_vaccine_name_detail(): void
    {
        $pet = Pet::create([
            'name' => 'Bella',
            'breed' => 'Shih Tzu',
            'color' => 'White',
            'gender' => 'female',
            'type' => 'dog',
            'status' => 'available',
        ]);

        $response = $this->actingAs($this->staff)->post(route('medical-logs.store'), [
            'pet_id' => $pet->id,
            'date' => now()->toDateString(),
            'category' => 'vaccination',
            'vaccine_name' => '5-in-1 (DHPP)',
            'administered_by' => 'Dr. Santos',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('medical_logs', [
            'pet_id' => $pet->id,
            'category' => 'vaccination',
            'vaccine_name' => '5-in-1 (DHPP)',
            'administered_by' => 'Dr. Santos',
        ]);
    }

    public function test_send_medical_reminders_command_runs_successfully(): void
    {
        $pet = Pet::create([
            'name' => 'Rocky',
            'breed' => 'German Shepherd',
            'color' => 'Black and Tan',
            'gender' => 'male',
            'type' => 'dog',
            'status' => 'adopted',
        ]);

        MedicalLog::create([
            'pet_id' => $pet->id,
            'date' => now()->subMonths(6)->toDateString(),
            'category' => 'vaccination',
            'vaccine_name' => 'Anti-Rabies',
            'administered_by' => 'Shelter Vet',
            'next_due_date' => now()->addDays(3)->toDateString(),
            'created_by' => $this->staff->id,
        ]);

        \App\Models\AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Carlos Dalisay',
            'applicant_email' => 'carlos@example.com',
            'applicant_phone' => '09123456789',
            'status' => 'approved',
            'message' => 'Good home',
        ]);

        $this->artisan('reminders:send')
            ->expectsOutputToContain('Checking medical logs for scheduled reminders...')
            ->assertExitCode(0);
    }

    public function test_store_deworming_log_auto_calculates_3_months_due_date(): void
    {
        $pet = Pet::create([
            'name' => 'Brownie',
            'breed' => 'Aspin',
            'color' => 'Brown',
            'gender' => 'male',
            'type' => 'dog',
            'status' => 'available',
        ]);

        $todayStr = now()->toDateString();
        $expectedDueDate = now()->addMonths(3)->toDateString();

        $response = $this->actingAs($this->staff)->post(route('medical-logs.store'), [
            'pet_id' => $pet->id,
            'date' => $todayStr,
            'category' => 'deworming',
            'vaccine_name' => 'Canex Puppy/Dog',
            'administered_by' => 'Dr. Santos',
        ]);

        $response->assertRedirect();

        $log = MedicalLog::where('pet_id', $pet->id)->where('category', 'deworming')->first();
        $this->assertNotNull($log);
        $this->assertEquals($expectedDueDate, $log->next_due_date->format('Y-m-d'));
    }

    public function test_automated_reminder_distinguishes_deworming_dose_from_vaccine_booster(): void
    {
        $pet = Pet::create([
            'name' => 'Bella',
            'type' => 'dog',
            'status' => 'adopted',
        ]);

        // Deworming due in 3 days
        MedicalLog::create([
            'pet_id' => $pet->id,
            'date' => now()->subMonths(3)->addDays(3)->toDateString(),
            'category' => 'deworming',
            'vaccine_name' => 'Canex Puppy/Dog',
            'administered_by' => 'Dr. Santos',
            'next_due_date' => now()->addDays(3)->toDateString(),
            'created_by' => $this->staff->id,
        ]);

        \App\Models\AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Elena Gilbert',
            'applicant_email' => 'elena@example.com',
            'applicant_phone' => '09123456789',
            'status' => 'approved',
            'message' => 'Great home',
        ]);

        $this->artisan('reminders:send')
            ->expectsOutputToContain('Dispatching Deworming notification to elena@example.com')
            ->assertExitCode(0);
    }

    public function test_medical_logs_index_renders_with_interactive_filter_cards(): void
    {
        $pet = Pet::create([
            'name' => 'Cooper',
            'type' => 'dog',
            'breed' => 'Aspin',
            'status' => 'available',
        ]);

        MedicalLog::create([
            'pet_id' => $pet->id,
            'date' => now()->toDateString(),
            'category' => 'vaccination',
            'vaccine_name' => 'Anti-Rabies',
            'administered_by' => 'Dr. Santos',
            'created_by' => $this->staff->id,
        ]);

        MedicalLog::create([
            'pet_id' => $pet->id,
            'date' => now()->toDateString(),
            'category' => 'deworming',
            'vaccine_name' => 'Canex Puppy/Dog',
            'administered_by' => 'Dr. Santos',
            'created_by' => $this->staff->id,
        ]);

        $response = $this->actingAs($this->staff)->get(route('medical-logs.index'));
        $response->assertStatus(200);
        $response->assertSee('Total Logs');
        $response->assertSee('Vaccinations');
        $response->assertSee('Dewormings');
        $response->assertSee('Anti-Rabies');
        $response->assertSee('Canex Puppy/Dog');
    }

    public function test_medical_logs_index_filters_by_category(): void
    {
        $pet = Pet::create([
            'name' => 'Cooper',
            'type' => 'dog',
            'breed' => 'Aspin',
            'status' => 'available',
        ]);

        MedicalLog::create([
            'pet_id' => $pet->id,
            'date' => now()->toDateString(),
            'category' => 'vaccination',
            'vaccine_name' => 'Anti-Rabies',
            'administered_by' => 'Dr. Santos',
            'created_by' => $this->staff->id,
        ]);

        MedicalLog::create([
            'pet_id' => $pet->id,
            'date' => now()->toDateString(),
            'category' => 'deworming',
            'vaccine_name' => 'Canex Dewormer',
            'administered_by' => 'Dr. Santos',
            'created_by' => $this->staff->id,
        ]);

        // Filter vaccination
        $vaccineResponse = $this->actingAs($this->staff)->get(route('medical-logs.index', ['filter' => 'vaccination']));
        $vaccineResponse->assertStatus(200);
        $vaccineResponse->assertSee('Anti-Rabies');
        $vaccineResponse->assertDontSee('Canex Dewormer');

        // Filter deworming
        $dewormResponse = $this->actingAs($this->staff)->get(route('medical-logs.index', ['filter' => 'deworming']));
        $dewormResponse->assertStatus(200);
        $dewormResponse->assertSee('Canex Dewormer');
        $dewormResponse->assertDontSee('Anti-Rabies');
    }

    public function test_external_vaccination_submission_generates_admin_notification(): void
    {
        $adopter = User::factory()->create(['role' => 'adopter', 'name' => 'Maria Santos']);
        $pet = Pet::create(['name' => 'Luna', 'type' => 'cat', 'status' => 'adopted']);

        MedicalLog::create([
            'pet_id'              => $pet->id,
            'date'                => now()->toDateString(),
            'category'            => 'vaccination',
            'vaccine_name'        => 'Rabies Vaccine',
            'administered_by'     => 'PetVet Clinic',
            'is_external'         => true,
            'verification_status' => 'pending',
            'created_by'          => $adopter->id,
        ]);

        \App\Services\AdminNotificationService::clearCache();
        $notifs = \App\Services\AdminNotificationService::getNotifications();

        $vaccineNotif = collect($notifs['notifications'])->firstWhere('type', 'vaccination_proof_pending');
        $this->assertNotNull($vaccineNotif);
        $this->assertEquals('New Vaccination Record Submitted', $vaccineNotif['title']);
        $this->assertEquals('Maria Santos', $vaccineNotif['adopter_name']);
        $this->assertEquals('Review Proof', $vaccineNotif['action_hint']);
        $this->assertEquals('Rabies Vaccine Proof Verification', $vaccineNotif['pet_details'][0]['status_label']);
        $this->assertEquals('Maria Santos uploaded an external vaccination record for Luna (Rabies Vaccine). Verification needed.', $vaccineNotif['message']);
        $this->assertStringContainsString('/health-welfare-updates?tab=vet_proofs&verify_log_id=', $vaccineNotif['action_url']);
        $this->assertStringContainsString('/health-welfare-updates?tab=vet_proofs&verify_log_id=', $vaccineNotif['url']);

        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $reportPageResponse = $this->actingAs($admin)->get($vaccineNotif['action_url']);
        $reportPageResponse->assertStatus(200);
        $reportPageResponse->assertSeeText('Vaccination updates');
        $reportPageResponse->assertSee('Veterinary Proof Verification');
    }

    public function test_staff_can_verify_external_vaccination_log_without_database_error(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $adopter = User::factory()->create(['role' => 'adopter', 'name' => 'Mayang Santos', 'email' => 'mayang@example.com']);
        $pet = Pet::create(['name' => 'Brownie', 'type' => 'dog', 'status' => 'adopted']);

        \App\Models\AdoptionApplication::create([
            'pet_id'          => $pet->id,
            'applicant_name'  => 'Mayang Santos',
            'applicant_email' => 'mayang@example.com',
            'applicant_phone' => '09123456789',
            'status'          => 'approved',
        ]);

        $log = MedicalLog::create([
            'pet_id'              => $pet->id,
            'date'                => now()->toDateString(),
            'category'            => 'vaccination',
            'vaccine_name'        => 'Anti-Rabies',
            'administered_by'     => 'PetVet Clinic',
            'is_external'         => true,
            'verification_status' => 'pending',
            'created_by'          => $adopter->id,
        ]);

        $response = $this->actingAs($admin)->patch(route('medical-logs.verify', $log->id), [
            'status'        => 'verified',
            'next_due_date' => now()->addYear()->format('Y-m-d'),
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();

        $log->refresh();
        $this->assertEquals('verified', $log->verification_status);
        $this->assertEquals($admin->id, $log->verified_by);
    }

    public function test_deceased_pet_update_generates_admin_notification(): void
    {
        $adopter = User::factory()->create(['role' => 'adopter', 'name' => 'Juan Dela Cruz', 'email' => 'juan@example.com']);
        $pet = Pet::create(['name' => 'Rocky', 'type' => 'dog', 'status' => 'adopted']);

        $application = \App\Models\AdoptionApplication::create([
            'pet_id'          => $pet->id,
            'applicant_name'  => 'Juan Dela Cruz',
            'applicant_email' => 'juan@example.com',
            'applicant_phone' => '09123456789',
            'status'          => 'approved',
        ]);

        \App\Models\PetHealthUpdate::create([
            'adoption_application_id' => $application->id,
            'pet_id'                  => $pet->id,
            'user_id'                 => $adopter->id,
            'photo_path'              => 'health_updates/default.jpg',
            'health_status'           => 'deceased',
            'notes'                   => 'Rocky passed away peacefully from old age.',
            'check_in_date'           => now()->toDateString(),
            'status'                  => 'memorial_recorded',
            'review_decision'         => 'pending',
        ]);

        \App\Services\AdminNotificationService::clearCache();
        $notifs = \App\Services\AdminNotificationService::getNotifications();

        $deceasedNotif = collect($notifs['notifications'])->first(function ($n) {
            return ($n['pet_details'][0]['status_type'] ?? '') === 'deceased';
        });

        $this->assertNotNull($deceasedNotif);
        $this->assertEquals('Pet Passing Notice & Memorial Dedication', $deceasedNotif['title']);
        $this->assertEquals('Juan Dela Cruz submitted a pet passing report and memorial dedication for Rocky. Shelter review is required to verify natural causes or record welfare findings.', $deceasedNotif['message']);
        $this->assertEquals('Awaiting Shelter Review', $deceasedNotif['pet_details'][0]['status_label']);
        $this->assertEquals('Review Dedication & Determine Standing', $deceasedNotif['action_hint']);
        $this->assertStringContainsString('tab=pet_dedications', $deceasedNotif['action_url']);
    }

    public function test_medical_log_create_and_edit_lock_administered_by_to_signed_in_user_without_dropdown(): void
    {
        $otherStaff = User::factory()->create(['role' => 'staff', 'name' => 'Other Staff Member', 'email_verified_at' => now()]);
        $pet = Pet::create(['name' => 'Kopi', 'type' => 'dog', 'status' => 'available']);

        $createResponse = $this->actingAs($this->staff)->get(route('medical-logs.create', ['pet_id' => $pet->id]));
        $createResponse->assertStatus(200);
        $createResponse->assertSee($this->staff->name . ' (Authorized Staff)', false);
        $createResponse->assertSee('Signed In', false);
        $createResponse->assertDontSee('<select', false);
        $createResponse->assertDontSee('Other Staff Member', false);

        $log = MedicalLog::create([
            'pet_id' => $pet->id,
            'date' => now()->toDateString(),
            'category' => 'vaccination',
            'administered_by' => $otherStaff->name,
            'created_by' => $otherStaff->id,
        ]);

        $editResponse = $this->actingAs($this->staff)->get(route('medical-logs.edit', $log));
        $editResponse->assertStatus(200);
        $editResponse->assertSee($this->staff->name . ' (Authorized Staff)', false);
        $editResponse->assertDontSee('<select', false);
    }

    public function test_staff_can_log_vaccination_and_deworming_together_in_one_submission(): void
    {
        $pet = Pet::create(['name' => 'Toby', 'type' => 'cat', 'status' => 'in_shelter']);
        $today = now()->toDateString();
        $vaxDue = now()->addMonths(6)->toDateString();
        $dewormDue = now()->addMonth()->toDateString();

        $createPage = $this->actingAs($this->staff)->get(route('medical-logs.create', [
            'pet_id' => $pet->id,
            'category' => 'both',
            'redirect_to' => '/pets?status=in_shelter',
        ]));
        $createPage->assertOk();
        $createPage->assertSee('Select Both');
        $createPage->assertSee('Save Vaccination & Deworming', false);

        $response = $this->actingAs($this->staff)->post(route('medical-logs.store'), [
            'pet_id' => $pet->id,
            'date' => $today,
            'categories' => ['vaccination', 'deworming'],
            'vaccine_name' => '4-in-1 (FVRCP)',
            'vaccine_next_due_date' => $vaxDue,
            'deworming_name' => 'Broadline (Feline Spot-on)',
            'deworming_next_due_date' => $dewormDue,
            'redirect_to' => '/pets?status=in_shelter',
        ]);

        $response->assertRedirect('/pets?status=in_shelter');
        $response->assertSessionHas('success', "Vaccination and deworming logs saved for {$pet->name}.");

        $vaxLog = MedicalLog::where('pet_id', $pet->id)->where('category', 'vaccination')->first();
        $dewormLog = MedicalLog::where('pet_id', $pet->id)->where('category', 'deworming')->first();

        $this->assertNotNull($vaxLog);
        $this->assertSame('4-in-1 (FVRCP)', $vaxLog->vaccine_name);
        $this->assertSame($vaxDue, $vaxLog->next_due_date->format('Y-m-d'));

        $this->assertNotNull($dewormLog);
        $this->assertSame('Broadline (Feline Spot-on)', $dewormLog->vaccine_name);
        $this->assertSame($dewormDue, $dewormLog->next_due_date->format('Y-m-d'));
    }

    public function test_verified_external_vaccination_displays_both_clinic_and_verifier_in_logs_and_passport(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Junar Abcede', 'email_verified_at' => now()]);
        $adopter = User::factory()->create(['role' => 'adopter', 'name' => 'Elena Adopter', 'email' => 'elena.ext@example.com', 'email_verified_at' => now()]);
        $pet = Pet::create(['name' => 'Biscuit', 'type' => 'dog', 'status' => 'adopted']);

        \App\Models\AdoptionApplication::create([
            'pet_id' => $pet->id,
            'user_id' => $adopter->id,
            'applicant_name' => 'Elena Adopter',
            'applicant_email' => $adopter->email,
            'status' => 'approved',
        ]);

        MedicalLog::create([
            'pet_id' => $pet->id,
            'date' => now()->toDateString(),
            'category' => 'vaccination',
            'vaccine_name' => 'Anti-Rabies',
            'administered_by' => 'Xavier Vet Clinic (Dr. Reyes)',
            'clinic_name' => 'Xavier Vet Clinic',
            'is_external' => true,
            'verification_status' => 'verified',
            'verified_by' => $admin->id,
            'verified_at' => now(),
            'created_by' => $adopter->id,
        ]);

        $logsResponse = $this->actingAs($admin)->get(route('medical-logs.index'));
        $logsResponse->assertOk();
        $logsResponse->assertSee('Xavier Vet Clinic (Dr. Reyes)');
        $logsResponse->assertSee('Licensed Veterinarian');
        $logsResponse->assertSee('Verified by Junar Abcede (Admin)');

        $passportResponse = $this->actingAs($adopter, 'sanctum')->getJson("/api/pets/{$pet->id}/medical-passport");
        $passportResponse->assertOk();
        $logItem = collect($passportResponse->json('passport.records'))->first();
        $this->assertNotNull($logItem);
        $this->assertSame('Xavier Vet Clinic', $logItem['clinic_name']);
        $this->assertSame('Junar Abcede', $logItem['verifier_name']);
        $this->assertSame('Admin', $logItem['verifier_role']);
    }

    public function test_medical_logs_are_grouped_and_filterable_by_month(): void
    {
        $pet = Pet::create(['name' => 'Mocha', 'type' => 'cat', 'status' => 'available']);

        MedicalLog::create([
            'pet_id' => $pet->id,
            'date' => '2026-11-10',
            'category' => 'vaccination',
            'vaccine_name' => 'Nov Rabies',
            'administered_by' => $this->staff->name,
            'created_by' => $this->staff->id,
        ]);

        MedicalLog::create([
            'pet_id' => $pet->id,
            'date' => '2026-12-05',
            'category' => 'deworming',
            'vaccine_name' => 'Dec Dewormer',
            'administered_by' => $this->staff->name,
            'created_by' => $this->staff->id,
        ]);

        $allResp = $this->actingAs($this->staff)->get(route('medical-logs.index'));
        $allResp->assertOk();
        $allResp->assertSee('December 2026');
        $allResp->assertSee('November 2026');
        $allResp->assertSee('Nov Rabies');
        $allResp->assertSee('Dec Dewormer');

        $novResp = $this->actingAs($this->staff)->get(route('medical-logs.index', ['month' => '2026-11']));
        $novResp->assertOk();
        $novResp->assertSee('Nov Rabies');
        $novResp->assertSee('Showing 1 Total Record in November 2026');
        $novResp->assertDontSee('Dec Dewormer');
    }

    public function test_editing_next_due_date_to_reminder_milestone_immediately_dispatches_push_notification(): void
    {
        \Illuminate\Support\Facades\Http::fake([
            'https://oauth2.googleapis.com/*' => \Illuminate\Support\Facades\Http::response(['access_token' => 'mock_token', 'expires_in' => 3600]),
            'https://fcm.googleapis.com/*'    => \Illuminate\Support\Facades\Http::response(['name' => 'projects/mock/messages/456']),
        ]);

        $adopter = User::factory()->create([
            'role' => 'adopter',
            'email' => 'reminder.demo@example.com',
            'fcm_token' => 'demo_fcm_token_123',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create(['name' => 'Yoshi', 'type' => 'dog', 'status' => 'adopted']);
        \App\Models\AdoptionApplication::create([
            'pet_id' => $pet->id,
            'user_id' => $adopter->id,
            'applicant_name' => 'Reminder Demo Adopter',
            'applicant_email' => $adopter->email,
            'status' => 'approved',
        ]);

        $log = MedicalLog::create([
            'pet_id' => $pet->id,
            'date' => now()->subMonths(6)->toDateString(),
            'category' => 'vaccination',
            'vaccine_name' => 'Anti-Rabies',
            'next_due_date' => now()->addMonths(6)->toDateString(),
            'administered_by' => $this->staff->name,
            'created_by' => $this->staff->id,
        ]);

        // Test 0-day (Due Today) edit triggers instant milestone reminder
        $todayStr = now()->toDateString();
        $respToday = $this->actingAs($this->staff)->put(route('medical-logs.update', $log), [
            'pet_id' => $pet->id,
            'date' => $log->date->format('Y-m-d'),
            'category' => 'vaccination',
            'vaccine_name' => 'Anti-Rabies',
            'next_due_date' => $todayStr,
        ]);
        $respToday->assertRedirect(route('medical-logs.index'));
        $respToday->assertSessionHas('success', 'Medical log entry updated for Yoshi (today push reminder sent).');

        // Test 3-day milestone via MedicalReminderService
        $log->update(['next_due_date' => now()->addDays(3)->toDateString()]);
        $match3 = \App\Services\MedicalReminderService::dispatchMilestoneIfMatching($log->fresh());
        $this->assertNotNull($match3);
        $this->assertSame(3, $match3['days']);
        $this->assertSame(1, $match3['sent']);

        // Test 7-day & 30-day milestone payloads
        $log->update(['next_due_date' => now()->addDays(7)->toDateString()]);
        $this->assertSame(7, \App\Services\MedicalReminderService::resolveMilestoneDays($log->fresh()));
        $payload7 = \App\Services\MedicalReminderService::buildMilestonePayload($log->fresh(), 7);
        $this->assertSame('Upcoming Vaccine Booster: Yoshi', $payload7['title']);

        $log->update(['next_due_date' => now()->addDays(30)->toDateString()]);
        $this->assertSame(30, \App\Services\MedicalReminderService::resolveMilestoneDays($log->fresh()));
        $payload30 = \App\Services\MedicalReminderService::buildMilestonePayload($log->fresh(), 30);
        $this->assertSame('Vaccination Advisory: Yoshi', $payload30['title']);

        \Illuminate\Support\Facades\Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'fcm.googleapis.com')) {
                return false;
            }
            $data = $request->data();
            return ($data['message']['notification']['title'] ?? '') === 'Vaccine Booster Due Today: Yoshi'
                && ($data['message']['data']['days_left'] ?? '') === '0';
        });
    }

    public function test_my_applications_exposes_adopter_vaccination_update_indicator(): void
    {
        $adopter = User::factory()->create([
            'role' => 'adopter',
            'email' => 'vax.card@example.com',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create(['name' => 'Peaches', 'type' => 'cat', 'status' => 'adopted']);
        $app = \App\Models\AdoptionApplication::create([
            'pet_id' => $pet->id,
            'user_id' => $adopter->id,
            'applicant_name' => 'Vax Adopter',
            'applicant_email' => $adopter->email,
            'status' => 'approved',
        ]);

        // 1. No records -> 'none'
        $noneResp = $this->actingAs($adopter, 'sanctum')->getJson('/api/my-applications');
        $noneResp->assertOk();
        $noneApp = collect($noneResp->json('data'))->firstWhere('id', $app->id);
        $this->assertSame('none', $noneApp['vaccination_update_status']);
        $this->assertFalse($noneApp['vaccination_updated_by_adopter']);

        // 2. External upload pending -> 'pending_review'
        $extLog = MedicalLog::create([
            'pet_id' => $pet->id,
            'date' => now()->toDateString(),
            'category' => 'vaccination',
            'vaccine_name' => '4-in-1 (FVRCP)',
            'clinic_name' => 'CDO Pet Care',
            'administered_by' => 'CDO Pet Care',
            'is_external' => true,
            'verification_status' => 'pending',
            'created_by' => $adopter->id,
        ]);

        $pendingResp = $this->actingAs($adopter, 'sanctum')->getJson('/api/my-applications');
        $pendingResp->assertOk();
        $pendingApp = collect($pendingResp->json('data'))->firstWhere('id', $app->id);
        $this->assertSame('pending_review', $pendingApp['vaccination_update_status']);
        $this->assertTrue($pendingApp['vaccination_updated_by_adopter']);

        // 3. Verified -> 'verified'
        $extLog->update([
            'verification_status' => 'verified',
            'verified_by' => $this->staff->id,
            'verified_at' => now(),
        ]);

        $verifiedResp = $this->actingAs($adopter, 'sanctum')->getJson('/api/my-applications');
        $verifiedResp->assertOk();
        $verifiedApp = collect($verifiedResp->json('data'))->firstWhere('id', $app->id);
        $this->assertSame('verified', $verifiedApp['vaccination_update_status']);
        $this->assertTrue($verifiedApp['vaccination_updated_by_adopter']);
        $this->assertSame('CDO Pet Care', $verifiedApp['latest_vaccination_clinic']);
    }

    public function test_medical_passport_excludes_rejected_logs_and_sorts_latest_record_first(): void
    {
        $adopter = User::factory()->create([
            'role' => 'adopter',
            'email' => 'passport.order@example.com',
            'email_verified_at' => now(),
        ]);
        $pet = Pet::create(['name' => 'MikkyTest', 'type' => 'dog', 'status' => 'adopted']);
        \App\Models\AdoptionApplication::create([
            'pet_id' => $pet->id,
            'user_id' => $adopter->id,
            'applicant_name' => 'Passport Order',
            'applicant_email' => $adopter->email,
            'status' => 'approved',
        ]);

        $today = now()->toDateString();

        // Older record today
        MedicalLog::create([
            'pet_id' => $pet->id,
            'date' => $today,
            'category' => 'surgery',
            'vaccine_name' => 'Spay / Neuter (Kapon)',
            'administered_by' => $this->staff->name,
            'created_by' => $this->staff->id,
        ]);

        // Rejected external submission today (must be excluded)
        MedicalLog::create([
            'pet_id' => $pet->id,
            'date' => $today,
            'category' => 'vaccination',
            'vaccine_name' => 'Blurred Upload',
            'clinic_name' => 'Vet',
            'administered_by' => 'Vet',
            'is_external' => true,
            'verification_status' => 'rejected',
            'created_by' => $adopter->id,
        ]);

        // Latest verified vaccination update today (must appear FIRST at index 0)
        MedicalLog::create([
            'pet_id' => $pet->id,
            'date' => $today,
            'category' => 'vaccination',
            'vaccine_name' => '5-in-1 (DHPP)',
            'clinic_name' => 'PetVet Clinic',
            'administered_by' => 'PetVet Clinic',
            'is_external' => true,
            'verification_status' => 'verified',
            'verified_by' => $this->staff->id,
            'verified_at' => now(),
            'created_by' => $adopter->id,
        ]);

        $resp = $this->actingAs($adopter, 'sanctum')->getJson("/api/pets/{$pet->id}/medical-passport");
        $resp->assertOk();

        $records = $resp->json('passport.records');
        $this->assertCount(2, $records);
        $this->assertSame(2, $resp->json('passport.clinical_summary.total_records_count'));
        $this->assertSame('5-in-1 (DHPP)', $records[0]['vaccine_name']);
        $this->assertSame('Spay / Neuter (Kapon)', $records[1]['vaccine_name']);
    }
}

