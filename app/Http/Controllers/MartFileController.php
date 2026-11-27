<?php

namespace App\Http\Controllers;

use App\Cases;
use App\Mart\MartFile;
use App\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class MartFileController extends Controller
{
    /**
     * Upload a file
     *
     * Accepts either multipart/form-data (field: `file`) or a JSON body with
     * base64-encoded content. When `file_type` is omitted or `file`, it is
     * inferred from the detected MIME type. Only the participant who owns the
     * case can upload to it. Files are uploaded before submission, then
     * referenced by UUID in the submit.
     *
     * @throws \Illuminate\Auth\AuthenticationException
     */
    public function store(Request $request, Cases $case): JsonResponse
    {
        // The app uploads to the case check-access returned for the bearer's
        // account, so a case of anyone else is refused.
        $userId = $request->user()?->id;
        if ($userId === null || (int) $case->user_id !== (int) $userId) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied to this case',
                'hint' => 'Upload to the case that check-access returned for the account the bearer token belongs to.',
            ], 403);
        }

        $isMultipart = $request->hasFile('file');

        $request->validate([
            'question_uuid' => 'nullable|string', // Optional - can link later
            // "file" is what the app sends for a fileUpload question: any bucket.
            'file_type' => 'nullable|in:file,' . implode(',', array_keys(MartFile::ALLOWED_MIME_TYPES)),
            'file' => $isMultipart
                ? 'required|file|max:' . MartFile::maxSizeInKilobytes()
                : 'required|string', // base64
            'original_name' => 'nullable|string|max:255',
        ]);

        // Verify case belongs to a valid project
        $project = $case->project;
        if (!$project) {
            return response()->json([
                'success' => false,
                'message' => 'Project not found for this case',
            ], 404);
        }

        // Verify this is a MART project
        if (!$project->isMartProject()) {
            return response()->json([
                'success' => false,
                'message' => 'File uploads are only supported for MART projects',
            ], 400);
        }

        if ($isMultipart) {
            $uploadedFile = $request->file('file');
            $fileContent = file_get_contents($uploadedFile->getRealPath());
            $originalName = $request->original_name ?? $uploadedFile->getClientOriginalName();
        } else {
            $fileContent = base64_decode($request->file, true);
            if ($fileContent === false) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid base64 encoded file content',
                ], 400);
            }
            $originalName = $request->original_name;
        }

        // Validate file size (50MB max)
        $fileSize = strlen($fileContent);
        if ($fileSize > MartFile::MAX_FILE_SIZE) {
            return response()->json([
                'success' => false,
                'message' => 'File exceeds maximum size of 50MB',
                'max_size_bytes' => MartFile::MAX_FILE_SIZE,
                'actual_size_bytes' => $fileSize,
            ], 422);
        }

        // Detect actual MIME type from content
        $detectedMimeType = MartFile::detectMimeType($fileContent);
        if (!$detectedMimeType) {
            return response()->json([
                'success' => false,
                'message' => 'Could not detect file MIME type',
            ], 400);
        }

        // Resolve file_type: use explicit value if provided, else infer from
        // MIME. "file" names no bucket, so it's inferred too.
        $explicitFileType = $request->file_type === 'file' ? null : $request->file_type;
        $fileType = $explicitFileType ?? MartFile::fileTypeForMime($detectedMimeType);
        if (!$fileType) {
            return response()->json([
                'success' => false,
                'message' => "MIME type '{$detectedMimeType}' is not in the allowed whitelist",
            ], 422);
        }

        // Only re-validate when the client supplied an explicit bucket —
        // inferred buckets are already proven correct by fileTypeForMime().
        if ($explicitFileType && !MartFile::isAllowedMimeType($fileType, $detectedMimeType)) {
            return response()->json([
                'success' => false,
                'message' => "MIME type '{$detectedMimeType}' is not allowed for file type '{$fileType}'",
                'allowed_types' => MartFile::ALLOWED_MIME_TYPES[$fileType] ?? [],
            ], 422);
        }

        // Generate UUID and storage path
        $fileId = (string) \Illuminate\Support\Str::uuid();
        $storagePath = MartFile::generateStoragePath($project->id, $case->id, $fileId);

        // Create the MartFile record
        $martFile = new MartFile([
            'id' => $fileId,
            'case_id' => $case->id,
            'project_id' => $project->id,
            'question_uuid' => $request->question_uuid,
            'file_type' => $fileType,
            'mime_type' => $detectedMimeType,
            'original_name' => $originalName,
            'storage_path' => $storagePath,
            'size' => $fileSize,
            'metadata' => $this->extractMetadata($fileContent, $fileType, $detectedMimeType),
        ]);

        // Store encrypted file
        if (!$martFile->storeEncrypted($fileContent)) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to store file',
            ], 500);
        }

        // Save the record
        $martFile->save();

        Log::info('MART file uploaded', [
            'file_id' => $martFile->id,
            'case_id' => $case->id,
            'project_id' => $project->id,
            'file_type' => $fileType,
            'mime_type' => $detectedMimeType,
            'size' => $fileSize,
            'upload_mode' => $isMultipart ? 'multipart' : 'base64',
        ]);

        return response()->json([
            'success' => true,
            'file_id' => $martFile->id,
            'fileUrl' => route('mobile.files.show', $martFile->id, false),
            'file_type' => $martFile->file_type,
            'mime_type' => $martFile->mime_type,
            'size' => $martFile->size,
        ], 201);
    }

    /**
     * Retrieve a file by ID.
     *
     * @throws \Illuminate\Auth\AuthenticationException
     */
    public function show(Request $request, string $martFileId): \Symfony\Component\HttpFoundation\Response
    {
        $martFile = MartFile::find($martFileId);
        if (!$martFile) {
            return response()->json([
                'success' => false,
                'message' => 'File not found',
            ], 404);
        }

        // Verify the authenticated user has access to this file
        // The user should have a case linked to the same project
        $user = $request->user();
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Authentication required',
            ], 401);
        }

        // A participant reads only the files of their own case.
        $hasAccess = Cases::where('id', $martFile->case_id)
            ->where('user_id', $user->id)
            ->exists();

        // Also allow project owners/team members via policy
        if (!$hasAccess) {
            $project = Project::find($martFile->project_id);
            if ($project) {
                try {
                    $this->authorize('view', $project);
                    $hasAccess = true;
                } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
                    // User doesn't have policy-based access either
                }
            }
        }

        if (!$hasAccess) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied to this file',
            ], 403);
        }

        return $this->fileResponse($martFile);
    }

    /**
     * Download a file for researchers
     *
     * Web route for the project's researchers (session login), linked from
     * the case page and the Files sheet of the export.
     */
    public function download(Project $project, string $martFileId): \Symfony\Component\HttpFoundation\Response
    {
        $this->authorize('view', $project);

        $martFile = MartFile::where('project_id', $project->id)->find($martFileId);
        if (!$martFile) {
            abort(404);
        }

        return $this->fileResponse($martFile);
    }

    /**
     * The decrypted file, shown inline under its original name.
     */
    private function fileResponse(MartFile $martFile): \Symfony\Component\HttpFoundation\Response
    {
        $content = $martFile->getDecryptedContent();
        if ($content === null) {
            return response()->json([
                'success' => false,
                'message' => 'File not found or could not be decrypted',
            ], 404);
        }

        // Determine filename for download
        $extension = MartFile::getExtensionFromMime($martFile->mime_type);
        $filename = $martFile->original_name ?? "file-{$martFile->id}.{$extension}";

        // Return file with appropriate headers.
        // Content-Disposition is built via ResponseHeaderBag::makeDisposition() so the
        // user-controlled `original_name` is safely quoted and non-ASCII names are
        // RFC 5987-encoded (filename*=UTF-8''...) — same pattern Laravel uses in
        // ResponseFactory::download() / streamDownload().
        $response = response($content)
            ->header('Content-Type', $martFile->mime_type)
            ->header('Content-Length', $martFile->size)
            ->header('Cache-Control', 'private, max-age=3600')
            ->header('X-Content-Type-Options', 'nosniff');

        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            ResponseHeaderBag::DISPOSITION_INLINE,
            $filename,
            str_replace('%', '', Str::ascii($filename))
        ));

        return $response;
    }

    /**
     * Delete a file
     *
     * Only files that have not yet been linked to an entry can be deleted.
     * Returns 400 if the file is already attached to a submission.
     *
     * @throws \Illuminate\Auth\AuthenticationException
     */
    public function destroy(Request $request, string $martFileId): JsonResponse
    {
        $martFile = MartFile::find($martFileId);
        if (!$martFile) {
            return response()->json([
                'success' => false,
                'message' => 'File not found',
            ], 404);
        }

        // Verify access
        $user = $request->user();
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Authentication required',
            ], 401);
        }

        // Check if file is linked to an entry - cannot delete if already submitted
        if ($martFile->mart_entry_id !== null) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete file that has been submitted',
            ], 400);
        }

        // Verify the user owns the case for this file
        $case = Cases::where('id', $martFile->case_id)
            ->where('user_id', $user->id)
            ->first();

        if (!$case) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied to this file',
            ], 403);
        }

        // Delete the file from storage
        $martFile->deleteFile();

        // Delete the record
        $martFile->delete();

        Log::info('MART file deleted', [
            'file_id' => $martFile->id,
            'case_id' => $martFile->case_id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'File deleted successfully',
        ]);
    }

    /**
     * Extract metadata from file content.
     */
    private function extractMetadata(string $content, string $fileType, string $mimeType): array
    {
        $metadata = [
            'extracted_at' => now()->toIso8601String(),
        ];

        // For images, try to get dimensions
        if ($fileType === 'photo') {
            $imageInfo = @getimagesizefromstring($content);
            if ($imageInfo) {
                $metadata['width'] = $imageInfo[0];
                $metadata['height'] = $imageInfo[1];
            }
        }

        // Note: Video/audio duration extraction would require ffprobe
        // which may not be available on all systems. Skip for now.

        return $metadata;
    }

    /**
     * Link uploaded files to a MART entry after submission.
     * Called from MartApiController::submitEntry
     *
     * The app uploads every file with the zero question UUID, so linking
     * replaces it with the question the file answers.
     *
     * @param array $fileIds Array of file UUIDs
     * @param int $entryId The MART entry ID
     * @param int $caseId The case ID for verification
     * @param  string|null  $questionUuid  The question the files answer
     * @return array Results with success/error info
     */
    public static function linkFilesToEntry(array $fileIds, int $entryId, int $caseId, ?string $questionUuid = null): array
    {
        $results = [
            'linked' => [],
            'errors' => [],
        ];

        foreach ($fileIds as $fileId) {
            $file = MartFile::find($fileId);

            if (!$file) {
                $results['errors'][] = "File {$fileId} not found";
                continue;
            }

            if ($file->case_id !== $caseId) {
                $results['errors'][] = "File {$fileId} does not belong to this case";
                continue;
            }

            if ($file->mart_entry_id !== null) {
                $results['errors'][] = "File {$fileId} is already linked to an entry";
                continue;
            }

            $file->linkToEntry($entryId, $questionUuid);
            $results['linked'][] = $fileId;
        }

        return $results;
    }
}
