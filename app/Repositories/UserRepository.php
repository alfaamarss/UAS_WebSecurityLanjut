<?php

namespace App\Repositories;

use App\Models\User;

class UserRepository
{
    public function findByEmail(string $email): ?User
    {
        return User::query()
            ->where('email', $email)
            ->first();
    }

    /**
     * @param  array<string, string|null>  $allowlistedData
     */
    public function updateProfile(User $user, array $allowlistedData): User
    {
        // Only allowlisted attributes are ever passed here and permitted by User::$fillable.
        $user->fill($allowlistedData);
        $user->save();

        return $user->refresh();
    }
}
