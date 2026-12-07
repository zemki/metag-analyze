<?php

namespace App\Exports\Mart;

use App\Mart\MartDeviceInfo;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;

class MartDeviceInfoSheet implements FromCollection, WithHeadings, WithMapping, WithTitle
{
    /** @var array<int, int> */
    protected array $caseIds;

    /**
     * @param  array<int, int>  $caseIds  the exported cases
     */
    public function __construct(array $caseIds)
    {
        $this->caseIds = $caseIds;
    }

    public function title(): string
    {
        return 'Device info';
    }

    public function collection(): Collection
    {
        // By case: a participant ID can repeat across projects, and a
        // participant who never submitted still has a device.
        return MartDeviceInfo::whereIn('case_id', $this->caseIds)
            ->orderBy('participant_id')
            ->orderBy('id')
            ->get();
    }

    public function headings(): array
    {
        return [
            'participant_id',
            'os',
            'os_version',
            'model',
            'manufacturer',
            'detected_at_datetime',
            'detected_at_ts',
        ];
    }

    /**
     * @param  MartDeviceInfo  $deviceInfo
     */
    public function map($deviceInfo): array
    {
        return [
            $deviceInfo->participant_id,
            $deviceInfo->os,
            $deviceInfo->os_version,
            $deviceInfo->model,
            $deviceInfo->manufacturer,
            $deviceInfo->detected_at?->toDateTimeString(),
            $deviceInfo->detected_at_ms ?? $deviceInfo->detected_at?->getTimestampMs(),
        ];
    }
}
