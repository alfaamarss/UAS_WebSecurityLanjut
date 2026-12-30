<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateGradeRequest;
use App\Http\Resources\GradeResource;
use App\Models\Grade;
use App\Models\User;
use App\Services\GradeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Policy Enforcement Point (PEP) for Academic Grades.
 */
class GradeController extends Controller
{
    public function __construct(
        private readonly GradeService $gradeService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Grade::class);

        /** @var User $user */
        $user = $request->user();

        $grades = $this->gradeService->listForUser($user);

        return response()->json([
            'data' => GradeResource::collection($grades),
        ]);
    }

    public function show(Grade $grade): JsonResponse
    {
        Gate::authorize('view', $grade);

        $grade->load([
            'student:id,name,email',
            'course:id,code,name,credits,lecturer_id',
            'academicPeriod:id,code,name,is_grade_entry_open',
        ]);

        return response()->json([
            'data' => new GradeResource($grade),
        ]);
    }

    public function update(UpdateGradeRequest $request, Grade $grade): JsonResponse
    {
        Gate::authorize('update', $grade);

        /** @var User $user */
        $user = $request->user();

        $updated = $this->gradeService->updateGrade($user, $grade, $request->toDTO());

        return response()->json([
            'message' => 'Grade updated successfully.',
            'data' => new GradeResource($updated),
        ]);
    }
}
