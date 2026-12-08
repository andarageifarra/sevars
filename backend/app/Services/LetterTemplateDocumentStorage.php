<?php

namespace App\Services;

use App\Models\LetterTemplate;
use App\Models\OutgoingLetter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use ZipArchive;

class LetterTemplateDocumentStorage
{
    private const DIRECTORY = 'templates/uploads';

    public function __construct(private readonly OutgoingLetterTemplateProcessor $templateProcessor) {}

    /**
     * @return array{path: string, original_name: string, placeholders: list<string>}
     */
    public function store(UploadedFile $file, string $field): array
    {
        $this->validateDocx($file, $field);
        $sourcePath = $file->getRealPath();
        if (! is_string($sourcePath)) {
            throw ValidationException::withMessages([
                $field => 'Berkas DOCX tidak dapat dibaca.',
            ]);
        }
        $placeholders = $this->templateProcessor->placeholders($sourcePath);
        $originalName = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $filename = Str::uuid().'.docx';
        $path = $file->storeAs(self::DIRECTORY, $filename, 'local');
        if (! is_string($path)) {
            throw new RuntimeException('Template Word tidak dapat disimpan.');
        }

        return [
            'path' => $path,
            'original_name' => $originalName,
            'placeholders' => $placeholders,
        ];
    }

    public function validateDocx(UploadedFile $file, string $field): void
    {
        $zip = new ZipArchive;
        if ($zip->open($file->getRealPath()) !== true) {
            throw ValidationException::withMessages([
                $field => 'Berkas harus berupa dokumen DOCX yang valid.',
            ]);
        }

        try {
            $contentTypes = $zip->getFromName('[Content_Types].xml');
            $hasDocument = $zip->locateName('word/document.xml') !== false;
            if (! is_string($contentTypes)
                || ! $hasDocument
                || ! str_contains($contentTypes, 'wordprocessingml.document.main+xml')) {
                throw ValidationException::withMessages([
                    $field => 'Berkas harus berupa dokumen DOCX yang valid.',
                ]);
            }
        } finally {
            $zip->close();
        }
    }

    public function absolutePath(?string $path): ?string
    {
        if ($path === null || ! str_starts_with($path, self::DIRECTORY.'/')) {
            return null;
        }

        $disk = Storage::disk('local');
        $root = realpath($disk->path(self::DIRECTORY));
        $absolutePath = realpath($disk->path($path));
        if ($root === false || $absolutePath === false || ! is_file($absolutePath)) {
            return null;
        }

        $normalizedRoot = rtrim(str_replace('\\', '/', $root), '/').'/';
        $normalizedPath = str_replace('\\', '/', $absolutePath);
        if (! str_starts_with($normalizedPath, $normalizedRoot)
            || strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION)) !== 'docx') {
            return null;
        }

        return $absolutePath;
    }

    public function delete(?string $path): void
    {
        if ($this->absolutePath($path) !== null) {
            Storage::disk('local')->delete($path);
        }
    }

    public function deleteIfOrphaned(?string $path, ?int $exceptTemplateId = null): void
    {
        if ($path === null || $this->absolutePath($path) === null) {
            return;
        }

        $referencedByTemplate = LetterTemplate::query()
            ->when($exceptTemplateId !== null, fn ($query) => $query->whereKeyNot($exceptTemplateId))
            ->get(['metadata'])
            ->contains(function (LetterTemplate $template) use ($path): bool {
                $metadata = $template->metadata ?? [];
                $paths = [
                    $metadata['word_template_path'] ?? null,
                    ...array_values($metadata['word_template_variant_paths'] ?? []),
                ];

                return in_array($path, $paths, true);
            });

        if ($referencedByTemplate || OutgoingLetter::query()->where('template_source_path', $path)->exists()) {
            return;
        }

        $this->delete($path);
    }
}
