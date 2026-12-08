<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\RespondDispositionRequest;
use App\Http\Requests\StoreDispositionRequest;
use App\Http\Requests\UpdateDispositionRequest;
use App\Http\Resources\DispositionResource;
use App\Models\Disposition;
use App\Models\IncomingLetter;
use App\Models\Role;
use App\Services\ActivityLogger;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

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

    public function assigned(Request $request): JsonResponse
    {
        $dispositions = Disposition::query()
            ->where('to_user_id', $request->user()->id)
            ->whereIn('status', [Disposition::STATUS_PENDING, Disposition::STATUS_IN_PROGRESS])
            ->whereNotNull('forwarded_at')
            ->with('incomingLetter')
            ->orderByRaw('due_at IS NULL')
            ->orderBy('due_at')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => DispositionResource::collection($dispositions),
        ]);
    }

    public function forForwarding(Request $request): JsonResponse
    {
        Gate::authorize('forwardAny', Disposition::class);

        $dispositions = Disposition::query()
            ->where('status', Disposition::STATUS_PENDING)
            ->whereNull('forwarded_at')
            ->with(['incomingLetter', 'fromUser'])
            ->orderByRaw('due_at IS NULL')
            ->orderBy('due_at')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => DispositionResource::collection($dispositions),
        ]);
    }

    public function show(Disposition $disposition): JsonResponse
    {
        Gate::authorize('view', $disposition);

        $disposition->load(['fromUser', 'toUser', 'incomingLetter']);

        return response()->json([
            'data' => new DispositionResource($disposition),
        ]);
    }

    public function store(StoreDispositionRequest $request, IncomingLetter $incoming_letter): JsonResponse
    {
        $validated = $request->validated();
        $assignments = $validated['assignments'] ?? [[
            'target_unit' => $validated['target_unit'],
            'to_user_id' => $validated['to_user_id'],
        ]];
        $instructions = $validated['instructions'] ?? [$validated['instruction']];
        $batchId = (string) Str::uuid();
        $dispositions = DB::transaction(function () use ($assignments, $instructions, $validated, $request, $incoming_letter, $batchId) {
            $items = collect($assignments)->map(function (array $assignment) use ($instructions, $validated, $request, $incoming_letter, $batchId) {
                $disposition = new Disposition([
                    'instruction' => $instructions[0],
                    'instructions' => $instructions,
                    'instruction_note' => $validated['instruction_note'] ?? null,
                    'target_unit' => $assignment['target_unit'],
                    'due_at' => $validated['due_at'] ?? null,
                    'batch_id' => $batchId,
                ]);
                $disposition->forceFill([
                    'incoming_letter_id' => $incoming_letter->id,
                    'from_user_id' => $request->user()->id,
                    'to_user_id' => $assignment['to_user_id'],
                    'status' => Disposition::STATUS_PENDING,
                    'forwarded_at' => null,
                    'forwarded_by' => null,
                ])->save();

                return $disposition;
            });

            if (in_array($incoming_letter->status, [
                IncomingLetter::STATUS_REGISTERED,
                IncomingLetter::STATUS_VERIFIED,
            ], true)) {
                $incoming_letter->forceFill(['status' => IncomingLetter::STATUS_DISPOSED])->save();
            }

            return $items;
        });

        $dispositions->each(function (Disposition $disposition): void {
            $disposition->load(['fromUser', 'toUser']);
            ActivityLogger::log('dispositions.create', $disposition, "Disposisi ke {$disposition->toUser->name} dibuat.");
        });
        $firstDisposition = $dispositions->first();
        NotificationService::sendToRole(
            Role::KEPALA_TU,
            'disposition.assigned',
            'Disposisi menunggu diteruskan',
            "Disposisi surat {$incoming_letter->registration_number} perlu diteruskan ke unit terkait.",
            $firstDisposition,
            $request->user()->id,
        );

        return response()->json([
            'message' => $dispositions->count() > 1 ? 'Disposisi dibuat untuk unit yang dipilih.' : 'Disposisi dibuat.',
            'data' => new DispositionResource($dispositions->first()),
            'items' => $dispositions->map(fn (Disposition $disposition) => (new DispositionResource($disposition))->resolve($request))->values(),
        ], 201);
    }

    public function update(UpdateDispositionRequest $request, Disposition $disposition): JsonResponse
    {
        $instructions = $request->input('instructions', [$request->string('instruction')->toString()]);
        $disposition->fill([
            'instruction' => $instructions[0],
            'instructions' => $instructions,
            'instruction_note' => $request->input('instruction_note'),
            'due_at' => $request->date('due_at'),
        ]);
        $changed = $disposition->isDirty();
        if ($changed) {
            $disposition->save();
        }
        $disposition->load(['fromUser', 'toUser']);

        if ($changed) {
            ActivityLogger::log('dispositions.update', $disposition, 'Instruksi disposisi diperbarui.');
            NotificationService::sendToUser(
                $disposition->toUser,
                'disposition.updated',
                'Instruksi disposisi diperbarui',
                'Instruksi atau batas waktu disposisi diperbarui.',
                $disposition,
            );
        }

        return response()->json([
            'message' => 'Disposisi diperbarui.',
            'data' => new DispositionResource($disposition),
        ]);
    }

    public function forward(Request $request, Disposition $disposition): JsonResponse
    {
        Gate::authorize('forward', $disposition);

        $disposition->forceFill([
            'forwarded_by' => $request->user()->id,
            'forwarded_at' => now(),
        ])->save();
        $disposition->load(['fromUser', 'toUser', 'incomingLetter']);

        ActivityLogger::log('dispositions.forward', $disposition, "Disposisi surat {$disposition->incomingLetter->registration_number} diteruskan Kepala TU kepada {$disposition->toUser->name}.");
        NotificationService::sendToUser(
            $disposition->toUser,
            'disposition.assigned',
            'Disposisi baru',
            "Anda menerima disposisi untuk surat {$disposition->incomingLetter->registration_number}.",
            $disposition,
        );

        return response()->json([
            'message' => 'Disposisi diteruskan kepada unit terkait.',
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

        $updated = DB::transaction(function () use ($request, $disposition, $target): bool {
            $lockedDisposition = Disposition::query()
                ->lockForUpdate()
                ->findOrFail($disposition->id);

            if (! Disposition::canTransition($lockedDisposition->status, $target)) {
                return false;
            }

            $letter = IncomingLetter::query()
                ->lockForUpdate()
                ->findOrFail($lockedDisposition->incoming_letter_id);
            $lockedDisposition->forceFill([
                'status' => $target,
                'note' => $request->input('note'),
                'responded_at' => $target === Disposition::STATUS_COMPLETED
                    ? now()
                    : $lockedDisposition->responded_at,
            ])->save();

            if ($target === Disposition::STATUS_IN_PROGRESS
                && $letter->status === IncomingLetter::STATUS_DISPOSED) {
                $letter->forceFill(['status' => IncomingLetter::STATUS_IN_PROGRESS])->save();
            }
            if ($target === Disposition::STATUS_COMPLETED
                && ! $letter->dispositions()
                    ->whereIn('status', [Disposition::STATUS_PENDING, Disposition::STATUS_IN_PROGRESS])
                    ->exists()) {
                $letter->forceFill(['status' => IncomingLetter::STATUS_COMPLETED])->save();
            }

            $lockedDisposition->load(['fromUser', 'toUser']);
            ActivityLogger::log('dispositions.respond', $lockedDisposition, "Disposisi diproses ke status {$target}.");
            if ($target === Disposition::STATUS_COMPLETED) {
                NotificationService::sendToUser(
                    $lockedDisposition->fromUser,
                    'disposition.completed',
                    'Disposisi selesai',
                    "Disposisi untuk surat {$letter->registration_number} telah selesai diproses.",
                    $lockedDisposition,
                );
            }

            return true;
        });

        if (! $updated) {
            return response()->json([
                'message' => 'Urutan penyelesaian disposisi tidak sesuai.',
                'errors' => ['status' => ['Disposisi diproses dari Menunggu ke Sedang diproses, lalu Selesai. Disposisi yang selesai tidak dapat dibuka kembali.']],
            ], 422);
        }

        $disposition->refresh()->load(['fromUser', 'toUser']);

        return response()->json([
            'message' => 'Disposisi diproses.',
            'data' => new DispositionResource($disposition),
        ]);
    }

    public function destroy(Disposition $disposition): JsonResponse
    {
        Gate::authorize('delete', $disposition);
        $incomingLetterId = $disposition->incoming_letter_id;

        DB::transaction(function () use ($disposition, $incomingLetterId): void {
            $incomingLetter = IncomingLetter::query()
                ->lockForUpdate()
                ->findOrFail($incomingLetterId);

            ActivityLogger::log('dispositions.delete', $disposition, 'Disposisi ditarik.');
            $disposition->delete();

            $hasOpenDispositions = $incomingLetter->dispositions()
                ->whereIn('status', [Disposition::STATUS_PENDING, Disposition::STATUS_IN_PROGRESS])
                ->exists();
            if (! $hasOpenDispositions) {
                $hasCompletedDispositions = $incomingLetter->dispositions()
                    ->where('status', Disposition::STATUS_COMPLETED)
                    ->exists();

                if ($hasCompletedDispositions) {
                    $incomingLetter->forceFill(['status' => IncomingLetter::STATUS_COMPLETED])->save();
                } elseif ($incomingLetter->status === IncomingLetter::STATUS_DISPOSED) {
                    $incomingLetter->forceFill(['status' => IncomingLetter::STATUS_VERIFIED])->save();
                }
            }
        });

        return response()->json([
            'message' => 'Disposisi ditarik.',
        ]);
    }
}
