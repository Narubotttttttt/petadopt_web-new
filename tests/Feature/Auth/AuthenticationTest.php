<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    public function test_login_page_shows_demo_access_and_seeded_evaluator_accounts_authenticate(): void
    {
        $this->seed(\Database\Seeders\DemoUserSeeder::class);

        $loginPage = $this->get('/login');
        $loginPage->assertStatus(200);
        $loginPage->assertSeeText('Sign in');
        $loginPage->assertSeeText('Demo access');
        $loginPage->assertSeeText('Adopter');
        $loginPage->assertSeeText('Adopter accounts are tested on the CAWS PetAdopt Mobile App');
        $loginPage->assertSee('demo-role-adopter', false);
        $loginPage->assertSee('demo.admin@caws.demo', false);
        $loginPage->assertSee('demo.staff@caws.demo', false);
        $loginPage->assertSee('demo.adopter@caws.demo', false);

        // Demo admin authenticates into web dashboard
        $adminLogin = $this->post('/login', [
            'email' => 'demo.admin@caws.demo',
            'password' => \Database\Seeders\DemoUserSeeder::DEMO_PASSWORD,
        ]);
        $this->assertAuthenticated();
        $adminLogin->assertRedirect(route('dashboard', absolute: false));

        $this->post('/logout');
        $this->assertGuest();

        $this->assertSame('DA', User::where('email', 'demo.admin@caws.demo')->firstOrFail()->initials);
        $this->assertSame('DS', User::where('email', 'demo.staff@caws.demo')->firstOrFail()->initials);
        $this->assertSame('DA', User::where('email', 'demo.adopter@caws.demo')->firstOrFail()->initials);

        // Demo staff authenticates into web dashboard
        $staffLogin = $this->post('/login', [
            'email' => 'demo.staff@caws.demo',
            'password' => \Database\Seeders\DemoUserSeeder::DEMO_PASSWORD,
        ]);
        $this->assertAuthenticated();
        $staffLogin->assertRedirect(route('dashboard', absolute: false));
    }
}
