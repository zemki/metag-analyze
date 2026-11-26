<?php

namespace App\Filament\Pages;

use App\Helpers\InterfaceTranslations;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Download the spreadsheet of interface texts for a translator, and upload
 * the filled-in one. The upload is read once and not kept; its translations
 * are stored in config('app.translations_path').
 */
class Translations extends Page
{
    protected string $view = 'filament.pages.translations';

    /** Second lock next to the panel's admin check, on every Livewire request too. */
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-language';
    }

    public static function getNavigationLabel(): string
    {
        return __('Translations');
    }

    public function getTitle(): string
    {
        return __('Translations');
    }

    /** @return array<int, array{locale: string, name: string, translated: int, total: int}> */
    public function getProgress(): array
    {
        $names = config('app.locales', []);

        return array_map(fn (string $locale) => [
            'locale' => $locale,
            'name' => $names[$locale] ?? $locale,
            ...InterfaceTranslations::progress($locale),
        ], InterfaceTranslations::locales());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('download')
                ->label(__('Download spreadsheet'))
                ->icon('heroicon-o-arrow-down-tray')
                ->schema([$this->localeField()])
                ->modalSubmitActionLabel(__('Download'))
                ->action(fn (array $data): StreamedResponse => $this->download($data['locale'])),

            Action::make('upload')
                ->label(__('Upload translations'))
                ->icon('heroicon-o-arrow-up-tray')
                ->schema([
                    $this->localeField(),
                    FileUpload::make('file')
                        ->label(__('Filled-in spreadsheet (.xlsx)'))
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                        ->storeFiles(false)
                        ->maxSize(2048)
                        ->required(),
                ])
                ->modalSubmitActionLabel(__('Upload'))
                ->action(fn (array $data) => $this->upload($data['file'], $data['locale'])),
        ];
    }

    private function localeField(): Select
    {
        $names = config('app.locales', []);
        $locales = InterfaceTranslations::locales();

        return Select::make('locale')
            ->label(__('Language'))
            ->options(array_combine($locales, array_map(fn ($locale) => $names[$locale] ?? $locale, $locales)))
            ->default($locales[0] ?? null)
            ->required();
    }

    private function download(string $locale): StreamedResponse
    {
        $spreadsheet = InterfaceTranslations::spreadsheet($locale);

        return response()->streamDownload(
            fn () => (new Xlsx($spreadsheet))->save('php://output'),
            "interface-texts-{$locale}.xlsx",
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    private function upload(TemporaryUploadedFile $file, string $locale): void
    {
        try {
            $result = InterfaceTranslations::import($file->getRealPath(), $locale);
        } catch (\Throwable $e) {
            report($e);
            Notification::make()->danger()->title(__('The file could not be read as a spreadsheet.'))->send();

            return;
        } finally {
            $file->delete();
        }

        Notification::make()
            ->success()
            ->title(__(':count translations saved.', ['count' => $result['written']]))
            ->send();

        if ($result['invalid'] !== []) {
            Notification::make()
                ->warning()
                ->title(__(':count rows skipped: the translation adds HTML or changes a placeholder.', ['count' => count($result['invalid'])]))
                ->body(implode("\n", array_slice($result['invalid'], 0, 10)))
                ->persistent()
                ->send();
        }

        if ($result['unknown'] !== []) {
            Notification::make()
                ->warning()
                ->title(__(':count rows skipped: the code no longer uses their English text.', ['count' => count($result['unknown'])]))
                ->body(implode("\n", array_slice($result['unknown'], 0, 10)))
                ->persistent()
                ->send();
        }
    }
}
