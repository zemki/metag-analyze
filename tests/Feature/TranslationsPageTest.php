<?php

namespace Tests\Feature;

use App\Filament\Pages\Translations;
use App\Role;
use App\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * The admin's Translations page downloads the spreadsheet of interface texts
 * and turns an uploaded, filled-in spreadsheet into the stored translations.
 */
class TranslationsPageTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'translations-page-'.uniqid();
        File::makeDirectory($this->dir, 0755, true);
        config(['app.translations_path' => $this->dir]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    public function test_an_admin_can_open_the_page(): void
    {
        $this->actingAs($this->admin())->get('/admin/translations')->assertOk();
    }

    public function test_a_researcher_cannot_open_the_page(): void
    {
        $this->actingAs($this->user)->get('/admin/translations')->assertForbidden();
    }

    public function test_the_download_is_the_spreadsheet(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(Translations::class)
            ->callAction('download', ['locale' => 'de'])
            ->assertFileDownloaded('interface-texts-de.xlsx');
    }

    public function test_an_upload_writes_the_translations_to_storage(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(Translations::class)
            ->callAction('upload', ['locale' => 'de', 'file' => $this->filledSheet(['Interface language' => 'Sprache der Oberfläche'])])
            ->assertHasNoActionErrors();

        $this->assertSame(['Interface language' => 'Sprache der Oberfläche'], json_decode(File::get($this->dir.'/de.json'), true));
    }

    public function test_an_upload_requires_a_file(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(Translations::class)
            ->callAction('upload', ['locale' => 'de'])
            ->assertHasActionErrors(['file' => 'required']);
    }

    private function admin(): User
    {
        $role = Role::firstOrCreate(['name' => 'admin'], ['description' => 'Admin']);
        $admin = User::factory()->create();
        $admin->roles()->sync([$role->id]);

        return $admin;
    }

    private function filledSheet(array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([['English', 'Deutsch'], ...array_map(null, array_keys($rows), array_values($rows))]);
        $path = $this->dir.'/filled.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return UploadedFile::fake()->createWithContent('filled.xlsx', File::get($path));
    }
}
