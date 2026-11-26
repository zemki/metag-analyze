<?php

namespace Tests\Feature;

use App\Helpers\InterfaceTranslations;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Translations uploaded through the admin live in storage
 * (config('app.translations_path')) and override lang/{locale}.json from git,
 * for the page's window.trans and for __().
 */
class UploadedTranslationsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'uploaded-translations-'.uniqid();
        File::makeDirectory($this->dir.'/lang', 0755, true);
        File::makeDirectory($this->dir.'/storage', 0755, true);
        $this->app->useLangPath($this->dir.'/lang');
        config(['app.translations_path' => $this->dir.'/storage']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    public function test_an_uploaded_translation_overrides_the_one_in_git(): void
    {
        File::put($this->dir.'/lang/de.json', json_encode(['Cancel' => 'Abbruch', 'Save' => 'Speichern']));
        File::put($this->dir.'/storage/de.json', json_encode(['Cancel' => 'Abbrechen']));

        $this->assertSame(['Cancel' => 'Abbrechen', 'Save' => 'Speichern'], InterfaceTranslations::all('de'));
    }

    public function test_the_page_hands_the_merged_translations_to_the_frontend(): void
    {
        File::put($this->dir.'/storage/de.json', json_encode(['Cancel' => 'Abbrechen']));
        $this->user->forceFill(['locale' => 'de'])->save();

        $this->actingAs($this->user)->get('/projects')->assertSee('window.trans = {"Cancel":"Abbrechen"}', false);
    }

    public function test_the_page_hands_an_empty_object_when_nothing_is_translated(): void
    {
        $this->user->forceFill(['locale' => 'de'])->save();

        $this->actingAs($this->user)->get('/projects')->assertSee('window.trans = {}', false);
    }

    public function test_php_texts_use_an_uploaded_translation(): void
    {
        File::put($this->dir.'/storage/de.json', json_encode(['Cancel' => 'Abbrechen']));
        InterfaceTranslations::registerWithTranslator();
        App::setLocale('de');

        $this->assertSame('Abbrechen', __('Cancel'));
    }
}
