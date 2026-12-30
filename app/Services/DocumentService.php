<?php

namespace App\Services;

use App\DTO\DocumentUploadDTO;
use App\Models\Document;
use App\Models\User;
use App\Repositories\DocumentRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class DocumentService
{
    private const PRIVATE_DISK = 'local';

    private const MIME_TO_EXTENSION = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];

    public function __construct(
        private readonly DocumentRepository $documents,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return Collection<int, Document>
     */
    public function listForUser(User $user): Collection
    {
        return $this->documents->listScopedForUser($user);
    }

    public function upload(User $actor, DocumentUploadDTO $dto): Document
    {
        $mimeType = (string) $dto->file->getMimeType();
        $safeExtension = self::MIME_TO_EXTENSION[$mimeType] ?? strtolower($dto->file->extension());
        $uuidFilename = Str::uuid()->toString().'.'.$safeExtension;
        $storagePath = 'documents/'.$uuidFilename;

        // Store on private 'local' disk (storage/app/private), never 'public'.
        Storage::disk(self::PRIVATE_DISK)->putFileAs(
            'documents',
            $dto->file,
            $uuidFilename,
        );

        $sanitizedOriginalName = preg_replace('/[^A-Za-z0-9._\-]/', '_', $dto->file->getClientOriginalName()) ?: $uuidFilename;

        return DB::transaction(function () use ($actor, $dto, $sanitizedOriginalName, $uuidFilename, $storagePath, $mimeType): Document {
            $document = $this->documents->create([
                'user_id' => $actor->id,
                'title' => $dto->title,
                'original_filename' => Str::limit($sanitizedOriginalName, 255, ''),
                'stored_filename' => $uuidFilename,
                'storage_path' => $storagePath,
                'mime_type' => $mimeType,
                'size_bytes' => (int) $dto->file->getSize(),
            ]);

            $this->auditLogger->log(
                actor: $actor,
                action: 'document.uploaded',
                objectType: 'document',
                objectId: $document->id,
                newValue: [
                    'title' => $document->title,
                    'mime_type' => $document->mime_type,
                    'size_bytes' => $document->size_bytes,
                ],
            );

            return $document;
        });
    }

    public function download(User $actor, Document $document): StreamedResponse
    {
        if (! Storage::disk(self::PRIVATE_DISK)->exists($document->storage_path)) {
            throw new NotFoundHttpException('Document file not found.');
        }

        $this->auditLogger->log(
            actor: $actor,
            action: 'document.downloaded',
            objectType: 'document',
            objectId: $document->id,
            newValue: ['mime_type' => $document->mime_type],
        );

        return Storage::disk(self::PRIVATE_DISK)->download(
            $document->storage_path,
            $document->original_filename,
            [
                'Content-Type' => $document->mime_type,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'no-store, private',
            ],
        );
    }
}
