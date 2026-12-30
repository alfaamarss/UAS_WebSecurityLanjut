<?php

namespace App\DTO;

use Illuminate\Http\UploadedFile;

final readonly class DocumentUploadDTO
{
    public function __construct(
        public string $title,
        public UploadedFile $file,
    ) {}
}
