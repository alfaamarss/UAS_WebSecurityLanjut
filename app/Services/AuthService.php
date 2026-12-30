<?php

namespace App\Services;

use App\DTO\LoginDTO;
use App\Models\User;
use App\Repositories\UserRepository;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Authenticate user and issue a Sanctum personal access token.
     *
     * @return array{user: User, token: string, token_type: string, expires_in_minutes: int}
     *
     * @throws AuthenticationException
     */
    public function login(LoginDTO $dto): array
    {
        $user = $this->users->findByEmail($dto->email);

        if ($user === null || $user->status !== 'active' || ! Hash::check($dto->password, $user->password)) {
            $this->auditLogger->log(
                actor: $user,
                action: 'auth.login_failed',
                objectType: 'user',
                objectId: $user?->id,
                newValue: ['email' => $dto->email],
            );

            throw new AuthenticationException('Invalid credentials.');
        }

        // Rehash password automatically if driver/work-factor changed (e.g., bcrypt -> argon2id)
        if (Hash::needsRehash($user->password)) {
            $user->forceFill(['password' => Hash::make($dto->password)])->save();
        }

        $expirationMinutes = (int) config('sanctum.expiration', 120);
        $token = $user->createToken(
            name: $dto->deviceName,
            abilities: [$user->role->value],
            expiresAt: now()->addMinutes($expirationMinutes),
        );

        $this->auditLogger->log(
            actor: $user,
            action: 'auth.login_succeeded',
            objectType: 'user',
            objectId: $user->id,
            newValue: ['device_name' => $dto->deviceName],
        );

        return [
            'user' => $user,
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_in_minutes' => $expirationMinutes,
        ];
    }

    public function logout(Request $request): void
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user !== null) {
            // Revoke current Sanctum bearer token if present
            $user->currentAccessToken()?->delete();

            $this->auditLogger->log(
                actor: $user,
                action: 'auth.logout',
                objectType: 'user',
                objectId: $user->id,
            );
        }

        // If cookie/session-based auth was used, invalidate & regenerate session ID
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }
}
