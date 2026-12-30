<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UploadDocumentRequest;
use App\Http\Resources\DocumentResource;
use App\Models\Document;
use App\Models\User;
use App\Services\DocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Policy Enforcement Point (PEP) for Academic Documents.
 */
class DocumentController extends Controller
{
    public function __construct(
        private readonly DocumentService $documentService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Document::class);

        /** @var User $user */
        $user = $request->user();

        $documents = $this->documentService->listForUser($user);

        return response()->json([
            'data' => DocumentResource::collection($documents),
        ]);
    }

    public function store(UploadDocumentRequest $request): JsonResponse
    {
        Gate::authorize('create', Document::class);

        /** @var User $user */
        $user = $request->user();

        $document = $this->documentService->upload($user, $request->toDTO());

        return response()->json([
            'message' => 'Document uploaded successfully.',
            'data' => new DocumentResource($document),
        ], 201);
    }

    public function show(Document $document): JsonResponse
    {
        Gate::authorize('view', $document);

        return response()->json([
            'data' => new DocumentResource($document),
        ]);
    }

    public function download(Request $request, Document $document): StreamedResponse
    {
        Gate::authorize('download', $document);

        /** @var User $user */
        $user = $request->user();

        return $this->documentService->download($user, $document);
    }
}
