<?php

namespace App\Exports\Mart;

use App\Cases;
use App\Project;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * The MART workbook. Every sheet binds values through FormulaSafeValueBinder,
 * so text typed in the app or the editor that starts with "=" stays text.
 */
class MartProjectExport extends FormulaSafeValueBinder implements WithCustomValueBinder, WithMultipleSheets
{
    use Exportable;

    protected Project $project;

    protected ?Cases $case;

    public function __construct(Project $project, ?Cases $case = null)
    {
        $this->project = $project;
        $this->case = $case;
    }

    /**
     * mart_project_{project ID}_data_all, or _data_{participant ID} for one
     * case, without an extension.
     */
    public function fileBaseName(): string
    {
        $scope = $this->case ? preg_replace('/[^A-Za-z0-9_-]/', '_', $this->case->name) : 'all';

        return 'mart_project_' . $this->project->id . '_data_' . $scope;
    }

    /**
     * The download: the zip of CSV files for `csv`, the workbook otherwise.
     */
    public function respond(?string $format): BinaryFileResponse
    {
        if ($format === 'csv') {
            return response()->download($this->csvZip(), $this->fileBaseName() . '.zip')->deleteFileAfterSend();
        }

        return $this->download($this->fileBaseName() . '.xlsx');
    }

    /**
     * The workbook as a zip of CSV files, one per sheet, named
     * {fileBaseName}_{sheet}.csv. UTF-8 with a byte order mark, so Excel
     * reads umlauts. Returns the path of a temporary file.
     */
    public function csvZip(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'mart_csv_');
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Cannot create the CSV zip.');
        }

        foreach ($this->sheets() as $sheet) {
            $zip->addFromString(
                $this->fileBaseName() . '_' . Str::slug($sheet->title(), '_') . '.csv',
                $this->csv($sheet),
            );
        }
        $zip->close();

        return $path;
    }

    /**
     * Text starting with =, +, -, @, tab or carriage return gets a leading
     * apostrophe, so a spreadsheet opening the CSV doesn't run it as a
     * formula. Numbers stay as they are.
     */
    public static function csvSafe(mixed $value): mixed
    {
        if (is_string($value) && ! is_numeric($value) && preg_match('/^[=+\-@\t\r]/', $value)) {
            return "'" . $value;
        }

        return $value;
    }

    private function csv(object $sheet): string
    {
        $rows = $sheet instanceof FromArray
            ? $sheet->array()
            : $sheet->collection()->map(fn ($row) => $sheet->map($row))->all();

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\u{FEFF}");
        fputcsv($handle, $sheet->headings(), ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($handle, array_map([self::class, 'csvSafe'], array_values($row)), ',', '"', '');
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    public function sheets(): array
    {
        $martProject = $this->project->martProject();

        if (! $martProject) {
            return [];
        }

        $schedules = $martProject->schedules()->with(['questions' => function ($q) {
            $q->orderBy('position');
        }])->get();

        $scheduleIds = $schedules->pluck('id')->toArray();
        $projectId = $martProject->id;
        $mainProjectId = $this->project->id;

        // For single-case export, filter by participant_id and case_id
        $participantId = $this->case?->name;
        $caseId = $this->case?->id;

        return [
            new MartEntriesSheet($schedules, $scheduleIds, $participantId),
            new MartDeviceInfoSheet($caseId ? [$caseId] : $this->project->cases()->pluck('id')->all()),
            new MartStatsSheet($projectId, $participantId),
            new MartFilesSheet($mainProjectId, $caseId),
            // Last, so the earlier sheets keep their place for anyone who
            // reads the file by sheet number.
            new MartQuestionsSheet($schedules),
        ];
    }
}
