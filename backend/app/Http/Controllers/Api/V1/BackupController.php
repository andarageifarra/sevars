<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\BackupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupController extends Controller
{
    /**
     * List stored database backups. Admin-only by route middleware.
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        return response()->json([
            'data' => BackupService::list(),
        ]);
    }

    /**
     * Create a fresh database dump.
     */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        try {
            $backup = BackupService::create();
        } catch (\Throwable) {
            return response()->json(['message' => 'Backup database gagal dibuat.'], 500);
        }

        ActivityLogger::log('backups.create', null, "Backup database {$backup['filename']} dibuat.");

        return response()->json([
            'message' => 'Backup database dibuat.',
            'data' => $backup,
        ], 201);
    }

    /**
     * Download a stored backup. Filenames are strictly allowlisted
     * server-side; traversal attempts resolve to 404.
     */
    public function download(string $filename): BinaryFileResponse|JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $path = BackupService::pathFor($filename);

        if ($path === null) {
            return response()->json(['message' => 'Berkas backup tidak ditemukan.'], 404);
        }

        return response()->download($path, $filename, ['Content-Type' => 'application/sql']);
    }

    /**
     * Delete a stored backup.
     */
    public function destroy(string $filename): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        if (! BackupService::delete($filename)) {
            return response()->json(['message' => 'Berkas backup tidak ditemukan.'], 404);
        }

        ActivityLogger::log('backups.delete', null, "Backup database {$filename} dihapus.");

        return response()->json(['message' => 'Backup dihapus.']);
    }
}
