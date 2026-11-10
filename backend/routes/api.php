<?php

use App\Http\Controllers\Api\V1\ActivityLogController;
use App\Http\Controllers\Api\V1\ArchiveController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BackupController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\ClassificationCodeController;
use App\Http\Controllers\Api\V1\DispositionController;
use App\Http\Controllers\Api\V1\ExportController;
use App\Http\Controllers\Api\V1\IncomingLetterController;
use App\Http\Controllers\Api\V1\LetterTemplateController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OutgoingLetterController;
use App\Http\Controllers\Api\V1\PasswordResetController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\RetentionController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\SignatureController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\VerifyController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', function () {
        return response()->json([
            'status' => 'ok',
            'app' => config('app.name'),
            'time' => now()->toIso8601String(),
        ]);
    });

    Route::get('/profile-photos/{filename}', [UserController::class, 'profilePhoto'])
        ->where('filename', '[A-Za-z0-9][A-Za-z0-9._-]*')
        ->name('api.profile-photos.show');
    Route::get('/signature-images/{filename}', [UserController::class, 'signatureImage'])
        ->where('filename', '[A-Za-z0-9][A-Za-z0-9._-]*')
        ->name('api.signature-images.show');

    // Public authentication.
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/password/forgot', [PasswordResetController::class, 'sendResetLink'])->middleware('throttle:5,1');
    Route::post('/password/reset', [PasswordResetController::class, 'reset'])->middleware('throttle:10,1');

    // Authenticated session. Show/update on users is policy-gated
    // (admins any account, users their own) inside the controller.
    // EnsureActive blocks suspended/pending/rejected tokens on every request.
    Route::middleware(['auth:sanctum', 'active', 'throttle:120,1'])->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/logout-all', [AuthController::class, 'logoutAll']);
        Route::get('/users/{user}', [UserController::class, 'show']);
        Route::match(['put', 'patch'], '/users/{user}', [UserController::class, 'update']);
        Route::post('/users/{user}/profile-photo', [UserController::class, 'uploadProfilePhoto']);
        Route::post('/users/{user}/signature-image', [UserController::class, 'uploadSignature']);
        Route::delete('/users/{user}/profile-photo', [UserController::class, 'deleteProfilePhoto']);
        Route::get('/recipients', [UserController::class, 'recipients']);
        Route::get('/roles', [RoleController::class, 'index']);
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::patch('/notifications/{notification}/read', [NotificationController::class, 'read']);
        Route::post('/notifications/read-all', [NotificationController::class, 'readAll']);

        // Surat Masuk + Disposisi. Mutation authorization lives in
        // FormRequests and policies, never in the frontend.
        Route::get('/incoming-letters/next-agenda', [IncomingLetterController::class, 'nextAgenda']);
        Route::apiResource('incoming-letters', IncomingLetterController::class)
            ->parameters(['incoming-letters' => 'incoming_letter']);
        Route::get('/incoming-letters/{incoming_letter}/file', [IncomingLetterController::class, 'download']);
        Route::get('/incoming-letters/{incoming_letter}/dispositions', [DispositionController::class, 'index']);
        Route::post('/incoming-letters/{incoming_letter}/dispositions', [DispositionController::class, 'store']);
        Route::post('/incoming-letters/{incoming_letter}/verify', [IncomingLetterController::class, 'verify']);
        Route::get('/dispositions/assigned', [DispositionController::class, 'assigned']);
        Route::get('/dispositions/for-forwarding', [DispositionController::class, 'forForwarding']);
        Route::get('/dispositions/{disposition}', [DispositionController::class, 'show']);
        Route::patch('/dispositions/{disposition}', [DispositionController::class, 'update']);
        Route::patch('/dispositions/{disposition}/respond', [DispositionController::class, 'respond']);
        Route::post('/dispositions/{disposition}/forward', [DispositionController::class, 'forward']);
        Route::delete('/dispositions/{disposition}', [DispositionController::class, 'destroy']);

        // Template Surat + Surat Keluar + Review. Mutation authorization
        // lives in FormRequests and policies, never in the frontend.
        Route::get('/outgoing-letters/next-numbers', [OutgoingLetterController::class, 'nextNumbers']);
        Route::apiResource('letter-templates', LetterTemplateController::class)
            ->parameters(['letter-templates' => 'letter_template']);
        Route::apiResource('outgoing-letters', OutgoingLetterController::class)
            ->parameters(['outgoing-letters' => 'outgoing_letter']);
        Route::post('/outgoing-letters/{outgoing_letter}/submit', [OutgoingLetterController::class, 'submit']);
        Route::post('/outgoing-letters/{outgoing_letter}/review', [OutgoingLetterController::class, 'review']);
        Route::post('/outgoing-letters/{outgoing_letter}/tte', [OutgoingLetterController::class, 'tte']);
        Route::post('/outgoing-letters/{outgoing_letter}/reject', [OutgoingLetterController::class, 'reject']);
        Route::post('/outgoing-letters/{outgoing_letter}/issue', [OutgoingLetterController::class, 'issue']);
        Route::post('/outgoing-letters/{outgoing_letter}/signed-document', [OutgoingLetterController::class, 'uploadSignedDocument']);
        Route::get('/outgoing-letters/{outgoing_letter}/signed-file', [OutgoingLetterController::class, 'downloadSignedDocument']);
        Route::get('/outgoing-letters/{outgoing_letter}/final-document', [OutgoingLetterController::class, 'finalDocument']);
        Route::get('/outgoing-letters/{outgoing_letter}/final-document/docx', [OutgoingLetterController::class, 'finalWordDocument']);
        Route::get('/outgoing-letters/{outgoing_letter}/qr', [OutgoingLetterController::class, 'qr']);
        Route::get('/my-signatures', [SignatureController::class, 'mySignatures']);
        Route::post('/signatures/{signature}/sign', [SignatureController::class, 'sign']);

        // Arsip + master data. Archiving is a terminal letter transition;
        // master-data mutations are admin/staf only via policies.
        Route::apiResource('categories', CategoryController::class);
        Route::apiResource('classification-codes', ClassificationCodeController::class)
            ->parameters(['classification-codes' => 'classification_code']);
        Route::apiResource('retentions', RetentionController::class);
        Route::get('/archives', [ArchiveController::class, 'index']);
        Route::get('/archives/{archive}', [ArchiveController::class, 'show']);
        Route::post('/incoming-letters/{incoming_letter}/archive', [IncomingLetterController::class, 'archive']);
        Route::post('/outgoing-letters/{outgoing_letter}/archive', [OutgoingLetterController::class, 'archive']);

        // Role-aware reports and Excel exports, all from real data.
        Route::get('/reports/summary', [ReportController::class, 'summary']);
        Route::get('/reports/monthly', [ReportController::class, 'monthly']);
        Route::get('/reports/month-details', [ReportController::class, 'monthDetails']);
        Route::get('/exports/incoming-letters', [ExportController::class, 'incomingLetters']);
        Route::get('/exports/outgoing-letters', [ExportController::class, 'outgoingLetters']);

        // Admin-only user registry, creation, deletion, and approval queue.
        // Defense-in-depth: controllers also Gate::authorize even though route requires role:admin.
        Route::middleware(['role:admin'])->group(function () {
            Route::get('/users', [UserController::class, 'index']);
            Route::post('/users', [UserController::class, 'store']);
            Route::delete('/users/{user}', [UserController::class, 'destroy']);
            Route::patch('/users/{user}/approve', [UserController::class, 'approve']);
            Route::patch('/users/{user}/reject', [UserController::class, 'reject']);
            Route::patch('/users/{user}/suspend', [UserController::class, 'suspend']);
            Route::patch('/users/{user}/reactivate', [UserController::class, 'reactivate']);

            // Audit trail and database backups.
            Route::get('/activity-logs', [ActivityLogController::class, 'index']);
            Route::get('/activity-logs/actions', [ActivityLogController::class, 'actions']);
            Route::get('/backups', [BackupController::class, 'index']);
            Route::post('/backups', [BackupController::class, 'store']);
            Route::get('/backups/{filename}', [BackupController::class, 'download']);
            Route::delete('/backups/{filename}', [BackupController::class, 'destroy']);
        });
    });

    // Public QR verification — intentionally unauthenticated, throttled against enumeration.
    Route::get('/verify/{code}', [VerifyController::class, 'show'])->middleware('throttle:30,1');
});
