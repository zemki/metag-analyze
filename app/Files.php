<?php

namespace App;

use App\Helpers\BinaryFileCrypto;
use File;
use Helper;
use Illuminate\Contracts\Encryption\EncryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Image;

class Files extends Model
{
    /**
     * @var string
     */
    protected $table = 'files_cases';

    /**
     * @var array
     */
    protected $fillable = [
        'type', 'path', 'size', 'case_id',
    ];

    /**
     * @return mixed
     */
    public static function occupiedStorage()
    {
        return Files::all()->sum('size');
    }

    public static function storeEntryFile($file, $type, Project $project, Cases $case, Entry $entry, &$name): void
    {
        $arr = explode(',', $file, 2);
        self::assertDataUriHeaderLength($arr[0]);

        $name = 'interview_' . $case->name . date('dmyhis');
        $projectPath = storage_path('app/project' . $project->id . '/files/');
        $extension = Helper::extension($file);
        $notEncryptedContent = $projectPath . $name . '.' . $extension;
        File::isDirectory($projectPath) or File::makeDirectory($projectPath, 0775, true, true);
        if ($type === 'audio') {
            file_put_contents($notEncryptedContent, base64_decode(substr($arr[1], 0, -1)));
        }
        self::SaveEncryptedFile($project, $name, $arr, $notEncryptedContent, $encryptedPath);
        self::SaveFileDbRecord($case->id, $name, $projectPath, $encryptedPath, $entry);
    }

    public static function updateEntryFile($file, $type, Project $project, Cases $case, Entry $entry, &$name, $oldInputs): void
    {
        $arr = explode(',', $file, 2);
        self::assertDataUriHeaderLength($arr[0]);

        $oldInputs = json_decode($oldInputs);
        if (property_exists($oldInputs, 'file')) {
            $existingFile = Files::where('id', '=', $oldInputs->file)->first();
            File::delete($existingFile->path);
            $existingFile->delete();
        }

        $name = 'interview_' . $case->name . date('dmyhis');
        $projectPath = storage_path('app/project' . $project->id . '/files/');
        $extension = Helper::extension($file);
        $notEncryptedContent = $projectPath . $name . '.' . $extension;
        File::isDirectory($projectPath) or File::makeDirectory($projectPath, 0775, true, true);
        if ($type === 'audio') {
            file_put_contents($notEncryptedContent, base64_decode(substr($arr[1], 0, -1)));
        } else {
        }

        self::SaveEncryptedFile($project, $name, $arr, $notEncryptedContent, $encryptedPath);
        self::SaveFileDbRecord($case->id, $name, $projectPath, $encryptedPath, $entry);
    }

    private static function assertDataUriHeaderLength(string $header): void
    {
        if (strlen($header) > BinaryFileCrypto::MAX_HEADER_LENGTH) {
            throw new EncryptException('Data URI header exceeds maximum length.');
        }
    }

    private static function SaveEncryptedFile(Project $project, &$name, array $arr, string $notEncryptedContent, &$encryptedPath): void
    {
        $base64firstpart = $arr[0];
        $encryptedPath = 'project' . $project->id . '/files/' . $name . '.mfile';

        try {
            $encryptedContent = BinaryFileCrypto::encryptDataUri($base64firstpart, file_get_contents($notEncryptedContent));
            if (! Storage::put($encryptedPath, $encryptedContent)) {
                throw new EncryptException('Could not write encrypted file.');
            }
        } finally {
            // Delete the plaintext temp file even when encryption or storage fails.
            if (is_file($notEncryptedContent)) {
                File::delete($notEncryptedContent);
            }
        }
    }

    private static function SaveFileDbRecord($caseid, &$name, string $projectPath, string $encryptedPath, Entry $entry): void
    {
        $file_interview = new Files;
        // write here if audio or image
        $file_interview->type = 'file_';
        $file_interview->path = $projectPath . $name . '.mfile';
        if (is_file(storage_path('app/' . $encryptedPath))) {
            $file_interview->size = File::size(storage_path('app/' . $encryptedPath));
        } else {
            $file_interview->size = 0;
        }
        $file_interview->case_id = $caseid;
        $file_interview->save();
        $entry->update(
            [
                'inputs->file' => $file_interview->id,
            ],
        );
    }

    /**
     * @return BelongsTo
     */
    public function case()
    {
        return $this->belongsTo(Cases::class);
    }
}
