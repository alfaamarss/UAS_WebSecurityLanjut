<?php

namespace App\DTO;

final readonly class GradeUpdateDTO
{
    public function __construct(
        public float $score,
        public ?string $letterGrade = null,
        public ?string $notes = null,
    ) {}

    public function resolvedLetterGrade(): string
    {
        if ($this->letterGrade !== null && $this->letterGrade !== '') {
            return strtoupper($this->letterGrade);
        }

        return match (true) {
            $this->score >= 85.0 => 'A',
            $this->score >= 80.0 => 'A-',
            $this->score >= 75.0 => 'B+',
            $this->score >= 70.0 => 'B',
            $this->score >= 65.0 => 'B-',
            $this->score >= 60.0 => 'C+',
            $this->score >= 55.0 => 'C',
            $this->score >= 40.0 => 'D',
            default => 'E',
        };
    }
}
