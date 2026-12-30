<?php

namespace App\Policies;

use App\Models\Grade;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Policy Decision Point (PDP) for Academic Grades.
 */
class GradePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->status === 'active';
    }

    public function view(User $user, Grade $grade): Response
    {
        if ($user->isAdmin()) {
            return Response::allow();
        }

        if ($user->isStudent() && $grade->student_id === $user->id) {
            return Response::allow();
        }

        if ($user->isLecturer()) {
            $grade->loadMissing('course');

            if ($grade->course !== null && $grade->course->lecturer_id === $user->id) {
                return Response::allow();
            }
        }

        return Response::deny('You are not authorized to view this grade.');
    }

    public function update(User $user, Grade $grade): Response
    {
        if (! $user->isLecturer()) {
            return Response::deny('Only assigned lecturers may update grades.');
        }

        $grade->loadMissing(['course', 'academicPeriod']);

        if ($grade->course === null || $grade->course->lecturer_id !== $user->id) {
            return Response::deny('You are not assigned as the lecturer for this course.');
        }

        if ($grade->academicPeriod === null || ! $grade->academicPeriod->is_grade_entry_open) {
            return Response::deny('Grade entry is currently closed for this academic period.');
        }

        return Response::allow();
    }
}
