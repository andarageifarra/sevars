<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\RespondDispositionRequest;
use App\Http\Requests\StoreDispositionRequest;
use App\Http\Requests\UpdateDispositionRequest;
use App\Http\Resources\DispositionResource;
use App\Models\Disposition;
use App\Models\IncomingLetter;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class DispositionController extends Controller
{
    /**
     * Disposition history of one letter. History is append-only;
     * nothing here rewrites past records.
     */
    public function index(IncomingLetter $incoming_letter): JsonResponse
    {
        Gate::authorize('view', $incoming_letter);

        $dispositions = $incoming_letter->dispositions()->with(['fromUser', 'toUser'])->orderBy('id')->get();

        return response()->json([
            'data' => DispositionResource::collection($dispositions),
        ]);
    }

    public function store(StoreDispositionRequest $request, IncomingLetter $incoming_letter): JsonResponse
    {
        $disposition = new Disposition([
            'instruction' => $request->string('instruction')->toString(),
        ]);

        // Ownership and workflow state are system-managed, never mass-assigned.
        $disposition->forceFill([
            'incoming_letter_id' => $incoming_letter->id,
            'from_user_id' => $request->user()->id,
            'to_user_id' => $request->integer('to_user_id'),
            'status' => Disposition::STATUS_PENDING,
        ])->save();

        if ($incoming_letter->status === IncomingLetter::STATUS_REGISTERED) {
            $incoming_letter->forceFill(['status' => IncomingLetter::STATUS_DISPOSED])->save();
        }

        $disposition->load(['fromUser', 'toUser']);

        ActivityLogger::log('dispositions.create', $disposition, "Disposisi ke {$disposition->toUser->name} dibuat.");

        return response()->json([
            'message' => 'Disposisi dibuat.',
            'data' => new DispositionResource($disposition),
        ], 201);
    }

    public function update(UpdateDispositionRequest $request, Disposition $disposition): JsonResponse
    {
        $disposition->update(['instruction' => $request->string('instruction')->toString()]);
        $disposition->load(['fromUser', 'toUser']);

        ActivityLogger::log('dispositions.update', $disposition, 'Instruksi disposisi diperbarui.');

        return response()->json([
            'message' => 'Disposisi diperbarui.',
            'data' => new DispositionResource($disposition),
        ]);
    }

    /**
     * Recipient processes their disposition. Forward-only transitions;
     * completing requires a response note.
     */
    public function respond(RespondDispositionRequest $request, Disposition $disposition): JsonResponse
    {
        $target = $request->targetStatus();

        if (! Disposition::canTransition($disposition->status, $target)) {
            return response()->json([
                'message' => 'Transisi status tidak valid.',
                'errors' => ['status' => ['Status hanya dapat bergerak maju dan tidak dapat diubah setelah selesai.']],
            ], 422);
        }

        $disposition->forceFill([
            'status' => $target,
            'note' => $request->input('note'),
            'responded_at' => $target === Disposition::STATUS_COMPLETED ? now() : $disposition->responded_at,
        ])->save();

        $letter = $disposition->incomingLetter;
        if ($target === Disposition::STATUS_IN_PROGRESS
            && $letter->status === IncomingLetter::STATUS_DISPOSED) {
            $letter->forceFill(['status' => IncomingLetter::STATUS_IN_PROGRESS])->save();
        }

        $disposition->load(['fromUser', 'toUser']);

        ActivityLogger::log('dispositions.respond', $disposition, "Disposisi diproses ke status {$target}.");

        return response()->json([
            'message' => 'Disposisi diproses.',
            'data' => new DispositionResource($disposition),
        ]);
    }

    public function destroy(Disposition $disposition): JsonResponse
    {
        Gate::authorize('delete', $disposition);
        ActivityLogger::log('dispositions.delete', $disposition, 'Disposisi ditarik.');
        $disposition->delete();

        return response()->json([
            'message' => 'Disposisi ditarik.',
        ]);
    }
}
