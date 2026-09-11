<?php

namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ActivityLogger
{
    /**
     * Record an audit entry. Logging must never break the action
     * being recorded, so failures are swallowed deliberately.
     */
    public static function log(string $action, ?Model $subject = null, ?string $description = null, ?Model $actor = null): void
    {
        try {
            // Direct assignment (not mass assignment): the model is
            // intentionally totally guarded.
            $entry = new ActivityLog;
            $entry->description = $description;
            if ($subject !== null) {
                $entry->subject()->associate($subject);
            }
            $entry->forceFill([
                'user_id' => $actor?->getKey() ?? Auth::id(),
                'action' => $action,
                'ip_address' => request()->ip(),
            ])->save();
        } catch (\Throwable) {
            // Audit trail is best-effort by design.
        }
    }
}
