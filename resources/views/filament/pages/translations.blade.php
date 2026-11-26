<x-filament-panels::page>
    <x-filament::section>
        <div class="space-y-3 text-sm">
            <p>{{ __('Download the spreadsheet, fill in the second column and upload it again. Rows left empty keep the English text.') }}</p>
            <p>{{ __('Keep placeholders such as :name or {days} exactly as they are: they are replaced with values.') }}</p>
            <p>{{ __('The uploaded file is not kept. Uploading again adds to the saved translations and replaces the rows it fills in.') }}</p>
        </div>
    </x-filament::section>

    <x-filament::section :heading="__('Progress')">
        <ul class="space-y-1 text-sm">
            @foreach ($this->getProgress() as $row)
                <li>{{ __(':language: :translated of :total texts translated', ['language' => $row['name'], 'translated' => $row['translated'], 'total' => $row['total']]) }}</li>
            @endforeach
        </ul>
    </x-filament::section>
</x-filament-panels::page>
