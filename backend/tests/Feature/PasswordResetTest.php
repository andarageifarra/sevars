<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        config(['app.frontend_url' => 'https://sevars.test']);
        Notification::fake();
    }

    public function test_reset_link_is_sent_to_registered_gmail_with_frontend_url(): void
    {
        $user = User::factory()->create(['email' => 'staff@gmail.com']);

        $this->postJson('/api/v1/password/forgot', ['email' => $user->email])
            ->assertOk()
            ->assertJsonPath('message', 'Jika alamat email terdaftar, tautan reset password akan dikirim.');

        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use ($user): bool {
            $mail = $notification->toMail($user);

            return str_starts_with($mail->actionUrl, 'https://sevars.test/reset-password?')
                && str_contains($mail->actionUrl, 'email=staff%40gmail.com')
                && str_contains($mail->actionUrl, 'token='.$notification->token);
        });

        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_unknown_email_gets_same_response_without_sending_notification(): void
    {
        $response = $this->postJson('/api/v1/password/forgot', ['email' => 'unknown@gmail.com'])
            ->assertOk();

        $this->assertSame(
            'Jika alamat email terdaftar, tautan reset password akan dikirim.',
            $response->json('message'),
        );
        Notification::assertNothingSent();
    }

    public function test_forgot_password_rejects_non_gmail_addresses(): void
    {
        $this->postJson('/api/v1/password/forgot', ['email' => 'user@example.com'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_reset_changes_password_revokes_tokens_and_consumes_reset_token(): void
    {
        $user = User::factory()->create(['email' => 'staff@gmail.com']);
        $personalAccessToken = $user->createToken('existing-session')->accessToken;

        $this->postJson('/api/v1/password/forgot', ['email' => $user->email])->assertOk();
        $token = null;
        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });
        $this->assertNotNull($token);

        $this->postJson('/api/v1/password/reset', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertOk();

        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $personalAccessToken->id]);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);

        $this->postJson('/api/v1/password/reset', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'another-password-123',
            'password_confirmation' => 'another-password-123',
        ])->assertUnprocessable();
    }

    public function test_reset_rejects_mismatched_confirmation_and_expired_token(): void
    {
        $user = User::factory()->create(['email' => 'staff@gmail.com']);
        $this->postJson('/api/v1/password/forgot', ['email' => $user->email])->assertOk();
        $token = null;
        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });
        $this->assertNotNull($token);

        $this->postJson('/api/v1/password/reset', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'new-password-123',
            'password_confirmation' => 'different-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->travel(21)->minutes();
        $this->postJson('/api/v1/password/reset', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertUnprocessable()->assertJsonPath('message', 'Token reset tidak valid atau sudah kedaluwarsa. Minta tautan reset yang baru.');
    }
}
