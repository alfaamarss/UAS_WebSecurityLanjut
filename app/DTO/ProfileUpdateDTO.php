<?php

namespace App\DTO;

/**
 * Request DTO with strict allowlist for profile updates.
 * Only 'name' and 'phone' are accepted; privileged fields
 * (role, is_admin, status, password) are never represented here.
 */
final readonly class ProfileUpdateDTO
{
    public function __construct(
        public ?string $name,
        public ?string $phone,
    ) {}

    /**
     * @return array<string, string|null>
     */
    public function toAllowlistedArray(): array
    {
        $payload = [];

        if ($this->name !== null) {
            $payload['name'] = $this->name;
        }

        if ($this->phone !== null) {
            $payload['phone'] = $this->phone;
        }

        return $payload;
    }
}
