<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sanctum.stateful' => ['localhost:5173', 'localhost']]);
    }

    public function test_customer_can_register_and_receives_a_safe_user_resource(): void
    {
        $response = $this->postFromSpa('/api/register', [
            'name' => 'Taylor Customer',
            'email' => 'taylor@example.com',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'role' => 'admin',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.name', 'Taylor Customer')
            ->assertJsonPath('data.role', 'customer')
            ->assertJsonMissingPath('data.password');

        $this->assertDatabaseHas('users', [
            'email' => 'taylor@example.com',
            'role' => 'customer',
        ]);
        $this->assertAuthenticatedAs(User::where('email', 'taylor@example.com')->first(), 'web');
        $this->getFromSpa('/api/session')
            ->assertOk()
            ->assertJsonPath('data.email', 'taylor@example.com');
    }

    public function test_newly_registered_account_can_log_in_again_with_its_persisted_password(): void
    {
        $this->postFromSpa('/api/register', [
            'name' => 'Taylor Customer',
            'email' => 'taylor@example.com',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ])->assertCreated();

        $user = User::where('email', 'taylor@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('StrongPass123!', $user->password));
        $this->assertNotSame('StrongPass123!', $user->password);

        $this->postFromSpa('/api/logout')->assertNoContent();
        $this->postFromSpa('/api/login', [
            'email' => 'taylor@example.com',
            'password' => 'StrongPass123!',
        ])->assertOk()->assertJsonPath('data.id', $user->id);

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_user_can_login_with_remember_me_and_logout(): void
    {
        $user = User::factory()->create([
            'email' => 'customer@example.com',
            'password' => 'StrongPass123!',
        ]);

        $this->postFromSpa('/api/login', [
            'email' => $user->email,
            'password' => 'StrongPass123!',
            'remember' => true,
        ])->assertOk()->assertJsonPath('data.id', $user->id);

        $this->assertAuthenticatedAs($user, 'web');

        $this->postFromSpa('/api/logout')->assertNoContent();

        $this->assertGuest('web');
    }

    public function test_guest_cannot_access_the_current_user_endpoint(): void
    {
        $this->getJson('/api/user')->assertUnauthorized();
    }

    public function test_guest_session_check_returns_null_without_an_authentication_error(): void
    {
        $this->getFromSpa('/api/session')
            ->assertOk()
            ->assertExactJson(['data' => null]);
    }

    public function test_admin_seeder_creates_an_admin_from_configured_credentials(): void
    {
        config([
            'app.admin.name' => 'Store Admin',
            'app.admin.email' => 'admin@example.com',
            'app.admin.password' => 'StrongAdminPass123!',
        ]);

        $this->seed(AdminUserSeeder::class);

        $this->assertDatabaseHas('users', [
            'name' => 'Store Admin',
            'email' => 'admin@example.com',
            'role' => 'admin',
        ]);

        $this->postFromSpa('/api/login', [
            'email' => 'admin@example.com',
            'password' => 'StrongAdminPass123!',
        ])->assertOk()->assertJsonPath('data.role', 'admin');
    }

    public function test_customer_can_request_and_complete_a_password_reset(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'customer@example.com']);

        $this->postFromSpa('/api/forgot-password', ['email' => $user->email])
            ->assertOk()
            ->assertJsonStructure(['message']);

        $token = null;
        Notification::assertSentTo(
            $user,
            ResetPassword::class,
            function (ResetPassword $notification) use (&$token): bool {
                $token = $notification->token;

                return true;
            },
        );

        $this->postFromSpa('/api/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'NewStrongPass123!',
            'password_confirmation' => 'NewStrongPass123!',
        ])->assertOk();

        $this->assertTrue(Hash::check('NewStrongPass123!', $user->fresh()->password));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function postFromSpa(string $uri, array $data = []): TestResponse
    {
        return $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/',
        ])->postJson($uri, $data);
    }

    private function getFromSpa(string $uri): TestResponse
    {
        return $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/',
        ])->getJson($uri);
    }
}
