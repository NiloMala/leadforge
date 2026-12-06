<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Tenancy\CurrentWorkspace;
use Illuminate\Database\Eloquent\Model;

/** Nunca registre segredos nem dados pessoais desnecessarios em $metadata. */
final class AuditLogger
{
    public function __construct(private readonly CurrentWorkspace $current)
    {
    }

    /** @param array<string,mixed> $metadata */
    public function record(string $action, ?Model $subject = null, array $metadata = [], ?int $userId = null): AuditLog
    {
        $request = request();

        return AuditLog::create([
            'workspace_id' => $this->current->id(),
            'user_id' => $userId ?? $this->current->userId() ?? $request->user()?->getAuthIdentifier(),
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'metadata' => $metadata ?: null,
            'ip_address' => $request->ip(),
            'request_id' => $request->attributes->get('request_id'),
        ]);
    }
}
