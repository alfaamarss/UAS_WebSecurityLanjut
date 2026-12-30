<?php

namespace App\Services;

use App\DTO\GradeUpdateDTO;
use App\Models\Grade;
use App\Models\User;
use App\Repositories\GradeRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class GradeService
{
    public function __construct(
        private readonly GradeRepository $grades,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return Collection<int, Grade>
     */
    public function listForUser(User $user): Collection
    {
        return $this->grades->listScopedForUser($user);
    }

    public function updateGrade(User $actor, Grade $grade, GradeUpdateDTO $dto): Grade
    {
        $oldSnapshot = [
            'score' => (float) $grade->score,
            'letter_grade' => $grade->letter_grade,
            'notes' => $grade->notes,
        ];

        $newAttributes = [
            'score' => round($dto->score, 2),
            'letter_grade' => $dto->resolvedLetterGrade(),
            'notes' => $dto->notes,
        ];

        return DB::transaction(function () use ($actor, $grade, $oldSnapshot, $newAttributes): Grade {
            $updated = $this->grades->update($grade, $newAttributes);

            $this->auditLogger->log(
                actor: $actor,
                action: 'grade.updated',
                objectType: 'grade',
                objectId: $updated->id,
                oldValue: $oldSnapshot,
                newValue: [
                    'score' => (float) $updated->score,
                    'letter_grade' => $updated->letter_grade,
                    'notes' => $updated->notes,
                ],
            );

            return $updated;
        });
    }
}
