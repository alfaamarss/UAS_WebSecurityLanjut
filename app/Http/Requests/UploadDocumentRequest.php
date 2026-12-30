<?php

namespace App\Http\Requests;

use App\DTO\DocumentUploadDTO;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class UploadDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Strict file validation:
     * - Allowed extensions: pdf, jpg, jpeg, png
     * - Allowed real MIME types (inspected via fileinfo): application/pdf, image/jpeg, image/png
     * - Max size: 2048 KB (2 MB)
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:2', 'max:150'],
            'file' => [
                'required',
                'file',
                'max:2048',
                'extensions:pdf,jpg,jpeg,png',
                'mimes:pdf,jpg,jpeg,png',
                'mimetypes:application/pdf,image/jpeg,image/png',
            ],
        ];
    }

    public function toDTO(): DocumentUploadDTO
    {
        $validated = $this->validated();

        /** @var UploadedFile $file */
        $file = $this->file('file');

        return new DocumentUploadDTO(
            title: trim((string) $validated['title']),
            file: $file,
        );
    }
}
