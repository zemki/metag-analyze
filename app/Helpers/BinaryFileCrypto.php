<?php

namespace App\Helpers;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\EncryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * AES-GCM encryption for uploaded files, stored as raw bytes:
 * magic (4) + IV (12) + tag (16) + ciphertext.
 *
 * A file without a magic prefix holds Laravel's Crypt format, and the decrypt
 * methods read it too. The class runs no database queries, so it is safe on
 * both sides of the DatabaseBoundary.
 */
class BinaryFileCrypto
{
    /** Raw file bytes (MART uploads). */
    public const MAGIC_BINARY = 'MF01';

    /** A data URI, kept as header plus raw bytes (MeTag uploads). */
    public const MAGIC_DATA_URI = 'MF02';

    public const MAX_HEADER_LENGTH = 65535;

    private const MAGIC_LENGTH = 4;

    private const IV_LENGTH = 12;

    private const TAG_LENGTH = 16;

    public static function encryptBinary(#[\SensitiveParameter] string $plaintext): string
    {
        return self::encryptGcm($plaintext, self::MAGIC_BINARY);
    }

    public static function decryptBinary(#[\SensitiveParameter] string $blob): string
    {
        if (str_starts_with($blob, self::MAGIC_BINARY)) {
            return self::decryptGcm($blob, self::MAGIC_BINARY);
        }

        return Crypt::decrypt($blob);
    }

    public static function encryptDataUri(string $header, #[\SensitiveParameter] string $rawBytes): string
    {
        // The header length is stored in 2 bytes.
        if (strlen($header) > self::MAX_HEADER_LENGTH) {
            throw new EncryptException('Data URI header exceeds maximum length.');
        }

        return self::encryptGcm(pack('n', strlen($header)) . $header . $rawBytes, self::MAGIC_DATA_URI);
    }

    public static function decryptDataUri(#[\SensitiveParameter] string $blob): string
    {
        if (! str_starts_with($blob, self::MAGIC_DATA_URI)) {
            return Crypt::decrypt($blob);
        }

        $payload = self::decryptGcm($blob, self::MAGIC_DATA_URI);

        if (strlen($payload) < 2) {
            throw new DecryptException('The payload is invalid.');
        }

        $headerLength = unpack('n', substr($payload, 0, 2))[1];

        if (2 + $headerLength > strlen($payload)) {
            throw new DecryptException('The payload is invalid.');
        }

        $header = substr($payload, 2, $headerLength);
        $raw = substr($payload, 2 + $headerLength);

        return $header . ',' . base64_encode($raw);
    }

    private static function encryptGcm(#[\SensitiveParameter] string $plaintext, string $magic): string
    {
        $key = app('encrypter')->getKey();
        $cipher = self::cipherForKey($key);
        $iv = random_bytes(self::IV_LENGTH);
        $tag = '';

        // The magic is authenticated data, so one format cannot pass as the other.
        $ciphertext = openssl_encrypt($plaintext, $cipher, $key, OPENSSL_RAW_DATA, $iv, $tag, $magic, self::TAG_LENGTH);

        if ($ciphertext === false || strlen($tag) !== self::TAG_LENGTH) {
            throw new EncryptException('Could not encrypt the file.');
        }

        return $magic . $iv . $tag . $ciphertext;
    }

    private static function decryptGcm(#[\SensitiveParameter] string $blob, string $magic): string
    {
        // The length check also guarantees a full tag: GCM would accept a shorter one.
        if (strlen($blob) < self::MAGIC_LENGTH + self::IV_LENGTH + self::TAG_LENGTH) {
            throw new DecryptException('The payload is invalid.');
        }

        $iv = substr($blob, self::MAGIC_LENGTH, self::IV_LENGTH);
        $tag = substr($blob, self::MAGIC_LENGTH + self::IV_LENGTH, self::TAG_LENGTH);
        $ciphertext = substr($blob, self::MAGIC_LENGTH + self::IV_LENGTH + self::TAG_LENGTH);

        foreach (self::allKeys() as $key) {
            $plaintext = openssl_decrypt($ciphertext, self::cipherForKey($key), $key, OPENSSL_RAW_DATA, $iv, $tag, $magic);

            if ($plaintext !== false) {
                return $plaintext;
            }
        }

        throw new DecryptException('The payload is invalid.');
    }

    /**
     * The current key first, then APP_PREVIOUS_KEYS, so key rotation keeps
     * old files readable.
     *
     * @return array<int, string>
     */
    private static function allKeys(): array
    {
        $encrypter = app('encrypter');

        return method_exists($encrypter, 'getAllKeys') ? $encrypter->getAllKeys() : [$encrypter->getKey()];
    }

    private static function cipherForKey(#[\SensitiveParameter] string $key): string
    {
        return match (strlen($key)) {
            32 => 'aes-256-gcm',
            16 => 'aes-128-gcm',
            default => throw new \RuntimeException('Unsupported encryption key length.'),
        };
    }
}
