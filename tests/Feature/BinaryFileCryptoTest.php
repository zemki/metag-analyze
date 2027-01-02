<?php

namespace Tests\Feature;

use App\Entry;
use App\Files;
use App\Helpers\BinaryFileCrypto;
use App\Http\Resources\Entry as EntryResource;
use App\Mart\MartFile;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\EncryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Uploaded files are stored as raw AES-GCM bytes (MF01 for MART, MF02 for
 * MeTag data URIs). Files in Laravel's Crypt format stay readable.
 */
class BinaryFileCryptoTest extends TestCase
{
    private const DATA_URI = 'data:audio/mp3;base64,SUQzBAAAAAAA';

    /** @var array<int, string> */
    private array $temporaryFiles = [];

    /** A project folder below storage/app that did not exist before the test. */
    private ?string $createdDirectory = null;

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        if ($this->createdDirectory !== null) {
            File::deleteDirectory($this->createdDirectory);
        }

        parent::tearDown();
    }

    /** @test */
    public function a_mart_file_is_stored_with_the_binary_magic()
    {
        $file = $this->storedMartFile('content');

        $this->assertStringStartsWith('MF01', Storage::get($file->storage_path));
    }

    /** @test */
    public function an_empty_mart_file_round_trips()
    {
        $file = $this->storedMartFile('');

        $this->assertSame('', $file->getDecryptedContent());
    }

    /** @test */
    public function a_large_binary_mart_file_round_trips()
    {
        $content = random_bytes(256 * 1024);

        $this->assertSame($content, $this->storedMartFile($content)->getDecryptedContent());
    }

    /** @test */
    public function a_mart_file_takes_little_more_disk_space_than_its_content()
    {
        $content = random_bytes(256 * 1024);

        $file = $this->storedMartFile($content);

        $this->assertLessThanOrEqual(strlen($content) + 64, Storage::size($file->storage_path));
    }

    /** @test */
    public function a_mart_file_in_the_crypt_format_is_still_readable()
    {
        $content = random_bytes(1024);
        $file = $this->storedMartFile('');
        Storage::put($file->storage_path, Crypt::encrypt($content));

        $this->assertSame($content, $file->getDecryptedContent());
    }

    /** @test */
    public function a_data_uri_is_stored_with_the_data_uri_magic()
    {
        $this->assertStringStartsWith('MF02', BinaryFileCrypto::encryptDataUri('data:audio/mp3;base64', 'bytes'));
    }

    /**
     * @test
     *
     * @dataProvider rawContents
     */
    public function a_data_uri_round_trips(string $raw)
    {
        $blob = BinaryFileCrypto::encryptDataUri('data:audio/mp3;base64', $raw);

        $this->assertSame('data:audio/mp3;base64,' . base64_encode($raw), BinaryFileCrypto::decryptDataUri($blob));
    }

    public static function rawContents(): array
    {
        return [
            'empty' => [''],
            'binary' => [random_bytes(256 * 1024)],
        ];
    }

    /** @test */
    public function a_data_uri_takes_little_more_disk_space_than_its_raw_bytes()
    {
        $raw = random_bytes(256 * 1024);

        $blob = BinaryFileCrypto::encryptDataUri('data:audio/mp3;base64', $raw);

        $this->assertLessThanOrEqual(strlen($raw) + 128, strlen($blob));
    }

    /** @test */
    public function the_longest_data_uri_header_round_trips()
    {
        $header = str_repeat('a', 65535);

        $blob = BinaryFileCrypto::encryptDataUri($header, '');

        $this->assertSame($header . ',', BinaryFileCrypto::decryptDataUri($blob));
    }

    /** @test */
    public function a_too_long_data_uri_header_is_refused()
    {
        $this->expectException(EncryptException::class);

        BinaryFileCrypto::encryptDataUri(str_repeat('a', 65536), '');
    }

    /** @test */
    public function the_upload_writer_stores_a_binary_data_uri_file()
    {
        $file = $this->uploadedFile($this->audioDataUri());

        $this->assertStringStartsWith('MF02', file_get_contents($file->path));
    }

    /** @test */
    public function the_upload_writer_keeps_the_data_uri()
    {
        $file = $this->uploadedFile($this->audioDataUri());

        $this->assertSame($this->audioDataUri(), BinaryFileCrypto::decryptDataUri(file_get_contents($file->path)));
    }

    /** @test */
    public function store_entry_file_refuses_a_too_long_header_without_leaving_plaintext()
    {
        $directory = storage_path('app/project' . $this->project->id);
        $this->createdDirectory = is_dir($directory) ? null : $directory;
        $this->case->update(['name' => 'crypto-long-header']);
        $entry = Entry::factory()->create(['case_id' => $this->case->id]);
        $longHeaderUri = 'data:audio/wav;' . str_repeat('a', BinaryFileCrypto::MAX_HEADER_LENGTH) . ';base64,' . explode(',', $this->audioDataUri(), 2)[1];

        $name = '';
        try {
            Files::storeEntryFile($longHeaderUri, 'audio', $this->project, $this->case, $entry, $name);
            $this->fail('Expected EncryptException was not thrown.');
        } catch (EncryptException) {
        }

        $filesDir = storage_path('app/project' . $this->project->id . '/files');
        $remaining = is_dir($filesDir) ? File::allFiles($filesDir) : [];
        $this->assertSame([], $remaining);
    }

    /** @test */
    public function update_entry_file_refuses_a_too_long_header_and_keeps_the_old_file()
    {
        $existing = $this->uploadedFile($this->audioDataUri());
        $entry = Entry::where('case_id', $this->case->id)->firstOrFail();
        $oldInputs = json_encode(['file' => $existing->id]);
        $longHeaderUri = 'data:audio/wav;' . str_repeat('a', BinaryFileCrypto::MAX_HEADER_LENGTH) . ';base64,' . explode(',', $this->audioDataUri(), 2)[1];

        $name = '';
        try {
            Files::updateEntryFile($longHeaderUri, 'audio', $this->project, $this->case, $entry, $name, $oldInputs);
            $this->fail('Expected EncryptException was not thrown.');
        } catch (EncryptException) {
        }

        $this->assertFileExists($existing->path);
        $this->assertNotNull(Files::find($existing->id));
    }

    /**
     * @test
     *
     * @dataProvider storedFormats
     */
    public function the_web_player_route_reads_the_file(string $format)
    {
        $file = $this->metagFile($format);

        $this->actingAs($this->user)
            ->getJson("/files/{$file->id}")
            ->assertJsonPath('data', self::DATA_URI);
    }

    /**
     * @test
     *
     * @dataProvider storedFormats
     */
    public function the_case_files_page_reads_the_file(string $format)
    {
        $this->metagFile($format);

        $response = $this->actingAs($this->user)->get("/cases/{$this->case->id}/files");

        $this->assertSame([self::DATA_URI], $response->viewData('files')->pluck('audiofile')->all());
    }

    /**
     * @test
     *
     * @dataProvider storedFormats
     */
    public function the_app_route_reads_the_file(string $format)
    {
        $file = $this->metagFile($format);

        $this->actingAs($this->user, 'api')
            ->getJson("/api/v2/files/{$file->id}")
            ->assertJsonPath('data', self::DATA_URI);
    }

    /**
     * @test
     *
     * @dataProvider storedFormats
     */
    public function the_entry_resource_reads_the_file(string $format)
    {
        $entry = Entry::factory()->create([
            'case_id' => $this->case->id,
            'inputs' => json_encode(['file' => $this->metagFile($format)->id]),
        ]);

        $resource = (new EntryResource($entry))->toArray(request());

        $this->assertSame(self::DATA_URI, $resource['file_object']['audiofile']);
    }

    public static function storedFormats(): array
    {
        return [
            'binary' => ['MF02'],
            'Crypt' => ['crypt'],
        ];
    }

    /** @test */
    public function a_binary_blob_opens_after_key_rotation()
    {
        $blob = BinaryFileCrypto::encryptBinary('content');

        $this->rotateKey(keepOldKey: true);

        $this->assertSame('content', BinaryFileCrypto::decryptBinary($blob));
    }

    /** @test */
    public function a_data_uri_blob_opens_after_key_rotation()
    {
        $blob = BinaryFileCrypto::encryptDataUri('data:audio/mp3;base64', 'content');

        $this->rotateKey(keepOldKey: true);

        $this->assertSame('data:audio/mp3;base64,' . base64_encode('content'), BinaryFileCrypto::decryptDataUri($blob));
    }

    /** @test */
    public function a_crypt_file_opens_after_key_rotation()
    {
        $blob = Crypt::encrypt('legacy-content');

        $this->rotateKey(keepOldKey: true);

        $this->assertSame('legacy-content', BinaryFileCrypto::decryptBinary($blob));
    }

    /**
     * @test
     *
     * @dataProvider changedMagicCases
     */
    public function a_changed_magic_byte_is_refused(string $method, string $corrupted)
    {
        $this->expectException(DecryptException::class);

        BinaryFileCrypto::$method($corrupted);
    }

    public static function changedMagicCases(): array
    {
        return [
            'binary' => ['decryptBinary', 'XF01' . str_repeat("\x00", 40)],
            'data URI' => ['decryptDataUri', 'XF02' . str_repeat("\x00", 40)],
        ];
    }

    /** @test */
    public function a_blob_does_not_open_without_its_key()
    {
        $blob = BinaryFileCrypto::encryptBinary('content');

        $this->rotateKey(keepOldKey: false);

        $this->expectException(DecryptException::class);

        BinaryFileCrypto::decryptBinary($blob);
    }

    /**
     * Offsets: 4 is the first IV byte, 16 the first tag byte, 32 the first
     * ciphertext byte.
     *
     * @test
     *
     * @dataProvider tamperedOffsets
     */
    public function a_changed_byte_is_detected(int $offset)
    {
        $blob = BinaryFileCrypto::encryptBinary('content');
        $blob[$offset] = $blob[$offset] ^ "\x01";

        $this->expectException(DecryptException::class);

        BinaryFileCrypto::decryptBinary($blob);
    }

    public static function tamperedOffsets(): array
    {
        return [
            'IV' => [4],
            'tag' => [16],
            'ciphertext' => [32],
        ];
    }

    /**
     * @test
     *
     * @dataProvider truncatedLengths
     */
    public function a_truncated_blob_is_refused(int $length)
    {
        $blob = substr(BinaryFileCrypto::encryptBinary('content'), 0, $length);

        $this->expectException(DecryptException::class);

        BinaryFileCrypto::decryptBinary($blob);
    }

    public static function truncatedLengths(): array
    {
        return [
            'only the magic' => [4],
            'part of the tag' => [31],
            'last byte missing' => [38],
        ];
    }

    /** @test */
    public function a_binary_blob_cannot_pass_as_a_data_uri_blob()
    {
        $blob = 'MF02' . substr(BinaryFileCrypto::encryptBinary('content'), 4);

        $this->expectException(DecryptException::class);

        BinaryFileCrypto::decryptDataUri($blob);
    }

    /** @test */
    public function a_data_uri_blob_cannot_pass_as_a_binary_blob()
    {
        $blob = 'MF01' . substr(BinaryFileCrypto::encryptDataUri('data:audio/mp3;base64', 'content'), 4);

        $this->expectException(DecryptException::class);

        BinaryFileCrypto::decryptBinary($blob);
    }

    /**
     * An unsaved model on a faked disk: storing and reading need no MART row.
     */
    private function storedMartFile(string $content): MartFile
    {
        Storage::fake();
        $file = new MartFile(['storage_path' => 'mart/crypto-test/file.mfile']);
        $file->storeEncrypted($content);

        return $file;
    }

    /**
     * A MeTag file row. The readers open its absolute path directly, so the
     * file is a real temporary one, not one on a faked disk.
     */
    private function metagFile(string $format): Files
    {
        $path = tempnam(sys_get_temp_dir(), 'mfile');
        $this->temporaryFiles[] = $path;

        file_put_contents($path, $format === 'MF02'
            ? BinaryFileCrypto::encryptDataUri('data:audio/mp3;base64', base64_decode('SUQzBAAAAAAA'))
            : encrypt(self::DATA_URI));

        return Files::create([
            'type' => 'file_',
            'path' => $path,
            'size' => filesize($path),
            'case_id' => $this->case->id,
        ]);
    }

    /**
     * Runs the real upload writer, which writes below storage/app. A project
     * folder that already exists can hold other files, so it is kept.
     */
    private function uploadedFile(string $dataUri): Files
    {
        $directory = storage_path('app/project' . $this->project->id);
        $this->createdDirectory = is_dir($directory) ? null : $directory;
        $this->case->update(['name' => 'crypto-writer-test']);
        $entry = Entry::factory()->create(['case_id' => $this->case->id]);

        $name = '';
        Files::storeEntryFile($dataUri, 'audio', $this->project, $this->case, $entry, $name);

        $file = Files::where('case_id', $this->case->id)->firstOrFail();
        $this->temporaryFiles[] = $file->path;

        return $file;
    }

    /**
     * A WAV file of two samples. Its base64 ends in "==", and the writer drops
     * the last character of an audio upload, so no audio byte is lost.
     */
    private function audioDataUri(): string
    {
        $wav = 'RIFF' . pack('V', 38) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 8000, 8000, 1, 8)
            . 'data' . pack('V', 2) . "\x80\x80";

        return 'data:audio/wav;base64,' . base64_encode($wav);
    }

    private function rotateKey(bool $keepOldKey): void
    {
        $cipher = config('app.cipher');
        $oldKeys = $keepOldKey ? [app('encrypter')->getKey()] : [];

        Crypt::swap((new Encrypter(Encrypter::generateKey($cipher), $cipher))->previousKeys($oldKeys));
    }
}
