<?php

declare(strict_types=1);

namespace OwnPass\Icons;

final class Icon
{
    public function __construct(public readonly string $type, public readonly string $bytes)
    {
    }

    /** An icon when the bytes are a raster image, told by how they start. SVG is left out: it can carry script. */
    public static function fromBytes(string $bytes): ?self
    {
        $type = match (true) {
            str_starts_with($bytes, "\x89PNG\r\n\x1a\n") => 'image/png',
            str_starts_with($bytes, "\x00\x00\x01\x00") => 'image/x-icon',
            str_starts_with($bytes, 'GIF87a'), str_starts_with($bytes, 'GIF89a') => 'image/gif',
            str_starts_with($bytes, "\xFF\xD8\xFF") => 'image/jpeg',
            str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP' => 'image/webp',
            default => null,
        };

        return $type === null ? null : new self($type, $bytes);
    }
}
