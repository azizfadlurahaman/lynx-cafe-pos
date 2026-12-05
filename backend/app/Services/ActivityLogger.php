<?php

namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class ActivityLogger
{
    public function log(
        string $action,
        string $module,
        string $description,
        ?Model $subject = null,
        array $properties = [],
        ?int $userId = null,
        ?Request $request = null,
    ): ActivityLog {
        $req = $request ?? request();

        return ActivityLog::create([
            'user_id' => $userId ?? $req?->user()?->id,
            'action' => $action,
            'module' => $module,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'description' => $description,
            'properties' => $properties ?: null,
            'ip_address' => $req?->ip(),
            'user_agent' => $req?->userAgent(),
        ]);
    }
}
