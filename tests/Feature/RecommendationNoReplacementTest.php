<?php

namespace Tests\Feature;

use App\Models\AdopterCompatibilityProfile;
use App\Models\AdoptionApplication;
use App\Models\Pet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class RecommendationNoReplacementTest extends TestCase
{
    use RefreshDatabase;

    public function test_requesting_one_recommended_pet_removes_it_without_backfilling_a_replacement(): void
    {
        $adopter = User::factory()->create(['role' => 'adopter']);

        $pet1 = Pet::create(['name' => 'Pet 1', 'type' => 'dog', 'status' => 'available']);
        $pet2 = Pet::create(['name' => 'Pet 2', 'type' => 'dog', 'status' => 'available']);
        $pet3 = Pet::create(['name' => 'Pet 3', 'type' => 'dog', 'status' => 'available']);
        $pet4 = Pet::create(['name' => 'Pet 4', 'type' => 'dog', 'status' => 'available']);

        $profile = AdopterCompatibilityProfile::create([
            'user_id'                    => $adopter->id,
            'preferred_species'          => 'dog',
            'living_environment'         => 'house_with_yard',
            'has_yard'                   => true,
            'yard_type'                  => 'fenced',
            'activity_level'             => 'moderate',
            'pet_experience'             => 'first_time',
            'has_children'               => false,
            'has_other_pets'             => false,
            'hours_alone'                => '4_7',
            'special_care_capacity'      => false,
            'revision_count'             => 0,
            'locked_recommended_pet_ids' => [$pet1->id, $pet2->id, $pet3->id],
        ]);

        Cache::put("recommendations_user_{$adopter->id}", [
            'success' => true,
            'all_high_matches' => [
                ['id' => $pet1->id, 'pet_id' => $pet1->id, 'name' => 'Pet 1', 'match_percentage' => 92.0],
                ['id' => $pet2->id, 'pet_id' => $pet2->id, 'name' => 'Pet 2', 'match_percentage' => 89.0],
                ['id' => $pet3->id, 'pet_id' => $pet3->id, 'name' => 'Pet 3', 'match_percentage' => 86.0],
            ],
            'recommendations' => [
                ['id' => $pet1->id, 'pet_id' => $pet1->id, 'name' => 'Pet 1', 'match_percentage' => 92.0],
                ['id' => $pet2->id, 'pet_id' => $pet2->id, 'name' => 'Pet 2', 'match_percentage' => 89.0],
                ['id' => $pet3->id, 'pet_id' => $pet3->id, 'name' => 'Pet 3', 'match_percentage' => 86.0],
            ],
            'comparative_analysis' => [
                'summary' => 'Comparison summary.',
                'verdict' => 'Comparison verdict.',
            ],
        ], now()->addHours(2));

        // Submit adoption request for Pet 1
        AdoptionApplication::create([
            'pet_id'          => $pet1->id,
            'applicant_name'  => $adopter->name,
            'applicant_email' => $adopter->email,
            'applicant_phone' => '09123456789',
            'status'          => 'pending',
        ]);

        // Cached response must return only the remaining 2 pets (Pet 2 and Pet 3), never Pet 4
        $res = $this->actingAs($adopter, 'sanctum')->postJson('/api/recommendations/match', []);
        $res->assertStatus(200)
            ->assertJson(['success' => true, 'count' => 2]);

        $returnedIds = collect($res->json('recommendations'))->pluck('id')->all();
        $this->assertSame([$pet2->id, $pet3->id], $returnedIds);
        $this->assertNotContains($pet4->id, $returnedIds);
        $this->assertSame([$pet1->id, $pet2->id, $pet3->id], $profile->fresh()->locked_recommended_pet_ids);
    }
}
