<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

final class PublicImageUrl
{
    public static function fromPath(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        if (self::isExternal($path)) {
            return $path;
        }

        if (self::isPublicAsset($path)) {
            return is_file(public_path(ltrim($path, '/'))) ? url($path) : null;
        }

        if (! Storage::disk('public')->exists($path)) {
            return null;
        }

        return url(Storage::disk('public')->url($path));
    }

    public static function isPublicAsset(string $path): bool
    {
        return str_starts_with($path, '/images/')
            && ! str_contains($path, '..')
            && ! str_contains($path, '\\');
    }

    public static function isExternal(string $path): bool
    {
        $scheme = parse_url($path, PHP_URL_SCHEME);

        return is_string($scheme)
            && in_array(strtolower($scheme), ['http', 'https'], true)
            && filter_var($path, FILTER_VALIDATE_URL) !== false;
    }
}
