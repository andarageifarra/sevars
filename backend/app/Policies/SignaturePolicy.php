<?php

namespace App\Policies;

use App\Models\OutgoingLetter;
use App\Models\Signature;
use App\Models\User;

class SignaturePolicy
{
    /**
     * Only the assigned signer signs their own slot, only while the
     * letter is approved, and only on their turn (sequential gating).
     */
    public function sign(User $user, Signature $signature): bool
    {
        return $signature->signer_id === $user->id
            && $signature->status === Signature::STATUS_PENDING
            && $signature->outgoingLetter !== null
            && $signature->outgoingLetter->status === OutgoingLetter::STATUS_APPROVED
            && $signature->isTurn();
    }

    /**
     * Signers view their own slots; Staf TU and Admin oversee all.
     */
    public function view(User $user, Signature $signature): bool
    {
        return $user->hasRole('admin', 'staf_tu')
            || $signature->signer_id === $user->id;
    }
}
