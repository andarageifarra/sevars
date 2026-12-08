<?php

namespace App\Policies;

use App\Models\OutgoingLetter;
use App\Models\User;

class OutgoingLetterPolicy
{
    /**
     * Post-review letters visible to Kepala Sekolah (forward-compatible
     * with the Phase 7 approval queue). Scoped in the controller.
     *
     * @return string[]
     */
    public static function kepalaVisibleStatuses(): array
    {
        return [
            OutgoingLetter::STATUS_REVIEWED,
            OutgoingLetter::STATUS_APPROVED,
            OutgoingLetter::STATUS_ISSUED,
            OutgoingLetter::STATUS_SIGNED,
            OutgoingLetter::STATUS_ARCHIVED,
        ];
    }

    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin', 'staf_tu', 'kepala_sekolah');
    }

    public function view(User $user, OutgoingLetter $letter): bool
    {
        if ($user->hasRole('admin', 'staf_tu')) {
            return true;
        }

        return in_array($letter->status, self::kepalaVisibleStatuses(), true);
    }

    /**
     * Only Staf TU drafts outgoing letters.
     */
    public function create(User $user): bool
    {
        return $user->hasRole('staf_tu');
    }

    /**
     * Drafts and rejected letters stay editable by Staf TU.
     * Reviewed (or later) letters are frozen for Phase 7.
     */
    public function update(User $user, OutgoingLetter $letter): bool
    {
        return $user->hasRole('staf_tu') && $letter->isEditable();
    }

    public function delete(User $user, OutgoingLetter $letter): bool
    {
        return $user->hasRole('staf_tu') && $letter->isEditable();
    }

    /**
     * Only Staf TU submits drafts (or resubmits rejected revisions).
     */
    public function submit(User $user, OutgoingLetter $letter): bool
    {
        return $user->hasRole('staf_tu') && $letter->isSubmittable();
    }

    /**
     * Peer review by Staf TU — never by the drafter,
     * only while the letter awaits review.
     */
    public function review(User $user, OutgoingLetter $letter): bool
    {
        return $user->hasRole('staf_tu')
            && $letter->status === OutgoingLetter::STATUS_IN_REVIEW
            && $letter->created_by !== $user->id;
    }

    /**
     * Final approval belongs to Kepala Sekolah only, and only for
     * letters that passed peer review.
     */
    public function approve(User $user, OutgoingLetter $letter): bool
    {
        return false;
    }

    /**
     * Rejection belongs to Kepala Sekolah only, with a mandatory note.
     */
    public function reject(User $user, OutgoingLetter $letter): bool
    {
        return $user->hasRole('kepala_sekolah')
            && $letter->status === OutgoingLetter::STATUS_REVIEWED;
    }

    /**
     * Issuing (assigning the official letter number) is operational
     * Staf TU work on approved letters.
     */
    public function issue(User $user, OutgoingLetter $letter): bool
    {
        return $user->hasRole('staf_tu')
            && $letter->status === OutgoingLetter::STATUS_SIGNED;
    }

    /** Kepala Sekolah confirms the electronic signature with their password. */
    public function tte(User $user, OutgoingLetter $letter): bool
    {
        return $user->hasRole('kepala_sekolah')
            && in_array($letter->status, [OutgoingLetter::STATUS_REVIEWED, OutgoingLetter::STATUS_APPROVED], true)
            && $letter->signature_type === null;
    }

    /**
     * Signing sessions are initiated by Staf TU on issued letters
     * that have no signatures yet.
     */
    public function initiateSigning(User $user, OutgoingLetter $letter): bool
    {
        return false;
    }

    /**
     * Only Staf TU archives fully signed letters. Archiving is
     * terminal: the letter leaves the operational workflow.
     */
    public function archive(User $user, OutgoingLetter $letter): bool
    {
        return $user->hasRole('staf_tu')
            && $letter->status === OutgoingLetter::STATUS_ISSUED
            && $letter->archive()->doesntExist();
    }

    public function uploadSignedDocument(User $user, OutgoingLetter $letter): bool
    {
        return $user->hasRole('staf_tu')
            && $letter->status === OutgoingLetter::STATUS_APPROVED
            && $letter->signature_type === 'wet';
    }
}
