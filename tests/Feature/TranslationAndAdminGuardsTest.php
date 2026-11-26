<?php

namespace Tests\Feature;

use Filament\Pages\Page;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Tests\TestCase;

/**
 * Checks that catch new code repeating known mistakes:
 * - Filament lets every logged-in panel user open a custom page unless the
 *   page restricts canAccess() itself.
 * - Translations can come from an uploaded spreadsheet, so a template must
 *   not print one without escaping.
 */
class TranslationAndAdminGuardsTest extends TestCase
{
    public static function customAdminPages(): array
    {
        // Data providers run before Laravel boots: plain PHP only
        $pages = [];
        foreach (glob(dirname(__DIR__, 2).'/app/Filament/Pages/*.php') as $file) {
            $class = 'App\\Filament\\Pages\\'.basename($file, '.php');
            if (class_exists($class) && is_subclass_of($class, Page::class)) {
                $pages[basename($file, '.php')] = [$class];
            }
        }

        return $pages;
    }

    #[DataProvider('customAdminPages')]
    public function test_a_custom_admin_page_restricts_access_itself(string $page): void
    {
        $this->assertSame($page, (new ReflectionClass($page))->getMethod('canAccess')->getDeclaringClass()->getName());
    }

    public function test_no_blade_view_prints_a_translation_unescaped(): void
    {
        $this->assertSame([], $this->filesMatching(resource_path('views'), '.blade.php', '/\{!!\s*(__|trans|trans_choice)\(|@lang\(/'));
    }

    public function test_no_vue_template_puts_a_translation_into_v_html(): void
    {
        $this->assertSame([], $this->filesMatching(resource_path('js'), '.vue', '/v-html="[^"]*trans\(/'));
    }

    public function test_html_built_in_php_escapes_its_translations(): void
    {
        // Inside an HtmlString a bare __() is printed as HTML; it has to be e(__())
        $offenders = array_filter(
            $this->filesMatching(app_path(), '.php', '/HtmlString/'),
            fn (string $path) => preg_match('/(?<!e\()__\(\s*[\'"][^\'"]*[\'"]\s*\)\s*\.\s*[\'"]\s*</', File::get($path)) === 1
        );

        $this->assertSame([], array_values($offenders));
    }

    /** @return array<int, string> */
    private function filesMatching(string $root, string $suffix, string $pattern): array
    {
        $matches = [];
        foreach (File::allFiles($root) as $file) {
            $path = $file->getPathname();
            if (str_ends_with($path, $suffix) && ! str_contains($path, DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR)
                && preg_match($pattern, $file->getContents()) === 1) {
                $matches[] = $path;
            }
        }

        return $matches;
    }
}
