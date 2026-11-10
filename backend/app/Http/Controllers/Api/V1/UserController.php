<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class UserController extends Controller
{
    public function profilePhoto(string $filename): BinaryFileResponse
    {
        $path = 'profile-photos/'.$filename;
        $disk = Storage::disk('public');

        abort_unless($disk->exists($path), 404);

        return response()->file($disk->path($path));
    }

    public function signatureImage(string $filename): BinaryFileResponse
    {
        $path = 'signature-images/'.$filename;
        $disk = Storage::disk('public');

        abort_unless($disk->exists($path), 404);

        return response()->file($disk->path($path));
    }

    /**
     * Active accounts eligible as disposition recipients.
     * Any authenticated user may list them (id + name only);
     * assignment authorization stays in DispositionPolicy.
     */
    public function recipients(): JsonResponse
    {
        $users = User::with('role')
            ->where('status', User::STATUS_ACTIVE)
            ->orderBy('name')
            ->limit(200)
            ->get(['id', 'name', 'position', 'role_id']);

        return response()->json([
            'data' => $users->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'position' => $user->position,
                'role' => $user->role?->slug,
                'role_name' => $user->role?->name,
            ]),
        ]);
    }

    /**
     * Paginated user registry with optional status filter and search.
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $query = User::with('role')->orderByDesc('id');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('search')) {
            $search = '%'.$request->string('search')->toString().'%';
            $query->where(fn ($q) => $q->where('name', 'like', $search)->orWhere('email', 'like', $search));
        }

        return UserResource::collection($query->paginate(15))->response();
    }

    /**
     * Admin creates an account directly. Active immediately.
     */
    public function store(StoreUserRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = User::create([
            ...collect($validated)->except('signature_image')->all(),
            'status' => $request->input('status', User::STATUS_ACTIVE),
        ]);
        if ($request->hasFile('signature_image')) {
            $user->forceFill([
                'signature_image_path' => $request->file('signature_image')->store('signature-images', 'public'),
            ])->save();
        }

        // Approval metadata is system-managed, never mass-assigned.
        $user->forceFill([
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ])->save();

        $user->load('role');

        ActivityLogger::log('users.create', $user, "Akun {$user->email} dibuat oleh admin.");

        return response()->json([
            'message' => 'User created.',
            'data' => new UserResource($user),
        ], 201);
    }

    public function show(User $user): JsonResponse
    {
        Gate::authorize('view', $user);
        $user->load('role');

        return response()->json([
            'data' => new UserResource($user),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        $user->update($request->validated());

        // Status changes via the generic endpoint must behave like the
        // dedicated suspend/reject endpoints: revoke sessions immediately.
        if ($user->wasChanged('status') && in_array($user->status, [User::STATUS_SUSPENDED, User::STATUS_REJECTED], true)) {
            $user->tokens()->delete();
        }

        $user->load('role');

        ActivityLogger::log('users.update', $user, "Akun {$user->email} diperbarui.");

        return response()->json([
            'message' => 'User updated.',
            'data' => new UserResource($user),
        ]);
    }

    public function uploadProfilePhoto(Request $request, User $user): JsonResponse
    {
        Gate::authorize('update', $user);
        $validated = $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ]);

        if ($user->profile_photo_path) {
            Storage::disk('public')->delete($user->profile_photo_path);
        }

        $user->profile_photo_path = $validated['photo']->store('profile-photos', 'public');
        $user->save();
        $user->load('role');

        return response()->json([
            'message' => 'Foto profil diperbarui.',
            'data' => new UserResource($user),
        ]);
    }

    public function uploadSignature(Request $request, User $user): JsonResponse
    {
        Gate::authorize('update', $user);
        $validated = $request->validate([
            'signature_data' => ['required', 'string', 'max:1400000', 'regex:/^data:image\/png;base64,[A-Za-z0-9+\/]+={0,2}$/'],
        ]);

        $prefix = 'data:image/png;base64,';
        $imageBytes = base64_decode(substr($validated['signature_data'], strlen($prefix)), true);
        $isPng = $imageBytes !== false
            && strlen($imageBytes) >= 24
            && substr($imageBytes, 0, 8) === "\x89PNG\r\n\x1a\n"
            && substr($imageBytes, 12, 4) === 'IHDR';
        if (! $isPng || strlen($imageBytes) > 1024 * 1024) {
            return response()->json([
                'message' => 'Gambar tanda tangan tidak valid.',
                'errors' => ['signature_data' => ['Gunakan gambar PNG valid berukuran maksimal 1 MB.']],
            ], 422);
        }

        if ($user->signature_image_path !== null) {
            Storage::disk('public')->delete($user->signature_image_path);
        }
        $user->forceFill([
            'signature_image_data' => $validated['signature_data'],
            'signature_image_path' => null,
        ])->save();
        $user->load('role');

        return response()->json([
            'message' => 'Tanda tangan digital disimpan pada profil.',
            'data' => new UserResource($user),
        ]);
    }

    public function deleteProfilePhoto(Request $request, User $user): JsonResponse
    {
        Gate::authorize('update', $user);
        if ($user->profile_photo_path) {
            Storage::disk('public')->delete($user->profile_photo_path);
            $user->profile_photo_path = null;
            $user->save();
        }

        $user->load('role');

        return response()->json([
            'message' => 'Foto profil dihapus.',
            'data' => new UserResource($user),
        ]);
    }

    public function destroy(User $user): JsonResponse
    {
        Gate::authorize('delete', $user);
        ActivityLogger::log('users.delete', $user, "Akun {$user->email} dihapus.");
        $user->tokens()->delete();
        $user->delete();

        return response()->json([
            'message' => 'User deleted.',
        ]);
    }

    public function approve(Request $request, User $user): JsonResponse
    {
        Gate::authorize('approve', $user);

        // Approval metadata is system-managed, never mass-assigned.
        $user->forceFill([
            'status' => User::STATUS_ACTIVE,
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ])->save();
        $user->load('role');

        ActivityLogger::log('users.approve', $user, "Akun {$user->email} disetujui.");
        NotificationService::sendToUser($user, 'user.approved', 'Akun disetujui', 'Akun Anda sudah aktif dan dapat digunakan.');

        return response()->json([
            'message' => 'User approved.',
            'data' => new UserResource($user),
        ]);
    }

    public function reject(User $user): JsonResponse
    {
        Gate::authorize('reject', $user);
        $user->update(['status' => User::STATUS_REJECTED]);
        $user->tokens()->delete();
        $user->load('role');

        ActivityLogger::log('users.reject', $user, "Pendaftaran {$user->email} ditolak.");
        NotificationService::sendToUser($user, 'user.rejected', 'Pendaftaran ditolak', 'Pendaftaran akun Anda ditolak.');

        return response()->json([
            'message' => 'User rejected.',
            'data' => new UserResource($user),
        ]);
    }

    public function suspend(User $user): JsonResponse
    {
        Gate::authorize('suspend', $user);
        $user->update(['status' => User::STATUS_SUSPENDED]);
        $user->tokens()->delete();
        $user->load('role');

        ActivityLogger::log('users.suspend', $user, "Akun {$user->email} ditangguhkan.");

        return response()->json([
            'message' => 'User suspended and sessions revoked.',
            'data' => new UserResource($user),
        ]);
    }

    public function reactivate(Request $request, User $user): JsonResponse
    {
        Gate::authorize('reactivate', $user);

        // Approval metadata is system-managed, never mass-assigned.
        $user->forceFill([
            'status' => User::STATUS_ACTIVE,
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ])->save();
        $user->load('role');

        ActivityLogger::log('users.reactivate', $user, "Akun {$user->email} diaktifkan kembali.");

        return response()->json([
            'message' => 'User reactivated.',
            'data' => new UserResource($user),
        ]);
    }
}
