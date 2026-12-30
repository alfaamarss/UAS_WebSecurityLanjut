<?php

namespace App\Http\Requests;

use App\DTO\LoginDTO;
use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'max:128'],
            'device_name' => ['sometimes', 'string', 'max:100', 'regex:/^[A-Za-z0-9._\-\s]+$/'],
        ];
    }

    public function toDTO(): LoginDTO
    {
        $validated = $this->validated();

        return new LoginDTO(
            email: strtolower(trim((string) $validated['email'])),
            password: (string) $validated['password'],
            deviceName: isset($validated['device_name']) ? trim((string) $validated['device_name']) : 'api-client',
        );
    }
}
