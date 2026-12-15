<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Photos of people, vehicles and inspections. They are stored privately and only
 * reachable through signed links, which the API gives to signed-in staff.
 */
class PrivatePhoto
{
    /** Covers a shift, so a page left open keeps its photos. */
    private const LINK_HOURS = 12;

    /** Returns the path to save on the record, or null if storage refused the file. */
    public static function store(UploadedFile $file, string $folder): ?string
    {
        return $file->store($folder, ['disk' => 's3', 'visibility' => 'private']) ?: null;
    }

    public static function url(?string $path): ?string
    {
        return $path ? Storage::disk('s3')->temporaryUrl($path, now()->addHours(self::LINK_HOURS)) : null;
    }

    public static function delete(?string $path): void
    {
        if ($path) {
            Storage::disk('s3')->delete($path);
        }
    }
}
