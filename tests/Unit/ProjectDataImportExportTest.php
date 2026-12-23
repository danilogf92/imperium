<?php

namespace Tests\Unit;

use App\Exports\ProjectDataImportExport;
use App\Models\Data;
use App\Models\Project;
use App\Services\ProjectDataTemplateGenerator;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ProjectDataImportExportTest extends TestCase
{
    public function test_template_and_example_keep_their_sheets_and_financial_column_positions(): void
    {
        $template = tempnam(sys_get_temp_dir(), 'template');
        $example = tempnam(sys_get_temp_dir(), 'sample');
        try {
            (new ProjectDataTemplateGenerator)->generate($template, $example);
            foreach ([$template, $example] as $path) {
                $workbook = IOFactory::load($path);
                $this->assertSame(['Project Data', 'Instructions'], $workbook->getSheetNames());
                $sheet = $workbook->getSheet(0);
                $this->assertSame('V', $sheet->getHighestDataColumn());
                $this->assertSame(
                    ['real', 'assigned', 'percentage', 'executed dollars', 'executed euros'],
                    $sheet->rangeToArray('M1:Q1')[0]
                );
                $workbook->disconnectWorksheets();
            }
        } finally {
            unlink($template);
            unlink($example);
        }
    }

    public function test_it_exports_every_import_template_column_in_the_expected_order(): void
    {
        $project = (new Project())->forceFill(['id' => 15, 'name' => 'Import Ready']);
        $row = (new Data())->forceFill([
            'id' => 99,
            'area' => 'Safety',
            'description' => 'Guard installation',
            'qty' => 2,
            'unit_price' => 125.5,
            'global_price' => 251,
            'real_value' => 38,
            'booked' => 77,
        ]);

        $response = (new ProjectDataImportExport())->download($project, new Collection([$row]));
        $path = $response->getFile()->getPathname();

        try {
            $spreadsheet = IOFactory::load($path);
            $sheet = $spreadsheet->getSheet(0);
            $this->assertStringContainsString('project-15-import-ready-import-ready.xlsx', $response->headers->get('Content-Disposition'));
            $this->assertSame(['Project Data'], $spreadsheet->getSheetNames());
            $this->assertSame('V', $sheet->getHighestDataColumn());
            $this->assertSame(['real', 'assigned'], $sheet->rangeToArray('M1:N1')[0]);
            $this->assertEquals([38, 77], $sheet->rangeToArray('M2:N2', null, true, false)[0]);

            $this->assertSame(ProjectDataTemplateGenerator::HEADERS, $sheet->rangeToArray('A1:V1')[0]);
            $this->assertSame('Safety', $sheet->getCell('B2')->getValue());
            $this->assertSame('Guard installation', $sheet->getCell('E2')->getValue());
            $this->assertSame(2.0, $sheet->getCell('J2')->getValue());

            $spreadsheet->disconnectWorksheets();
        } finally {
            @unlink($path);
        }
    }
}
