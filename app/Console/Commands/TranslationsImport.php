<?php

namespace App\Console\Commands;

use App\Helpers\InterfaceTranslations;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class TranslationsImport extends Command
{
    /**
     * @var string
     */
    protected $signature = 'translations:import
                            {file : The filled-in spreadsheet from translations:export}
                            {locale=de : Language of the second column, one of config(\'app.locales\')}
                            {--root=* : Folders to scan instead of resources/js, resources/views and app}';

    /**
     * @var string
     */
    protected $description = 'Store the translations from a filled-in spreadsheet (they override lang/{locale}.json)';

    public function handle(): int
    {
        $file = $this->argument('file');
        $locale = $this->argument('locale');

        if (! InterfaceTranslations::isTranslatable($locale)) {
            $this->error("Not a translation language: {$locale}");

            return self::FAILURE;
        }
        if (! File::exists($file)) {
            $this->error("File not found: {$file}");

            return self::FAILURE;
        }

        try {
            $result = InterfaceTranslations::import($file, $locale, $this->option('root') ?: null);
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("{$result['written']} translations written to ".InterfaceTranslations::storedPath($locale).'.');
        if ($result['invalid'] !== []) {
            $this->warn(count($result['invalid']).' rows skipped because the translation adds HTML or changes a placeholder:');
            foreach ($result['invalid'] as $key) {
                $this->line("  {$key}");
            }
        }
        if ($result['unknown'] !== []) {
            $this->warn(count($result['unknown']).' rows skipped because the code does not use their English text (changed since the export?):');
            foreach ($result['unknown'] as $key) {
                $this->line("  {$key}");
            }
        }

        return self::SUCCESS;
    }
}
