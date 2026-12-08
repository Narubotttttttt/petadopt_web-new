<?php

namespace Tests\Feature;

use App\Models\AdoptersProfile;
use App\Models\AdoptionApplication;
use App\Models\Pet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeVisitReclaimTest extends TestCase
{
    use RefreshDatabase;

    private function createFinalizedAdoption(User $staff): array
    {
        $adopter = User::factory()->create([
            'role' => 'adopter',
            'name' => 'Liza Mendoza',
            'email' => 'liza@example.com',
            'email_verified_at' => now(),
        ]);

        $profile = AdoptersProfile::create([
            'user_id' => $adopter->id,
            'adopter_code' => 'ADP-0201',
            'full_name' => 'Liza Mendoza',
            'email' => 'liza@example.com',
            'phone' => '09171239876',
            'address' => 'Cagayan de Oro City',
            'status' => 'active',
        ]);

        $pet = Pet::create([
            'name' => 'Shadow',
            'type' => 'dog',
            'breed' => 'Aspin',
            'status' => 'adopted',
            'age' => 2,
            'gender' => 'male',
            'size' => 'medium',
            'rescue_date' => '2026-09-01',
            'added_by_user_id' => $staff->id,
        ]);

        $application = AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Liza Mendoza',
            'applicant_email' => 'liza@example.com',
            'applicant_phone' => '09171239876',
            'status' => 'approved',
            'approved_at' => now()->subDays(20),
            'documents_verified_at' => now()->subDays(18),
            'staff_id' => $staff->id,
            'staff_name' => $staff->name,
        ]);

        return compact('adopter', 'profile', 'pet', 'application');
    }

    public function test_staff_can_log_home_visitation_without_ending_custody(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'name' => 'Officer Carlo', 'email_verified_at' => now()]);
        $data = $this->createFinalizedAdoption($staff);

        $response = $this->actingAs($staff)->post(
            route('adopters.home-visit-reclaim', $data['application']->id),
            [
                'action_type' => 'log_visit',
                'home_visit_date' => '2026-12-07',
                'home_visit_condition' => 'satisfactory',
                'notes' => 'Pet clean, active, and sheltered properly.',
            ]
        );

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $app = $data['application']->fresh();
        $this->assertSame('approved', $app->status);
        $this->assertSame('satisfactory', $app->home_visit_condition);
        $this->assertSame('Pet clean, active, and sheltered properly.', $app->home_visit_notes);
        $this->assertSame('adopted', $data['pet']->fresh()->status);
        $this->assertSame('active', $data['profile']->fresh()->status);
        $this->assertStringContainsString('Home Visit Logged', $data['profile']->fresh()->admin_notes);
    }

    public function test_admin_can_reclaim_neglected_pet_to_in_shelter_and_preserve_history(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin Jane', 'email_verified_at' => now()]);
        $data = $this->createFinalizedAdoption($admin);

        $response = $this->actingAs($admin)->post(
            route('adopters.home-visit-reclaim', $data['application']->id),
            [
                'action_type' => 'reclaim',
                'home_visit_date' => '2026-12-08',
                'home_visit_condition' => 'neglect_observed',
                'notes' => 'Pet found tethered outdoors without shelter or clean water.',
                'adopter_sanction' => 'blacklisted',
            ]
        );

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $app = $data['application']->fresh();
        $this->assertSame('returned', $app->status);
        $this->assertNotNull($app->returned_at);
        $this->assertSame($admin->id, $app->returned_by);
        $this->assertSame('Pet found tethered outdoors without shelter or clean water.', $app->return_reason);
        $this->assertNotNull($app->documents_verified_at);

        $pet = $data['pet']->fresh();
        $this->assertSame('in_shelter', $pet->status);
        $this->assertNull($pet->name);
        $this->assertStringContainsString('Reclaimed after home visit', $pet->intake_condition);
        $this->assertStringContainsString('Proposed Pet Name: Shadow', $app->message);

        // Reclaimed pet hides former adopter name in In Shelter and Ready for Adoption lists
        session()->forget('success');
        $inShelterPage = $this->actingAs($admin)->get(route('pets.index', ['status' => 'in_shelter']));
        $inShelterPage->assertStatus(200);
        $inShelterPage->assertSeeText('Pet no. ' . $pet->id);
        $inShelterPage->assertDontSeeText('Shadow');

        $pet->update(['status' => 'available']);
        $readyPage = $this->actingAs($admin)->get(route('pets.index', ['status' => 'available']));
        $readyPage->assertStatus(200);
        $readyPage->assertSeeText('Pet no. ' . $pet->id);
        $readyPage->assertDontSeeText('Shadow');

        $profile = $data['profile']->fresh();
        $this->assertSame('blacklisted', $profile->status);
        $this->assertStringContainsString('Home Visit Reclaim', $profile->admin_notes);

        // Returned pet no longer counts as active custody against household capacity
        $capacity = AdoptionApplication::getAdoptionCapacityDetails('liza@example.com');
        $this->assertSame(0, $capacity['active_pets_count']);

        // Blacklisted filter on /adopters still surfaces this profile with Returned badge
        $adoptersPage = $this->actingAs($admin)->get(route('adopters.index', ['filter' => 'blacklisted']));
        $adoptersPage->assertStatus(200);
        $adoptersPage->assertSeeText('Liza Mendoza');
        $adoptersPage->assertSeeText('Shadow');
        $adoptersPage->assertSeeText('Returned to Shelter');

        // Pet History timeline logs the return cleanly
        $historyPage = $this->actingAs($admin)->get(route('pet-history.index', ['pet_id' => $pet->id]));
        $historyPage->assertStatus(200);
        $historyPage->assertSee('Pet Returned to Shelter', false);

        // Mobile API reflects returned custody cleanly without triggering active booster reminders
        $apiApps = $this->actingAs($data['adopter'], 'sanctum')->getJson('/api/my-applications');
        $apiApps->assertOk();
        $apiApp = collect($apiApps->json('data'))->firstWhere('id', $app->id);
        $this->assertNotNull($apiApp);
        $this->assertSame('returned', $apiApp['status']);
        $this->assertTrue($apiApp['is_returned']);
        $this->assertTrue($apiApp['is_archived']);
        $this->assertFalse($apiApp['is_finalized']);
        $this->assertFalse($apiApp['contract_unlocked']);

        \App\Models\MedicalLog::create([
            'pet_id' => $pet->id,
            'date' => now()->subDays(10)->toDateString(),
            'category' => 'vaccination',
            'vaccine_name' => 'Rabies Vaccine',
            'next_due_date' => now()->addDays(5)->toDateString(),
            'administered_by' => 'CAWS Vet',
            'created_by' => $admin->id,
        ]);

        $reminders = $this->actingAs($data['adopter'], 'sanctum')->getJson('/api/vaccine-reminders');
        $reminders->assertOk();
        $this->assertEmpty($reminders->json('data'));
    }

    public function test_staff_reclaim_sanction_caps_at_restricted_and_prevents_double_reclaim(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'name' => 'Staff Mark', 'email_verified_at' => now()]);
        $data = $this->createFinalizedAdoption($staff);

        $first = $this->actingAs($staff)->post(
            route('adopters.home-visit-reclaim', $data['application']->id),
            [
                'action_type' => 'reclaim',
                'home_visit_date' => '2026-12-08',
                'home_visit_condition' => 'neglect_observed',
                'notes' => 'Improper care observed during inspection.',
                'adopter_sanction' => 'blacklisted',
            ]
        );

        $first->assertRedirect();
        $first->assertSessionHas('success');
        $this->assertSame('restricted', $data['profile']->fresh()->status);

        // Attempting to reclaim an already returned record is rejected cleanly
        $second = $this->actingAs($staff)->post(
            route('adopters.home-visit-reclaim', $data['application']->id),
            [
                'action_type' => 'reclaim',
                'home_visit_date' => '2026-12-08',
                'home_visit_condition' => 'neglect_observed',
                'notes' => 'Duplicate attempt.',
            ]
        );

        $second->assertRedirect();
        $second->assertSessionHasErrors('home_visit');
    }

    public function test_voluntary_no_sanction_reclaim_is_rejected_and_neglect_visit_notice_works(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin Jane', 'email_verified_at' => now()]);
        $data = $this->createFinalizedAdoption($admin);

        // No-sanction / voluntary surrender option must be rejected
        $rejected = $this->actingAs($admin)->post(
            route('adopters.home-visit-reclaim', $data['application']->id),
            [
                'action_type' => 'reclaim',
                'home_visit_date' => '2026-12-08',
                'home_visit_condition' => 'neglect_observed',
                'notes' => 'Attempt without sanction.',
                'adopter_sanction' => 'none',
            ]
        );
        $rejected->assertSessionHasErrors('adopter_sanction');
        $this->assertSame('approved', $data['application']->fresh()->status);

        // Logging neglect_observed before reclaim succeeds cleanly
        $neglectVisit = $this->actingAs($admin)->post(
            route('adopters.home-visit-reclaim', $data['application']->id),
            [
                'action_type' => 'log_visit',
                'home_visit_date' => '2026-12-08',
                'home_visit_condition' => 'neglect_observed',
                'notes' => 'Unclean enclosure observed during home inspection.',
            ]
        );
        $neglectVisit->assertRedirect();
        $neglectVisit->assertSessionHas('success');
        $this->assertSame('neglect_observed', $data['application']->fresh()->home_visit_condition);
    }
}
