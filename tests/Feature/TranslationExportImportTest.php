<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * translations:export lists every literal interface text of the code in a
 * spreadsheet (English, translation); translations:import writes the filled
 * translations into storage (config('app.translations_path')), which
 * overrides lang/{locale}.json from git.
 */
class TranslationExportImportTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'translations-test-'.uniqid();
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

    public function test_export_lists_a_text_from_a_vue_template(): void
    {
        $this->code('Page.vue', '<button>{{ trans("Save questionnaire") }}</button>');

        $this->assertContains('Save questionnaire', $this->exportedKeys());
    }

    public function test_export_lists_a_text_from_script_code(): void
    {
        $this->code('page.js', "this.message = this.trans('Questionnaire saved');");

        $this->assertContains('Questionnaire saved', $this->exportedKeys());
    }

    public function test_export_lists_a_text_from_a_blade_view(): void
    {
        $this->code('nav.blade.php', "<a>{{ __('Log out') }}</a> @lang('Manuals')");

        $this->assertSame(['Log out', 'Manuals'], $this->exportedKeys());
    }

    public function test_export_lists_a_text_from_php_code(): void
    {
        $this->code('Controller.php', "return ['message' => __('Questionnaire deleted')];");

        $this->assertContains('Questionnaire deleted', $this->exportedKeys());
    }

    public function test_export_keeps_placeholders_in_the_text(): void
    {
        $this->code('Page.vue', "{{ trans('Delete :name?', { name }) }}");

        $this->assertContains('Delete :name?', $this->exportedKeys());
    }

    public function test_export_unescapes_quotes(): void
    {
        $this->code('Page.vue', "{{ trans('Don\\'t show again') }}");

        $this->assertContains("Don't show again", $this->exportedKeys());
    }

    public function test_export_lists_each_text_once(): void
    {
        $this->code('a.vue', "{{ trans('Cancel') }}");
        $this->code('b.blade.php', "{{ __('Cancel') }}");

        $this->assertSame(['Cancel'], $this->exportedKeys());
    }

    public function test_export_skips_texts_built_at_runtime(): void
    {
        $this->code('Page.vue', '{{ trans(label) }} {{ trans(`Step ${n}`) }}');

        $this->assertSame([], $this->exportedKeys());
    }

    public function test_export_skips_keys_of_the_php_lang_files(): void
    {
        $this->code('Login.php', "__('auth.failed'); __('Log in');");

        $this->assertSame(['Log in'], $this->exportedKeys());
    }

    public function test_export_lists_the_keys_declared_in_the_english_file(): void
    {
        File::put($this->dir.'/lang/en.json', json_encode(['one choice' => 'one choice']));

        $this->assertSame(['one choice'], $this->exportedKeys());
    }

    public function test_import_accepts_a_key_declared_in_the_english_file(): void
    {
        File::put($this->dir.'/lang/en.json', json_encode(['one choice' => 'one choice']));

        $this->import(['one choice' => 'Einfachauswahl']);

        $this->assertSame(['one choice' => 'Einfachauswahl'], $this->langFile());
    }

    public function test_export_prefills_an_existing_translation(): void
    {
        $this->code('Page.vue', "{{ trans('Cancel') }}");
        File::put($this->dir.'/lang/de.json', json_encode(['Cancel' => 'Abbrechen']));

        $this->assertSame(['Cancel' => 'Abbrechen'], $this->exportedRows());
    }

    public function test_export_names_the_columns_after_the_languages(): void
    {
        $this->code('Page.vue', "{{ trans('Cancel') }}");

        $this->assertSame(['English', 'Deutsch'], $this->exportedHeader());
    }

    public function test_import_writes_the_filled_translations(): void
    {
        $this->code('Page.vue', "{{ trans('Cancel') }} {{ trans('Save') }}");

        $this->import(['Cancel' => 'Abbrechen', 'Save' => 'Speichern']);

        $this->assertSame(['Cancel' => 'Abbrechen', 'Save' => 'Speichern'], $this->langFile());
    }

    public function test_import_skips_rows_without_a_translation(): void
    {
        $this->code('Page.vue', "{{ trans('Cancel') }} {{ trans('Save') }}");

        $this->import(['Cancel' => 'Abbrechen', 'Save' => '']);

        $this->assertSame(['Cancel' => 'Abbrechen'], $this->langFile());
    }

    public function test_import_skips_texts_the_code_does_not_use(): void
    {
        $this->code('Page.vue', "{{ trans('Cancel') }}");

        $this->import(['Cancel' => 'Abbrechen', 'Cancle' => 'Abbrechen']);

        $this->assertSame(['Cancel' => 'Abbrechen'], $this->langFile());
    }

    public function test_import_keeps_uploaded_translations_that_are_not_in_the_file(): void
    {
        $this->code('Page.vue', "{{ trans('Cancel') }} {{ trans('Save') }}");
        File::makeDirectory($this->dir.'/storage');
        File::put($this->dir.'/storage/de.json', json_encode(['Save' => 'Speichern']));

        $this->import(['Cancel' => 'Abbrechen']);

        $this->assertSame(['Cancel' => 'Abbrechen', 'Save' => 'Speichern'], $this->langFile());
    }

    public function test_import_leaves_the_file_in_git_alone(): void
    {
        $this->code('Page.vue', "{{ trans('Cancel') }}");

        $this->import(['Cancel' => 'Abbrechen']);

        $this->assertFileDoesNotExist($this->dir.'/lang/de.json');
    }

    public function test_export_prefills_an_uploaded_translation_over_the_one_in_git(): void
    {
        $this->code('Page.vue', "{{ trans('Cancel') }}");
        File::put($this->dir.'/lang/de.json', json_encode(['Cancel' => 'Abbruch']));
        File::makeDirectory($this->dir.'/storage');
        File::put($this->dir.'/storage/de.json', json_encode(['Cancel' => 'Abbrechen']));

        $this->assertSame(['Cancel' => 'Abbrechen'], $this->exportedRows());
    }

    public function test_import_refuses_a_missing_file(): void
    {
        $this->artisan('translations:import', ['file' => $this->dir.'/missing.xlsx'])->assertFailed();
    }

    public function test_import_refuses_a_locale_that_is_not_offered(): void
    {
        $this->artisan('translations:import', ['file' => $this->sheet([]), 'locale' => 'fr'])->assertFailed();
    }

    private function code(string $name, string $content): void
    {
        File::put($this->dir.'/code/'.$name, $content);
    }

    private function export(): string
    {
        $path = $this->dir.'/export.xlsx';
        $this->artisan('translations:export', ['--path' => $path, '--root' => [$this->dir.'/code']])->assertSuccessful();

        return $path;
    }

    private function exportedSheetRows(): array
    {
        return IOFactory::load($this->export())->getActiveSheet()->toArray(null, false, false, false);
    }

    private function exportedHeader(): array
    {
        return $this->exportedSheetRows()[0];
    }

    private function exportedRows(): array
    {
        $rows = array_slice($this->exportedSheetRows(), 1);

        return array_combine(array_column($rows, 0), array_map(fn ($row) => (string) $row[1], $rows));
    }

    private function exportedKeys(): array
    {
        return array_keys($this->exportedRows());
    }

    private function sheet(array $rows): string
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([['English', 'Deutsch'], ...array_map(null, array_keys($rows), array_values($rows))]);
        $path = $this->dir.'/filled.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return $path;
    }

    private function import(array $rows): void
    {
        $this->artisan('translations:import', ['file' => $this->sheet($rows), '--root' => [$this->dir.'/code']])->assertSuccessful();
    }

    private function langFile(): array
    {
        return json_decode(File::get($this->dir.'/storage/de.json'), true);
    }
}
