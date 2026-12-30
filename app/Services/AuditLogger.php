<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Centralized security AuditLogger.
 * Writes append-only audit entries to audit_logs and strips any sensitive
 * credential/token keys before persistence.
 */
class AuditLogger
{
    /**
     * Keys that must never be persisted into audit_logs.
     *
     * @var list<string>
     */
    private const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'token',
        'access_token',
        'plain_text_token',
        'remember_token',
        'authorization',
        'secret',
        'cookie',
        'session_id',
    ];

    /**
     * @param  array<string, mixed>|null  $oldValue
     * @param  array<string, mixed>|null  $newValue
     */
    public function log(
        ?User $actor,
        string $action,
        string $objectType,
        int|string|null $objectId = null,
        ?array $oldValue = null,
        ?array $newValue = null,
        ?string $correlationId = null,
    ): AuditLog {
        $resolvedCorrelationId = $correlationId
            ?: (string) request()->attributes->get('correlation_id', '')
            ?: Str::uuid()->toString();

        return AuditLog::query()->create([
            'actor_id' => $actor?->id,
            'action' => $action,
            'object_type' => $objectType,
            'object_id' => $objectId !== null ? (string) $objectId : null,
            'old_value' => $oldValue !== null ? $this->sanitize($oldValue) : null,
            'new_value' => $newValue !== null ? $this->sanitize($newValue) : null,
            'correlation_id' => $resolvedCorrelationId,
            'created_at' => now(),
        ]);
    }

    /**
     * Recursively remove credential/token keys from audit payloads.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function sanitize(array $data): array
    {
        $sanitized = [];

        foreach ($data as $key => $value) {
            $normalizedKey = strtolower((string) $key);

            if (in_array($normalizedKey, self::SENSITIVE_KEYS, true)) {
                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = $this->sanitize($value);
            } else {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }
}
