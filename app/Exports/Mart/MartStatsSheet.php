<?php

namespace App\Exports\Mart;

use App\Mart\MartStat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;

class MartStatsSheet implements FromCollection, WithHeadings, WithMapping, WithTitle
{
    protected int $martProjectId;

    protected ?string $participantId;

    public function __construct(int $martProjectId, ?string $participantId = null)
    {
        $this->martProjectId = $martProjectId;
        $this->participantId = $participantId;
    }

    public function title(): string
    {
        return 'Android event logs';
    }

    public function collection(): Collection
    {
        $query = MartStat::forProject($this->martProjectId);

        if ($this->participantId) {
            $query->where('participant_id', $this->participantId);
        }

        // Rows run to megabytes of event data, more than MySQL's sort buffer
        // holds, so only the ids are sorted and the rows follow that order.
        $ids = $query->orderBy('participant_id')
            ->orderBy('timestamp')
            ->pluck('id');

        $rows = MartStat::whereIn('id', $ids)->get()->keyBy('id');

        return $ids->map(fn ($id) => $rows[$id])->values();
    }

    public function headings(): array
    {
        return [
            'participant_id',
            'collected_at_datetime',
            'collected_at_ts',
            'timezone',
            'android_app_usage_summary',
            'android_event_logs',
        ];
    }

    /**
     * @param  MartStat  $stat
     */
    public function map($stat): array
    {
        return [
            $stat->participant_id,
            $stat->timestamp !== null
                ? Carbon::createFromTimestampMs($stat->timestamp)->setTimezone(config('app.timezone'))->toDateTimeString()
                : null,
            $stat->timestamp,
            $stat->timezone,
            $stat->android_usage_stats ? json_encode($stat->android_usage_stats) : '',
            $stat->android_event_stats ? json_encode($stat->android_event_stats) : '',
        ];
    }
}
