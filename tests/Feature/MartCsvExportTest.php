<?php

namespace Tests\Feature;

use App\Exports\Mart\MartProjectExport;
use App\Mart\MartProject;
use Tests\TestCase;
use ZipArchive;

/**
 * The CSV download: a zip with one CSV per sheet of the workbook, named
 * like the workbook plus the sheet.
 */
class MartCsvExportTest extends TestCase
{
    protected function connectionsToTransact()
    {
        return ['mysql', 'mart'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->project->update(['inputs' => json_encode([['type' => 'mart', 'name' => 'MART Configuration', 'answers' => []]])]);
        MartProject::firstOrCreate(['main_project_id' => $this->project->id]);
    }

    /** @return array<int, string> */
    private function zipNames(string $path): array
    {
        $zip = new ZipArchive;
        $zip->open($path);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $zip->close();

        return $names;
    }

    /** @test */
    public function the_zip_holds_one_csv_per_sheet()
    {
        $base = 'mart_project_' . $this->project->id . '_data_all';

        $this->assertSame([
            $base . '_questionnaire_answers.csv',
            $base . '_device_info.csv',
            $base . '_android_event_logs.csv',
            $base . '_files.csv',
            $base . '_questionnaire_items.csv',
        ], $this->zipNames((new MartProjectExport($this->project))->csvZip()));
    }

    /** @test */
    public function a_csv_starts_with_its_headings()
    {
        $zip = new ZipArchive;
        $zip->open((new MartProjectExport($this->project))->csvZip());
        $csv = $zip->getFromIndex(1);
        $zip->close();

        $this->assertStringStartsWith("\u{FEFF}participant_id,os,os_version", $csv);
    }

    /** @test */
    public function text_that_starts_like_a_formula_is_quoted_away()
    {
        $this->assertSame("'=HYPERLINK(\"x\")", MartProjectExport::csvSafe('=HYPERLINK("x")'));
    }

    /** @test */
    public function a_negative_number_stays_a_number()
    {
        $this->assertSame(-5, MartProjectExport::csvSafe(-5));
    }

    /** @test */
    public function the_project_route_downloads_the_zip_for_csv()
    {
        $this->actingAs($this->user)
            ->get("/projects/{$this->project->id}/export?format=csv")
            ->assertOk()
            ->assertDownload('mart_project_' . $this->project->id . '_data_all.zip');
    }

    /** @test */
    public function the_participant_route_downloads_the_zip_for_csv()
    {
        $this->case->update(['name' => 'PA808A6']);

        $this->actingAs($this->user)
            ->get("/cases/{$this->case->id}/export?format=csv")
            ->assertOk()
            ->assertDownload('mart_project_' . $this->project->id . '_data_PA808A6.zip');
    }
}
