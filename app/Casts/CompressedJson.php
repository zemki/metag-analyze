<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * JSON stored as gzip bytes, for values that run to megabytes. The column must
 * be binary. A value without the gzip header is read as plain JSON.
 *
 * @implements CastsAttributes<mixed, mixed>
 */
class CompressedJson implements CastsAttributes
{
    public const GZIP_MAGIC = "\x1f\x8b";

    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_array($value)) {
            return $value;
        }

        if (is_string($value) && str_starts_with($value, self::GZIP_MAGIC)) {
            // The warning is suppressed because the exception below reports the failure.
            $decoded = @gzdecode($value);

            if ($decoded === false) {
                throw new \RuntimeException("Failed to decompress {$key} on " . get_class($model) . " #{$model->getKey()}.");
            }

            $value = $decoded;
        }

        return json_decode((string) $value, true, 512, JSON_THROW_ON_ERROR);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        // Null stays SQL NULL, so whereNotNull() keeps finding only rows with data.
        if ($value === null) {
            return null;
        }

        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $compressed = gzencode($json, 6);

        if ($compressed === false) {
            throw new \RuntimeException("Failed to compress {$key} on " . get_class($model) . '.');
        }

        return $compressed;
    }
}
