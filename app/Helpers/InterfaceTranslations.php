<?php

namespace App\Helpers;

use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Translations of the interface texts. lang/{locale}.json in git is the base;
 * translations imported from a spreadsheet are stored in
 * config('app.translations_path')/{locale}.json and override it, so an upload
 * on a server never touches the code folder.
 */
class InterfaceTranslations
{
    /** Languages that get translated: every offered one except English. */
    public static function locales(): array
    {
        return array_values(array_diff(array_keys(config('app.locales', [])), ['en']));
    }

    public static function isTranslatable(string $locale): bool
    {
        return in_array($locale, self::locales(), true);
    }

    /** Lets __() see the stored translations; they win over the git file. */
    public static function registerWithTranslator(): void
    {
        app('translation.loader')->addPath(config('app.translations_path'));
        app('translator')->setLoaded([]);
    }

    /** @return array<string, string> the git file overridden by the stored one */
    public static function all(string $locale): array
    {
        return array_merge(self::read(lang_path("{$locale}.json")), self::stored($locale));
    }

    /** @return array<string, string> */
    public static function stored(string $locale): array
    {
        return self::isTranslatable($locale) ? self::read(self::storedPath($locale)) : [];
    }

    public static function storedPath(string $locale): string
    {
        // The locale names a file: only offered languages, never a path
        if (! self::isTranslatable($locale)) {
            throw new InvalidArgumentException("Not a translation language: {$locale}");
        }

        return rtrim(config('app.translations_path'), '/\\').DIRECTORY_SEPARATOR."{$locale}.json";
    }

    /**
     * Spreadsheet of every interface text (column A, English) and its current
     * translation (column B).
     *
     * @param  array<int, string>|null  $roots  folders to scan, null for the code
     */
    public static function spreadsheet(string $locale, ?array $roots = null): Spreadsheet
    {
        if (! self::isTranslatable($locale)) {
            throw new InvalidArgumentException("Not a translation language: {$locale}");
        }

        $keys = InterfaceTexts::keys($roots ?: InterfaceTexts::defaultRoots());
        $existing = self::all($locale);
        $names = config('app.locales', []);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Interface texts');
        $sheet->fromArray([$names['en'] ?? 'English', $names[$locale] ?? $locale], null, 'A1');
        foreach ($keys as $index => $key) {
            $row = $index + 2;
            // Explicit strings, so a text like "=1" or "0" is never read as a formula or number
            $sheet->setCellValueExplicit("A{$row}", $key, 's');
            $sheet->setCellValueExplicit("B{$row}", $existing[$key] ?? '', 's');
        }
        $sheet->getStyle('A1:B1')->getFont()->setBold(true);
        $sheet->getStyle('A:B')->getAlignment()->setWrapText(true);
        $sheet->getColumnDimension('A')->setWidth(70);
        $sheet->getColumnDimension('B')->setWidth(70);
        $sheet->freezePane('A2');

        return $spreadsheet;
    }

    /**
     * Reads a filled-in spreadsheet and stores its translations, merged over
     * the ones stored before. Empty rows are skipped, and so are rows whose
     * English the code no longer uses (unknown) and translations that add
     * markup or change placeholders (invalid): some texts are printed without
     * escaping, and a lost placeholder loses the value.
     *
     * @param  array<int, string>|null  $roots  folders to scan, null for the code
     * @return array{written: int, unknown: array<int, string>, invalid: array<int, string>}
     */
    public static function import(string $file, string $locale, ?array $roots = null): array
    {
        $target = self::storedPath($locale);
        $known = array_flip(InterfaceTexts::keys($roots ?: InterfaceTexts::defaultRoots()));

        // Only the xlsx reader: IOFactory::load() would also accept HTML, XML or CSV
        $reader = new XlsxReader;
        if (! $reader->canRead($file)) {
            throw new InvalidArgumentException('Not an .xlsx file.');
        }
        $reader->setReadDataOnly(true);
        $rows = array_slice($reader->load($file)->getActiveSheet()->toArray(null, false, false, false), 1);

        $translations = [];
        $unknown = [];
        $invalid = [];
        foreach ($rows as $row) {
            $key = trim((string) ($row[0] ?? ''));
            $text = trim((string) ($row[1] ?? ''));
            if ($key === '' || $text === '') {
                continue;
            }
            if (! isset($known[$key])) {
                $unknown[] = $key;

                continue;
            }
            if (! self::matches($key, $text)) {
                $invalid[] = $key;

                continue;
            }
            $translations[$key] = $text;
        }

        $merged = array_merge(self::stored($locale), $translations);
        ksort($merged, SORT_STRING | SORT_FLAG_CASE);
        File::ensureDirectoryExists(dirname($target));
        File::put($target, json_encode($merged, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");

        return ['written' => count($translations), 'unknown' => $unknown, 'invalid' => $invalid];
    }

    /** A translation has the same tags and placeholders as its English text, in any order. */
    private static function matches(string $english, string $translation): bool
    {
        $parts = function (string $text): array {
            preg_match_all('/<[^>]*>|[<>]|:[A-Za-z_][A-Za-z0-9_]*|\{[A-Za-z_][A-Za-z0-9_]*\}/', $text, $found);
            $parts = $found[0];
            sort($parts);

            return $parts;
        };

        return $parts($english) === $parts($translation);
    }

    /**
     * How many of the code's interface texts have a translation.
     *
     * @return array{translated: int, total: int}
     */
    public static function progress(string $locale): array
    {
        $keys = InterfaceTexts::keys(InterfaceTexts::defaultRoots());
        $translated = array_filter(array_intersect_key(self::all($locale), array_flip($keys)), fn ($text) => $text !== '');

        return ['translated' => count($translated), 'total' => count($keys)];
    }

    /** @return array<string, string> */
    private static function read(string $path): array
    {
        return File::exists($path) ? (json_decode(File::get($path), true) ?: []) : [];
    }
}
