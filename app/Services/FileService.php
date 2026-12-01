<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

class FileService
{
    /**
     * Delete a file from a given path in the public disk.
     *
     * @param string $path     The folder path relative to the disk (e.g., 'documents')
     * @param string $filename The file name to delete
     * @return bool            True if deleted, false otherwise
     */
    public static function delete(string $path, string $filename): bool
    {
        $cleanName = basename($filename);
        if ($cleanName === '' || $cleanName === '.' || $cleanName === '..') {
            return false;
        }

        $filePath = trim($path, '/') . '/' . $cleanName;

        if (Storage::disk('public')->exists($filePath)) {
            return Storage::disk('public')->delete($filePath);
        }

        return false;
    }

    /**
     * Validate an uploaded file's extension against an allowlist and return a safe stored filename.
     */
    public static function safeUploadName(UploadedFile $file, array $allowedExtensions): string
    {
        $allowed = array_map('strtolower', $allowedExtensions);
        $clientExt = strtolower((string) $file->getClientOriginalExtension());
        $guessedExt = strtolower((string) ($file->extension() ?: ''));

        if ($clientExt === '' || !in_array($clientExt, $allowed, true)) {
            throw new InvalidArgumentException('Tipe file tidak diizinkan.');
        }

        // Prevent executable/script payloads disguised with an allowed extension.
        $dangerousMimes = ['php', 'phtml', 'phar', 'sh', 'bash', 'exe', 'cgi', 'pl', 'py', 'html', 'htm', 'svg'];
        if ($guessedExt !== '' && in_array($guessedExt, $dangerousMimes, true) && !in_array($guessedExt, $allowed, true)) {
            throw new InvalidArgumentException('Konten file tidak sesuai dengan tipe yang diizinkan.');
        }

        $rawBase = pathinfo((string) $file->getClientOriginalName(), PATHINFO_FILENAME);
        $cleanBase = preg_replace('/[^A-Za-z0-9._-]+/', '_', $rawBase) ?? 'file';
        $cleanBase = trim($cleanBase, '._-');
        if ($cleanBase === '') {
            $cleanBase = 'file';
        }
        $cleanBase = Str::limit($cleanBase, 80, '');

        return time() . '_' . Str::random(6) . '_' . $cleanBase . '.' . $clientExt;
    }

    /**
     * Resolve an existing file inside storage/app/public/{folder} safely without path traversal.
     */
    public static function safePublicPath(string $folder, ?string $filename): ?string
    {
        $cleanName = basename((string) $filename);
        if ($cleanName === '' || $cleanName === '.' || $cleanName === '..') {
            return null;
        }

        $baseDir = realpath(storage_path('app/public/' . trim($folder, '/')));
        if ($baseDir === false) {
            return null;
        }

        $resolved = realpath($baseDir . DIRECTORY_SEPARATOR . $cleanName);
        if ($resolved === false || !str_starts_with($resolved, $baseDir . DIRECTORY_SEPARATOR) || !is_file($resolved)) {
            return null;
        }

        return $resolved;
    }
}
