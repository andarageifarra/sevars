<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ForgotPasswordRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\PasswordBroker as PasswordBrokerContract;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class PasswordResetController extends Controller
{
    public function sendResetLink(ForgotPasswordRequest $request): JsonResponse
    {
        $status = Password::sendResetLink($request->safe()->only('email'));
        if (in_array($status, [
            PasswordBrokerContract::RESET_LINK_SENT,
            PasswordBrokerContract::RESET_THROTTLED,
            PasswordBrokerContract::INVALID_USER,
        ], true)) {
            return response()->json([
                'message' => 'Jika alamat email terdaftar, tautan reset password akan dikirim.',
            ]);
        }

        return response()->json(['message' => 'Permintaan reset password tidak dapat diproses.'], 500);
    }

    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        $status = Password::reset(
            $request->safe()->only('email', 'token', 'password', 'password_confirmation'),
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();
                $user->tokens()->delete();

                event(new PasswordReset($user));
            },
        );

        if ($status !== PasswordBrokerContract::PASSWORD_RESET) {
            return response()->json([
                'message' => 'Token reset tidak valid atau sudah kedaluwarsa. Minta tautan reset yang baru.',
            ], 422);
        }

        return response()->json([
            'message' => 'Password berhasil diperbarui. Silakan masuk dengan password baru.',
        ]);
    }
}
