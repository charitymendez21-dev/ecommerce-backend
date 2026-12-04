<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_requires_unique_email_and_password_to_change_email(): void
    {
        $user = User::factory()->create([
            'email' => 'profile@example.test',
            'email_verified_at' => now(),
        ]);
        User::factory()->create(['email' => 'taken@example.test']);

        $this->actingAs($user)->putJson('/api/profile', [
            'first_name' => 'Profile',
            'last_name' => 'Owner',
            'email' => 'taken@example.test',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->putJson('/api/profile', [
            'first_name' => 'Profile',
            'last_name' => 'Owner',
            'email' => 'new-profile@example.test',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->putJson('/api/profile', [
            'first_name' => 'Profile',
            'last_name' => 'Owner',
            'email' => 'new-profile@example.test',
            'current_password' => 'password',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Profile Owner')
            ->assertJsonPath('data.email', 'new-profile@example.test');
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_avatar_upload_replaces_the_old_public_file(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['avatar_path' => 'avatars/old.png']);
        Storage::disk('public')->put('avatars/old.png', 'old avatar');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a0xkAAAAASUVORK5CYII=');

        $this->actingAs($user)
            ->postJson('/api/profile/avatar', [
                'avatar' => UploadedFile::fake()->createWithContent('avatar.png', $png),
            ])
            ->assertOk()
            ->assertJsonPath('data.avatar_url', fn (string $url): bool => str_contains($url, '/storage/avatars/'));

        $newPath = $user->fresh()->avatar_path;
        $this->assertNotSame('avatars/old.png', $newPath);
        Storage::disk('public')->assertMissing('avatars/old.png');
        Storage::disk('public')->assertExists($newPath);
    }

    public function test_avatar_upload_requires_an_image_and_rejects_invalid_type(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/profile/avatar', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');

        $this->post('/api/profile/avatar', [
            'avatar' => UploadedFile::fake()->create('avatar.txt', 10, 'text/plain'),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');
    }

    public function test_password_change_checks_current_password_and_updates_the_hash(): void
    {
        $user = User::factory()->create(['password' => 'CurrentPass123!']);

        $this->actingAs($user)
            ->putJson('/api/profile/password', [
                'current_password' => 'wrong-password',
                'password' => 'NewPassword123!',
                'password_confirmation' => 'NewPassword123!',
            ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->putJson('/api/profile/password', [
            'current_password' => 'CurrentPass123!',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertOk();

        $this->assertTrue(Hash::check('NewPassword123!', $user->fresh()->password));
    }

    public function test_forgot_password_is_generic_for_existing_and_unknown_emails(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'reset@example.test']);
        $known = $this->postJson('/api/forgot-password', ['email' => $user->email])->assertOk();
        $unknown = $this->postJson('/api/forgot-password', ['email' => 'missing@example.test'])->assertOk();

        $this->assertSame($known->json('message'), $unknown->json('message'));
        $this->assertSame(
            'If an account exists for that email, a reset link has been sent.',
            $known->json('message'),
        );
    }

    public function test_password_reset_rejects_an_invalid_token(): void
    {
        $user = User::factory()->create(['email' => 'reset-token@example.test']);

        $this->postJson('/api/reset-password', [
            'email' => $user->email,
            'token' => Password::createToken($user),
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertOk();

        $this->postJson('/api/reset-password', [
            'email' => $user->email,
            'token' => 'invalid-reset-token',
            'password' => 'OtherPassword123!',
            'password_confirmation' => 'OtherPassword123!',
        ])->assertUnprocessable();
    }
}
