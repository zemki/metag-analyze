<?php

namespace Tests\Feature;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Laravel's own messages (validation, login, password reset, pagination)
 * exist in German with the same keys as the English files.
 */
class GermanLangFilesTest extends TestCase
{
    public static function langFiles(): array
    {
        return [
            'auth' => ['auth'],
            'pagination' => ['pagination'],
            'passwords' => ['passwords'],
            'validation' => ['validation'],
        ];
    }

    #[DataProvider('langFiles')]
    public function test_the_german_file_has_the_english_keys(string $file): void
    {
        $keys = fn (string $locale) => array_keys(Arr::dot(require resource_path("lang/{$locale}/{$file}.php")));

        $this->assertSame([], array_values(array_diff($keys('en'), $keys('de'))));
    }

    #[DataProvider('langFiles')]
    public function test_the_german_file_has_no_extra_keys(string $file): void
    {
        $keys = fn (string $locale) => array_keys(Arr::dot(require resource_path("lang/{$locale}/{$file}.php")));

        $this->assertSame([], array_values(array_diff($keys('de'), $keys('en'))));
    }

    public function test_validation_errors_come_out_in_german(): void
    {
        App::setLocale('de');

        $errors = Validator::make([], ['email' => 'required'])->errors();

        $this->assertSame('Das Feld email ist erforderlich.', $errors->first('email'));
    }
}
