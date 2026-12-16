<?php

namespace Tests\Feature;

use App\Models\AdoptionApplication;
use App\Models\Pet;
use App\Models\User;
use App\Services\AdminNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_fetch_notifications(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Max',
            'type' => 'dog',
            'status' => 'available',
        ]);

        AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'John Doe',
            'applicant_email' => 'john@example.com',
            'status' => 'pending',
        ]);

        AdminNotificationService::clearCache();

        $response = $this->actingAs($staff)->get(route('admin.notifications.index'));

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'notifications',
            'unread_count',
            'counts' => ['all', 'checkins', 'overdue', 'requests']
        ]);
        $this->assertGreaterThanOrEqual(1, $response->json('unread_count'));
    }

    public function test_staff_can_mark_all_notifications_as_read(): void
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

        AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Alice Smith',
            'applicant_email' => 'alice@example.com',
            'status' => 'pending',
        ]);

        AdminNotificationService::clearCache();

        // Check before
        $initial = $this->actingAs($staff)->get(route('admin.notifications.index'));
        $this->assertGreaterThanOrEqual(1, $initial->json('unread_count'));

        // Mark all read
        $markResponse = $this->actingAs($staff)->post(route('admin.notifications.markAllRead'));
        $markResponse->assertStatus(200);
        $markResponse->assertJson(['success' => true, 'unread_count' => 0]);

        // Verify unread count is 0
        $after = $this->actingAs($staff)->get(route('admin.notifications.index'));
        $after->assertStatus(200);
        $this->assertEquals(0, $after->json('unread_count'));
    }

    public function test_pet_passing_generates_notification_for_staff(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);

        $adopter = User::factory()->create([
            'role' => 'adopter',
            'name' => 'Elena Cruz',
            'email' => 'elena.cruz@example.com',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Snowy',
            'type' => 'cat',
            'status' => 'deceased',
        ]);

        \App\Models\PetHealthUpdate::create([
            'pet_id' => $pet->id,
            'user_id' => $adopter->id,
            'photo_path' => 'pet-updates/snowy.jpg',
            'health_status' => 'deceased',
            'notes' => 'Snowy passed away peacefully at home.',
            'check_in_date' => now()->toDateString(),
            'status' => 'memorial_recorded',
            'review_decision' => 'pending',
        ]);

        AdminNotificationService::clearCache();

        $response = $this->actingAs($staff)->get(route('admin.notifications.index'));
        $response->assertStatus(200);

        $notifications = collect($response->json('notifications'));
        $dedicationNotif = $notifications->firstWhere('type', 'pet_dedication_pending');

        $this->assertNotNull($dedicationNotif);
        $this->assertEquals('danger', $dedicationNotif['severity']);
        $this->assertStringContainsString('tab=pet_dedications', $dedicationNotif['action_url']);
        $this->assertEquals(1, AdminNotificationService::getPendingDedicationsCount());
    }

    public function test_mobile_adoption_submission_immediately_clears_cache_and_notifies_admin_and_staff_bell(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $staff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $adopter = User::factory()->create([
            'role' => 'adopter',
            'name' => 'Demo Adopter',
            'email' => 'mobile.adopter@example.com',
            'email_verified_at' => now(),
        ]);

        $pet = Pet::create([
            'name' => 'Mochi',
            'type' => 'cat',
            'status' => 'available',
        ]);

        // Warm notification cache BEFORE submission to verify cache invalidation works automatically
        $before = $this->actingAs($admin)->get(route('admin.notifications.index'));
        $before->assertStatus(200);
        $this->assertSame(0, $before->json('counts.requests'));

        // Submit adoption application via mobile API without manually clearing cache
        $submitResp = $this->actingAs($adopter, 'sanctum')->postJson('/api/adoption-applications', [
            'pet_id' => $pet->id,
            'full_name' => 'Demo Adopter',
            'email' => 'mobile.adopter@example.com',
            'phone' => '09170001234',
            'address' => 'Cagayan de Oro City',
            'reason' => 'Looking for an indoor cat companion.',
        ]);
        $submitResp->assertStatus(201);

        // Admin immediately sees the new adoption request in the notification bell
        $adminNotifs = $this->actingAs($admin)->get(route('admin.notifications.index'));
        $adminNotifs->assertStatus(200);
        $this->assertSame(1, $adminNotifs->json('counts.requests'));
        $this->assertGreaterThanOrEqual(1, $adminNotifs->json('unread_count'));

        $adminReq = collect($adminNotifs->json('notifications'))->firstWhere('type', 'application_pending');
        $this->assertNotNull($adminReq);
        $this->assertSame('request', $adminReq['category']);
        $this->assertStringContainsString('Mochi', $adminReq['message']);

        // Staff also sees it in the notification bell
        $staffNotifs = $this->actingAs($staff)->get(route('admin.notifications.index'));
        $staffNotifs->assertStatus(200);
        $this->assertSame(1, $staffNotifs->json('counts.requests'));
        $this->assertGreaterThanOrEqual(1, $staffNotifs->json('unread_count'));
    }

    public function test_requests_tab_includes_recent_processed_adoption_requests_and_keeps_pet_passing_under_updates(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $adopter = User::factory()->create(['role' => 'adopter', 'email_verified_at' => now()]);
        $pet = Pet::create(['name' => 'Kobe', 'type' => 'dog', 'status' => 'adopted']);
        $petDeceased = Pet::create(['name' => 'Joju', 'type' => 'dog', 'status' => 'deceased']);

        AdoptionApplication::create([
            'pet_id' => $pet->id,
            'applicant_name' => 'Test Account',
            'applicant_email' => 'test.acc@example.com',
            'status' => 'approved',
        ]);

        \App\Models\PetHealthUpdate::create([
            'pet_id' => $petDeceased->id,
            'user_id' => $adopter->id,
            'photo_path' => 'pet-updates/joju.jpg',
            'health_status' => 'deceased',
            'notes' => 'Passed away.',
            'check_in_date' => now()->toDateString(),
            'status' => 'memorial_recorded',
            'review_decision' => 'investigation_pending',
        ]);

        AdminNotificationService::clearCache();

        $res = $this->actingAs($admin)->get(route('admin.notifications.index'));
        $res->assertStatus(200);
        $this->assertSame(1, $res->json('counts.requests'));
        $this->assertSame(1, $res->json('unread_count'));

        $reqItem = collect($res->json('notifications'))->firstWhere('category', 'request');
        $this->assertNotNull($reqItem);
        $this->assertSame('Test Account', $reqItem['adopter_name']);
        $this->assertTrue($reqItem['is_read']);

        $dedicationItem = collect($res->json('notifications'))->firstWhere('type', 'pet_dedication_pending');
        $this->assertNotNull($dedicationItem);
        $this->assertSame('checkin', $dedicationItem['category']);
        $this->assertFalse($dedicationItem['is_read']);
    }
}
