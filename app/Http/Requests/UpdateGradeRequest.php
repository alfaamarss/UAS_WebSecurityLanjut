<?php

namespace App\Http\Requests;

use App\DTO\GradeUpdateDTO;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateGradeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'score' => ['required', 'numeric', 'min:0', 'max:100'],
            'letter_grade' => ['sometimes', 'nullable', 'string', Rule::in(['A', 'A-', 'B+', 'B', 'B-', 'C+', 'C', 'D', 'E'])],
            'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    public function toDTO(): GradeUpdateDTO
    {
        $validated = $this->validated();

        return new GradeUpdateDTO(
            score: (float) $validated['score'],
            letterGrade: $validated['letter_grade'] ?? null,
            notes: isset($validated['notes']) ? trim((string) $validated['notes']) : null,
        );
    }
}
