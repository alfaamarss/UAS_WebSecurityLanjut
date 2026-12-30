<?php

namespace App\Http\Requests;

use App\DTO\ProfileUpdateDTO;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Strict allowlist validation: only name and phone are validated and accepted.
     * Privileged fields (role, is_admin, status) are explicitly prohibited/ignored.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:120'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:25', 'regex:/^[0-9+\-\s()]+$/'],
            'role' => ['prohibited'],
            'is_admin' => ['prohibited'],
            'status' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'role.prohibited' => 'The role field cannot be modified.',
            'is_admin.prohibited' => 'The is_admin field cannot be modified.',
            'status.prohibited' => 'The status field cannot be modified.',
        ];
    }

    public function toDTO(): ProfileUpdateDTO
    {
        $validated = $this->validated();

        return new ProfileUpdateDTO(
            name: array_key_exists('name', $validated) ? trim((string) $validated['name']) : null,
            phone: array_key_exists('phone', $validated) ? ($validated['phone'] !== null ? trim((string) $validated['phone']) : null) : null,
        );
    }
}
