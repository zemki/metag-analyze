<?php

namespace Tests\Feature;

use App\Helpers\InterfaceTranslations;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;
use Throwable;

/**
 * An uploaded spreadsheet is outside input: some translations are printed
 * without escaping (v-html, HtmlString), and the locale names a file.
 */
class TranslationImportSafetyTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'translation-safety-'.uniqid();
        File::makeDirectory($this->dir.'/code', 0755, true);
        File::makeDirectory($this->dir.'/lang', 0755, true);
        $this->app->useLangPath($this->dir.'/lang');
        config(['app.translations_path' => $this->dir.'/storage']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    public function test_a_translation_with_markup_the_english_lacks_is_refused(): void
    {
        $this->code("trans('Cancel')");

        $this->importRows(['Cancel' => 'Abbrechen<img src=x onerror=alert(1)>']);

        $this->assertSame([], InterfaceTranslations::stored('de'));
    }

    public function test_a_refused_translation_is_reported(): void
    {
        $this->code("trans('Cancel')");

        $result = $this->importRows(['Cancel' => '<script>alert(1)</script>']);

        $this->assertSame(['Cancel'], $result['invalid']);
    }

    public function test_a_translation_keeps_the_markup_of_the_english(): void
    {
        $this->code("trans('Press <b>Save</b>')");

        $this->importRows(['Press <b>Save</b>' => 'Drücken Sie <b>Speichern</b>']);

        $this->assertSame(['Press <b>Save</b>' => 'Drücken Sie <b>Speichern</b>'], InterfaceTranslations::stored('de'));
    }

    public function test_a_translation_that_drops_a_placeholder_is_refused(): void
    {
        $this->code("trans('Delete :name?')");

        $this->importRows(['Delete :name?' => 'Löschen?']);

        $this->assertSame([], InterfaceTranslations::stored('de'));
    }

    public function test_a_translation_that_drops_a_brace_placeholder_is_refused(): void
    {
        $this->code("trans('Ends after {days} days')");

        $this->importRows(['Ends after {days} days' => 'Endet nach Tagen']);

        $this->assertSame([], InterfaceTranslations::stored('de'));
    }

    public function test_a_translation_may_move_its_placeholders(): void
    {
        $this->code("trans('Delete :name?')");

        $this->importRows(['Delete :name?' => ':name löschen?']);

        $this->assertSame(['Delete :name?' => ':name löschen?'], InterfaceTranslations::stored('de'));
    }

    public function test_an_import_refuses_a_locale_that_is_not_offered(): void
    {
        $this->expectException(InvalidArgumentException::class);

        InterfaceTranslations::import($this->sheet([]), '../../config/app', [$this->dir.'/code']);
    }

    public function test_the_stored_path_refuses_a_locale_that_is_not_offered(): void
    {
        $this->expectException(InvalidArgumentException::class);

        InterfaceTranslations::storedPath('../evil');
    }

    public function test_a_file_that_is_not_an_xlsx_is_refused(): void
    {
        $this->code("trans('Cancel')");
        File::put($this->dir.'/fake.xlsx', '<table><tr><td>Cancel</td><td>Abbrechen</td></tr></table>');

        $refused = false;
        try {
            InterfaceTranslations::import($this->dir.'/fake.xlsx', 'de', [$this->dir.'/code']);
        } catch (Throwable) {
            $refused = true;
        }

        $this->assertTrue($refused && InterfaceTranslations::stored('de') === []);
    }

    private function code(string $content): void
    {
        File::put($this->dir.'/code/Page.vue', "{{ {$content} }}");
    }

    private function sheet(array $rows): string
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([['English', 'Deutsch'], ...array_map(null, array_keys($rows), array_values($rows))]);
        $path = $this->dir.'/filled.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return $path;
    }

    private function importRows(array $rows): array
    {
        return InterfaceTranslations::import($this->sheet($rows), 'de', [$this->dir.'/code']);
    }
}
