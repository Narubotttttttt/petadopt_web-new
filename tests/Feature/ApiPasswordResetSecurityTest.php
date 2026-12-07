<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ApiPasswordResetSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_requires_otp_and_rejects_unverified_requests(): void
    {
        $adopter = User::factory()->create([
            'role'     => 'adopter',
            'password' => Hash::make('original123'),
        ]);

        $response = $this->postJson('/api/auth/reset-password', [
            'email'                 => $adopter->email,
            'password'              => 'hijacked123',
            'password_confirmation' => 'hijacked123',
        ]);

        $response->assertStatus(422);
        $this->assertTrue(Hash::check('original123', $adopter->fresh()->password));
    }

    public function test_admin_and_staff_cannot_reset_password_via_mobile_api(): void
    {
        $admin = User::factory()->create([
            'role'     => 'admin',
            'password' => Hash::make('adminsecret1'),
        ]);
        $staff = User::factory()->create([
            'role'     => 'staff',
            'password' => Hash::make('staffsecret1'),
        ]);

        $this->postJson('/api/auth/send-reset-otp', ['email' => $admin->email])
            ->assertStatus(403);
        $this->postJson('/api/auth/send-reset-otp', ['email' => $staff->email])
            ->assertStatus(403);

        Cache::put('password_reset_otp_' . strtolower($admin->email), '123456', now()->addMinutes(10));

        $this->postJson('/api/auth/reset-password', [
            'email'                 => $admin->email,
            'otp'                   => '123456',
            'password'              => 'hackedpass1',
            'password_confirmation' => 'hackedpass1',
        ])->assertStatus(403);

        $this->assertTrue(Hash::check('adminsecret1', $admin->fresh()->password));
    }

    public function test_adopter_can_reset_password_with_valid_email_otp(): void
    {
        Mail::fake();

        $adopter = User::factory()->create([
            'role'     => 'adopter',
            'password' => Hash::make('oldpass123'),
        ]);
        $adopter->createToken('mobile-app');

        $this->postJson('/api/auth/send-reset-otp', ['email' => $adopter->email])
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $code = Cache::get('password_reset_otp_' . strtolower($adopter->email));
        $this->assertNotEmpty($code);

        $this->postJson('/api/auth/reset-password', [
            'email'                 => $adopter->email,
            'otp'                   => '000000',
            'password'              => 'newpass123',
            'password_confirmation' => 'newpass123',
        ])->assertStatus(422);

        $this->postJson('/api/auth/reset-password', [
            'email'                 => $adopter->email,
            'otp'                   => $code,
            'password'              => 'newpass123',
            'password_confirmation' => 'newpass123',
        ])->assertStatus(200)->assertJson(['success' => true]);

        $this->assertTrue(Hash::check('newpass123', $adopter->fresh()->password));
        $this->assertNull(Cache::get('password_reset_otp_' . strtolower($adopter->email)));
        $this->assertSame(0, $adopter->tokens()->count());
    }

    public function test_pet_api_rejects_malformed_array_query_parameters_gracefully(): void
    {
        $this->getJson('/api/pets?search[]=x')->assertStatus(422);
        $this->getJson('/api/pets?type[]=dog')->assertStatus(422);
        $this->getJson('/api/pets/1.5')->assertStatus(404);
    }
}
