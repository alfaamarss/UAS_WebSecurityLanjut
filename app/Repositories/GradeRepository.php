<?php

namespace App\Repositories;

use App\Models\Grade;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Scoped query repository for Grades (Defense-in-Depth against BOLA/IDOR).
 * Uses strictly Eloquent / parameterized bindings (no raw SQL concatenation).
 */
class GradeRepository
{
    /**
     * @return Collection<int, Grade>
     */
    public function listScopedForUser(User $user): Collection
    {
        return $this->scopedQueryForUser($user)
            ->with(['student:id,name,email', 'course:id,code,name,credits,lecturer_id', 'academicPeriod:id,code,name,is_grade_entry_open'])
            ->orderByDesc('id')
            ->get();
    }

    public function findWithRelations(int $gradeId): ?Grade
    {
        return Grade::query()
            ->with(['student:id,name,email', 'course:id,code,name,credits,lecturer_id', 'academicPeriod:id,code,name,is_grade_entry_open'])
            ->whereKey($gradeId)
            ->first();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Grade $grade, array $attributes): Grade
    {
        $grade->fill($attributes);
        $grade->save();

        return $grade->refresh()->load([
            'student:id,name,email',
            'course:id,code,name,credits,lecturer_id',
            'academicPeriod:id,code,name,is_grade_entry_open',
        ]);
    }

    /**
     * @return Builder<Grade>
     */
    private function scopedQueryForUser(User $user): Builder
    {
        $query = Grade::query();

        if ($user->isAdmin()) {
            return $query;
        }

        if ($user->isLecturer()) {
            return $query->whereHas('course', function (Builder $courseQuery) use ($user): void {
                $courseQuery->where('lecturer_id', $user->id);
            });
        }

        // Default / Student: strictly scoped to authenticated student's own grades.
        return $query->where('student_id', $user->id);
    }
}
