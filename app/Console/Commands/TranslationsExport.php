<?php

namespace App\Console\Commands;

use App\Helpers\InterfaceTranslations;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class TranslationsExport extends Command
{
    /**
     * @var string
     */
    protected $signature = 'translations:export
                            {locale=de : Language of the second column, one of config(\'app.locales\')}
                            {--path= : Where to write the .xlsx (default storage/app/translations/interface-texts-{locale}.xlsx)}
                            {--root=* : Folders to scan instead of resources/js, resources/views and app}';

    /**
     * @var string
     */
    protected $description = 'Write every interface text to a spreadsheet (English, translation) for a translator';

    public function handle(): int
    {
        $locale = $this->argument('locale');

        if (! InterfaceTranslations::isTranslatable($locale)) {
            $this->error("Not a translation language: {$locale}");

            return self::FAILURE;
        }

        $spreadsheet = InterfaceTranslations::spreadsheet($locale, $this->option('root') ?: null);
        $path = $this->option('path') ?: storage_path("app/translations/interface-texts-{$locale}.xlsx");
        File::ensureDirectoryExists(dirname($path));
        (new Xlsx($spreadsheet))->save($path);

        $rows = $spreadsheet->getActiveSheet()->getHighestRow() - 1;
        $this->info("{$rows} texts written to {$path}.");

        return self::SUCCESS;
    }
}
