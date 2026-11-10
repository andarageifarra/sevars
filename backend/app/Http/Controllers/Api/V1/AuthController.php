<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\Role;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * Public self-registration (Staf TU only).
     * New accounts are pending until an admin approves them.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $role = Role::where('slug', $request->input('role', Role::STAF_TU))->firstOrFail();

        $user = User::create([
            'name' => $request->string('name')->toString(),
            'email' => $request->string('email')->toString(),
            'password' => $request->string('password')->toString(),
            'role_id' => $role->id,
            'nip' => $request->input('nip'),
            'position' => $request->input('position'),
            'phone' => $request->input('phone'),
            'status' => User::STATUS_PENDING,
        ]);
        if ($request->hasFile('signature_image')) {
            $user->forceFill([
                'signature_image_path' => $request->file('signature_image')->store('signature-images', 'public'),
            ])->save();
        }

        $user->load('role');

        ActivityLogger::log('auth.register', $user, "Pendaftaran akun {$user->email} (menunggu persetujuan).", $user);
        NotificationService::sendToRole(
            Role::ADMIN,
            'user.registered',
            'Pengguna baru',
            "Pendaftaran {$user->name} menunggu persetujuan.",
            $user,
        );

        return response()->json([
            'message' => 'Registration received. Your account can be used after an administrator approves it.',
            'data' => new UserResource($user),
        ], 201);
    }

    /**
     * Email + password login. Only active accounts receive a token.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->string('email')->toString())->first();

        if ($user === null || ! Hash::check($request->string('password')->toString(), $user->password)) {
            return response()->json([
                'message' => 'Invalid credentials.',
            ], 401);
        }

        if (! $user->isActive()) {
            return response()->json([
                'message' => $this->inactiveMessage($user),
                'data' => ['status' => $user->status],
            ], 403);
        }

        $user->load('role');
        $token = $user->createToken('sevars-token')->plainTextToken;

        ActivityLogger::log('auth.login', $user, "Masuk: {$user->email}.", $user);

        return response()->json([
            'message' => 'Login successful.',
            'data' => [
                'user' => new UserResource($user),
                'token' => $token,
                'token_type' => 'Bearer',
            ],
        ]);
    }

    /**
     * Revoke the token used for this request.
     */
    public function logout(Request $request): JsonResponse
    {
        ActivityLogger::log('auth.logout', $request->user(), "Keluar: {$request->user()->email}.");
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Logout successful.',
        ]);
    }

    /**
     * Revoke all tokens of the authenticated user (all devices).
     */
    public function logoutAll(Request $request): JsonResponse
    {
        $request->user()->tokens()->delete();

        return response()->json([
            'message' => 'Logged out from all devices.',
        ]);
    }

    /**
     * Current authenticated user.
     */
    public function me(Request $request): JsonResponse
    {
        $request->user()->load('role');

        return response()->json([
            'data' => new UserResource($request->user()),
        ]);
    }

    private function inactiveMessage(User $user): string
    {
        return match ($user->status) {
            User::STATUS_PENDING => 'Account is pending approval. It can be used after an administrator approves it.',
            User::STATUS_SUSPENDED => 'Account has been suspended. Please contact an administrator.',
            User::STATUS_REJECTED => 'Account registration was rejected. Please contact an administrator.',
            default => 'Account is not active.',
        };
    }
}
