<?php

namespace App\Mart;

use App\Cases;
use App\Helpers\BinaryFileCrypto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * MartFile Model
 *
 * Represents uploaded files in MART questionnaire responses.
 *
 * File Types:
 * - 'photo': Images (jpeg, png, gif, webp, heic)
 * - 'video': Videos (mp4, quicktime, webm, 3gpp)
 * - 'audio': Audio (mpeg, mp4, wav, ogg, aac, flac, and the mp4, webm and 3gp
 *   containers that recordings arrive in)
 * - 'document': Documents (pdf, images)
 *
 * Files are stored encrypted in: storage/app/mart/project{id}/files/{case_id}/{uuid}.mfile
 */
class MartFile extends Model
{
    /**
     * The connection name for the model.
     */
    protected $connection = 'mart';

    /**
     * The table associated with the model.
     */
    protected $table = 'mart_files';

    /**
     * The primary key for the model.
     */
    protected $primaryKey = 'id';

    /**
     * The "type" of the primary key.
     */
    protected $keyType = 'string';

    /**
     * Indicates if the IDs are auto-incrementing.
     */
    public $incrementing = false;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'id',
        'mart_entry_id',
        'case_id',
        'project_id',
        'question_uuid',
        'file_type',
        'mime_type',
        'original_name',
        'storage_path',
        'size',
        'metadata',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'size' => 'integer',
        'metadata' => 'array',
    ];

    /**
     * Allowed MIME types per file type.
     */
    public const ALLOWED_MIME_TYPES = [
        'photo' => [
            'image/jpeg',
            'image/png',
            'image/gif',
            'image/webp',
            'image/heic',
            'image/heif',
        ],
        'video' => [
            'video/mp4',
            'video/quicktime',
            'video/webm',
            'video/3gpp',
            'video/x-msvideo',
        ],
        // The app's recordings arrive in mp4, webm, ogg or 3gp containers,
        // which the content check mostly reads as video. fileTypeForMime()
        // still picks video for those, because video comes first.
        'audio' => [
            'audio/mpeg',
            'audio/mp4',
            'audio/wav',
            'audio/x-wav',
            'audio/ogg',
            'audio/aac',
            'audio/x-hx-aac-adts',
            'audio/x-m4a',
            'audio/webm',
            'audio/flac',
            'audio/x-flac',
            'video/mp4',
            'video/webm',
            'video/3gpp',
        ],
        'document' => [
            'application/pdf',
            'image/jpeg',
            'image/png',
        ],
    ];

    /**
     * File extensions per MIME type.
     */
    public const MIME_TO_EXTENSION = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/heic' => 'heic',
        'image/heif' => 'heif',
        'video/mp4' => 'mp4',
        'video/quicktime' => 'mov',
        'video/webm' => 'webm',
        'video/3gpp' => '3gp',
        'video/x-msvideo' => 'avi',
        'audio/mpeg' => 'mp3',
        'audio/mp4' => 'm4a',
        'audio/wav' => 'wav',
        'audio/x-wav' => 'wav',
        'audio/ogg' => 'ogg',
        'audio/aac' => 'aac',
        'audio/x-hx-aac-adts' => 'aac',
        'audio/x-m4a' => 'm4a',
        'audio/webm' => 'webm',
        'audio/flac' => 'flac',
        'audio/x-flac' => 'flac',
        'application/pdf' => 'pdf',
    ];

    /**
     * The extensions a fileUpload question can allow, in the editor's order:
     * those whose real files pass the content check against
     * ALLOWED_MIME_TYPES, one upload test each in MartFileUploadTest. Not
     * .svg: an inline SVG can run script on our origin.
     * FILE_UPLOAD_FORMATS in AddEditQuestionnaireDialog.vue lists the same.
     */
    public const FILE_UPLOAD_EXTENSIONS = [
        '.jpg', '.jpeg', '.png', '.gif', '.webp', '.heic', '.heif',
        '.pdf',
        '.mp4', '.mov', '.webm', '.3gp', '.avi',
        '.mp3', '.m4a', '.ogg', '.flac', '.wav', '.aac',
    ];

    /**
     * Maximum file size in bytes (50MB).
     */
    public const MAX_FILE_SIZE = 50 * 1024 * 1024;

    /**
     * Maximum file size expressed in kilobytes (for Laravel's `max:` validation rule).
     */
    public static function maxSizeInKilobytes(): int
    {
        return (int) (self::MAX_FILE_SIZE / 1024);
    }

    /**
     * A fileUpload format as the app matches it: "." plus the lowercased
     * extension, so " PDF", "pdf" and ".pdf" are all ".pdf". Null for
     * anything that isn't a string with an extension in it.
     */
    public static function normaliseFileFormat(mixed $format): ?string
    {
        if (! is_string($format)) {
            return null;
        }

        $extension = ltrim(strtolower(trim($format)), '.');

        return $extension === '' ? null : '.' . $extension;
    }

    /**
     * Boot function to auto-generate UUID.
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = (string) Str::uuid();
            }
        });
    }

    /**
     * Get the MART entry this file belongs to.
     */
    public function martEntry(): BelongsTo
    {
        return $this->belongsTo(MartEntry::class, 'mart_entry_id');
    }

    /**
     * Get the case from main database.
     * Note: Cross-database query.
     */
    public function case(): ?Cases
    {
        return Cases::find($this->case_id);
    }

    /**
     * Scope to get files for a specific case.
     */
    public function scopeForCase($query, $caseId)
    {
        return $query->where('case_id', $caseId);
    }

    /**
     * Scope to get files for a specific entry.
     */
    public function scopeForEntry($query, $entryId)
    {
        return $query->where('mart_entry_id', $entryId);
    }

    /**
     * Scope to get files for a specific question.
     */
    public function scopeForQuestion($query, $questionUuid)
    {
        return $query->where('question_uuid', $questionUuid);
    }

    /**
     * Scope to get unlinked files (not yet attached to an entry).
     */
    public function scopeUnlinked($query)
    {
        return $query->whereNull('mart_entry_id');
    }

    /**
     * Generate storage path for a file.
     */
    public static function generateStoragePath(int $projectId, int $caseId, string $uuid): string
    {
        return "mart/project{$projectId}/files/{$caseId}/{$uuid}.mfile";
    }

    /**
     * Store encrypted file content.
     *
     * @param string $content Raw file content (decoded from base64)
     * @return bool
     */
    public function storeEncrypted(string $content): bool
    {
        return Storage::put($this->storage_path, BinaryFileCrypto::encryptBinary($content));
    }

    /**
     * Retrieve and decrypt file content.
     *
     * @return string|null Raw file content
     */
    public function getDecryptedContent(): ?string
    {
        if (!Storage::exists($this->storage_path)) {
            return null;
        }

        $encrypted = Storage::get($this->storage_path);
        if ($encrypted === null) {
            return null;
        }

        return BinaryFileCrypto::decryptBinary($encrypted);
    }

    /**
     * Delete the stored file.
     *
     * @return bool
     */
    public function deleteFile(): bool
    {
        if (Storage::exists($this->storage_path)) {
            return Storage::delete($this->storage_path);
        }

        return true;
    }

    /**
     * Check if a MIME type is allowed for a file type.
     *
     * @param string $fileType photo, video, audio, document
     * @param string $mimeType The MIME type to check
     * @return bool
     */
    public static function isAllowedMimeType(string $fileType, string $mimeType): bool
    {
        $allowedTypes = self::ALLOWED_MIME_TYPES[$fileType] ?? [];

        return in_array($mimeType, $allowedTypes, true);
    }

    /**
     * Infer the file_type bucket (photo, video, audio, document) from a MIME type.
     *
     * Returns null if the MIME is not in the whitelist. When a MIME type appears
     * in multiple buckets (e.g. image/jpeg is listed under both photo and document),
     * the first match wins, following the order declared in ALLOWED_MIME_TYPES.
     *
     * @param  string  $mimeType
     * @return string|null
     */
    public static function fileTypeForMime(string $mimeType): ?string
    {
        foreach (self::ALLOWED_MIME_TYPES as $fileType => $allowedMimes) {
            if (in_array($mimeType, $allowedMimes, true)) {
                return $fileType;
            }
        }

        return null;
    }

    /**
     * Detect MIME type from file content.
     *
     * @param string $content Raw file content
     * @return string|null
     */
    public static function detectMimeType(string $content): ?string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);

        return $finfo->buffer($content) ?: null;
    }

    /**
     * Get file extension from MIME type.
     *
     * @param string $mimeType
     * @return string
     */
    public static function getExtensionFromMime(string $mimeType): string
    {
        return self::MIME_TO_EXTENSION[$mimeType] ?? 'bin';
    }

    /**
     * Link this file to a MART entry, and to the question it answers when
     * one is given.
     *
     * @param int $entryId
     * @param  string|null  $questionUuid  The question the file answers; null keeps the stored one
     * @return bool
     */
    public function linkToEntry(int $entryId, ?string $questionUuid = null): bool
    {
        $this->mart_entry_id = $entryId;
        if ($questionUuid !== null) {
            $this->question_uuid = $questionUuid;
        }

        return $this->save();
    }
}
