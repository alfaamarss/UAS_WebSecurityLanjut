<?php

namespace App\Http\Resources;

use App\Models\Grade;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Grade
 */
class GradeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'student' => $this->whenLoaded('student', fn () => [
                'id' => $this->student->id,
                'name' => $this->student->name,
                'email' => $this->student->email,
            ]),
            'course' => $this->whenLoaded('course', fn () => [
                'id' => $this->course->id,
                'code' => $this->course->code,
                'name' => $this->course->name,
                'credits' => $this->course->credits,
                'lecturer_id' => $this->course->lecturer_id,
            ]),
            'academic_period' => $this->whenLoaded('academicPeriod', fn () => [
                'id' => $this->academicPeriod->id,
                'code' => $this->academicPeriod->code,
                'name' => $this->academicPeriod->name,
                'is_grade_entry_open' => $this->academicPeriod->is_grade_entry_open,
            ]),
            'score' => (float) $this->score,
            'letter_grade' => $this->letter_grade,
            'notes' => $this->notes,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
