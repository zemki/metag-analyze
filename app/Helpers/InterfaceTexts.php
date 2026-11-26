<?php

namespace App\Helpers;

use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;

/**
 * Finds the interface texts the code looks up for translation: literal keys
 * of trans() in Vue and JS, and of __(), trans() and @lang() in Blade and PHP.
 * Keys built at runtime (variables, template literals with ${}) can't be
 * found in the code; list them in lang/en.json and they are included.
 */
class InterfaceTexts
{
    /** Folders scanned when no others are given. */
    public static function defaultRoots(): array
    {
        return [resource_path('js'), resource_path('views'), app_path()];
    }

    /** Paths left out: published package views and the helper's own doc comment. */
    private const SKIPPED = ['views'.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR, 'utils'.DIRECTORY_SEPARATOR.'trans.js'];

    private const JS_CALL = '/(?<![\w$.])(?:this\.)?trans\(\s*(?:\'((?:[^\'\\\\\n]|\\\\.)*)\'|"((?:[^"\\\\\n]|\\\\.)*)"|`((?:[^`\\\\$]|\\\\.)*)`)\s*[,)]/';

    private const GROUP_KEY = '/^[a-z0-9_-]+\.[a-z0-9_.-]+$/';

    private const PHP_CALL = '/(?<![\w$>:])(?:__|trans|@lang)\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\$]|\\\\.)*)")\s*[,)]/';

    /**
     * Sorted, unique keys found under the given folders.
     *
     * @param  array<int, string>  $roots
     * @return array<int, string>
     */
    public static function keys(array $roots): array
    {
        $keys = [];

        foreach ($roots as $root) {
            foreach (File::allFiles($root) as $file) {
                if (self::skipped($file)) {
                    continue;
                }
                foreach (self::keysIn($file) as $key) {
                    $keys[$key] = true;
                }
            }
        }

        // Keys the code builds at runtime (e.g. trans(type)) are declared in lang/en.json
        $declared = lang_path('en.json');
        if (File::exists($declared)) {
            foreach (array_keys(json_decode(File::get($declared), true) ?: []) as $key) {
                $keys[$key] = true;
            }
        }

        $keys = array_map('strval', array_keys($keys));
        sort($keys, SORT_STRING | SORT_FLAG_CASE);

        return $keys;
    }

    private static function skipped(SplFileInfo $file): bool
    {
        foreach (self::SKIPPED as $part) {
            if (str_contains($file->getPathname(), $part)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int, string> */
    private static function keysIn(SplFileInfo $file): array
    {
        $name = $file->getFilename();
        $pattern = match (true) {
            str_ends_with($name, '.vue'), str_ends_with($name, '.js') => self::JS_CALL,
            str_ends_with($name, '.php') => self::PHP_CALL,
            default => null,
        };

        if ($pattern === null || ! preg_match_all($pattern, $file->getContents(), $matches, PREG_SET_ORDER)) {
            return [];
        }

        $keys = [];
        foreach ($matches as $match) {
            // Only one of the quote groups matched; the others are empty or absent
            $raw = ($match[1] ?? '').($match[2] ?? '').($match[3] ?? '');
            $key = trim(stripcslashes($raw));
            // "auth.failed" style keys point into lang/{locale}/*.php, which are translated there
            if ($key !== '' && ! preg_match(self::GROUP_KEY, $key)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }
}
