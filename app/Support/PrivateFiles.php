<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Student documents and payment receipts live on the private disk
 * (storage/app/private), never under public/. They are streamed back only by
 * DocumentController after an authorization check.
 */
class PrivateFiles
{
    private const MIME_EXT = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
    ];

    /** @return array{path: string, mime: string, size: int, original_name: string} */
    public static function store(UploadedFile $file, string $folder): array
    {
        // The extension comes from the detected content type, never from the client file name.
        $mime = (string) $file->getMimeType();
        $ext = self::MIME_EXT[$mime] ?? null;
        if (! $ext) {
            throw new RuntimeException('File type not allowed.');
        }

        $folder = trim(preg_replace('#[^a-z0-9/\-]#', '', strtolower($folder)), '/') ?: 'misc';
        $path = $file->storeAs($folder, Str::random(40).'.'.$ext, 'local');
        if (! $path) {
            throw new RuntimeException('Could not save the file.');
        }

        $original = Str::limit(preg_replace('/[^\pL\pN ._\-()]/u', '', $file->getClientOriginalName()) ?: 'document.'.$ext, 150, '');

        return ['path' => $path, 'mime' => $mime, 'size' => (int) $file->getSize(), 'original_name' => $original];
    }

    public static function delete(?string $path): void
    {
        if ($path && ! str_contains($path, '..')) {
            Storage::disk('local')->delete($path);
        }
    }

    public static function rules(bool $required = true): array
    {
        return [$required ? 'required' : 'nullable', 'file', 'mimes:'.implode(',', config('platform.upload_mimes')), 'max:'.config('platform.upload_max_kb')];
    }
}
