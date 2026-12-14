<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Writes a single audit-trail entry for an administrative action.
 */
final class ActivityLogger
{
    public function log(string $action, Model $subject, string $description, User $actor): ActivityLog
    {
        $request = request();

        return ActivityLog::query()->create([
            'user_id' => $actor->getKey(),
            'action' => $action,
            'subject_type' => $subject::class,
            'subject_id' => $subject->getKey(),
            'description' => $description,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 500),
        ]);
    }
}
