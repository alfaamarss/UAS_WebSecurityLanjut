<?php

namespace App\Services;

use App\DTO\ProfileUpdateDTO;
use App\Models\User;
use App\Repositories\UserRepository;
use Illuminate\Support\Facades\DB;

class ProfileService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function updateProfile(User $user, ProfileUpdateDTO $dto): User
    {
        $payload = $dto->toAllowlistedArray();

        if ($payload === []) {
            return $user;
        }

        $oldSnapshot = [
            'name' => $user->name,
            'phone' => $user->phone,
        ];

        return DB::transaction(function () use ($user, $payload, $oldSnapshot): User {
            $updated = $this->users->updateProfile($user, $payload);

            $this->auditLogger->log(
                actor: $updated,
                action: 'profile.updated',
                objectType: 'user',
                objectId: $updated->id,
                oldValue: $oldSnapshot,
                newValue: [
                    'name' => $updated->name,
                    'phone' => $updated->phone,
                ],
            );

            return $updated;
        });
    }
}
