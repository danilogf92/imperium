<?php

namespace Tests\Feature;

use App\Exports\ProjectDataExport;
use App\Exports\ProjectDataImportExport;
use App\Livewire\Data\DataTable;
use App\Models\Company;
use App\Models\Data;
use App\Models\Project;
use App\Models\User;
use App\Services\ProjectDataExcelImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ProjectDataImportRoundTripTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_can_be_imported_into_another_project_with_zero_values_and_literal_text(): void
    {
        $source = $this->sourceProject();
        $target = $source->replicate();
        $target->name = 'Import destination';
        $target->pda_code = 'IMPORT-TARGET';
        $target->slug = 'import-destination';
        $target->save();

        foreach ([0, 1250.75] as $amount) {
            Data::create([
                'project_id' => $source->id, 'area' => 'Security',
                'description' => '=CCTV installation', 'qty' => 0,
                'unit_price' => $amount, 'global_price' => $amount,
                'code' => '00123', 'order_no' => '000456',
                'observations' => '=Keep this literal text',
            ]);
        }

        foreach ([null, '   '] as $description) {
            Data::create([
                'project_id' => $source->id, 'area' => null,
                'description' => $description, 'qty' => 1,
                'unit_price' => 50, 'global_price' => 50,
            ]);
        }

        $response = (new ProjectDataImportExport)->download($source, $source->data()->orderBy('id')->get());
        $path = $response->getFile()->getPathname();

        try {
            $this->assertSame(4, app(ProjectDataExcelImporter::class)->import($target, $path));
            $rows = $target->data()->orderBy('id')->get();
            $this->assertCount(4, $rows);
            foreach ($rows->take(2) as $row) {
                $this->assertSame('0.00', $row->qty);
                $this->assertSame('=CCTV installation', $row->description);
                $this->assertSame('00123', $row->code);
                $this->assertSame('000456', $row->order_no);
                $this->assertSame('=Keep this literal text', $row->observations);
            }
            $this->assertSame('0.00', $rows[0]->unit_price);
            $this->assertSame('0.00', $rows[0]->global_price);
            $this->assertSame('1250.75', $rows[1]->global_price);
            foreach ($rows->skip(2) as $row) {
                $this->assertNull($row->description);
                $this->assertNull($row->area);
                $this->assertSame('50.00', $row->global_price);
            }
            $this->assertTrue($target->refresh()->data_uploaded);
            $this->assertSame(4, $source->data()->count());
        } finally {
            @unlink($path);
        }
    }

    public function test_assigned_aliases_preserve_amounts_and_reject_conflicting_columns_atomically(): void
    {
        $project = $this->sourceProject();
        $path = tempnam(sys_get_temp_dir(), 'assigned');
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $importer = app(ProjectDataExcelImporter::class);
        try {
            foreach (['Booked', 'Assigned'] as $prefix) {
                $sheet->fromArray([
                    ['area', 'description', 'qty', 'unit price', 'global price', 'Real Dollars', 'Real Euros',
                        'Executed Dollars', 'Executed Euros', "$prefix Dollars", "$prefix Euros"],
                    ['Safety', $prefix, 1, 500, 500, 80, 39, 60, 29, 120, 59],
                ]);
                (new Xlsx($book))->save($path);
                $this->assertSame(1, $importer->import($project, $path));
            }

            $rows = $project->data()->orderBy('id')->get();
            $this->assertCount(2, $rows);
            $this->assertEquals(240, $rows->sum('booked'));
            $this->assertEquals(118, $rows->sum('booked_euros'));
            $response = (new ProjectDataExport)->download($project, $rows, [
                'real_value', 'real_value_euros', 'executed_dollars', 'executed_euros', 'booked', 'booked_euros',
            ]);
            $export = $response->getFile()->getPathname();
            $this->assertStringContainsString("project-{$project->id}-export-source-data.xlsx", $response->headers->get('Content-Disposition'));
            $result = IOFactory::load($export);
            $this->assertSame(['Project Data'], $result->getSheetNames());
            $this->assertEquals([
                ['Real $', 'Real €', 'Executed $', 'Executed €', 'Assigned $', 'Assigned €'],
                [80, 39, 60, 29, 120, 59],
                [80, 39, 60, 29, 120, 59],
            ], $result->getActiveSheet()->toArray(null, true, false));

            $sheet->fromArray([['Booked $', 'Booked €'], [120, 59]], null, 'L1');
            $sheet->setCellValue('J2', null);
            (new Xlsx($book))->save($path);
            $this->assertSame(1, $importer->import($project, $path));
            $this->assertEquals(360, $project->data()->sum('booked'));

            $sheet->fromArray(['Safety', 'Conflict', 1, 500, 500, 80, 39, 60, 29, 120, 59, 99], null, 'A3');
            (new Xlsx($book))->save($path);
            try {
                $importer->import($project, $path);
                $this->fail('Expected conflicting amounts to be rejected');
            } catch (ValidationException $error) {
                $this->assertStringContainsString('Row 3, column L', $error->errors()['dataImportErrors'][0]);
                $this->assertSame(3, $project->data()->count());
            }
        } finally {
            $book->disconnectWorksheets();
            unlink($path);
            if (isset($export)) {
                unlink($export);
            }
        }
    }

    public function test_localized_headers_and_existing_assigned_amounts_can_be_edited(): void
    {
        $project = $this->sourceProject();
        $path = tempnam(sys_get_temp_dir(), 'localized');
        $book = new Spreadsheet;
        try {
            foreach ([
                ['Asignado en dólares', 'Asignado en euros'],
                ['Assegnato in dollari', 'Assegnato in euro'],
                ['Contabilizado en dólares', 'Contabilizado en euros'],
                ['Contabilizzato in dollari', 'Contabilizzato in euro'],
                ['Assigned $', 'Assigned €'],
                ['Booked $', 'Booked €'],
                ['booked', 'booked_euros'],
            ] as [$usd, $eur]) {
                $book->getActiveSheet()->fromArray([
                    ['area', 'description', 'qty', 'unit price', 'global price', $usd, $eur],
                    ['Safety', 'Equipment', 1, 100, 100, 80, 40],
                ]);
                (new Xlsx($book))->save($path);
                $this->assertSame(1, app(ProjectDataExcelImporter::class)->import($project, $path));
            }
            $this->assertEquals(560, $project->data()->sum('booked'));
            $this->assertEquals(280, $project->data()->sum('booked_euros'));
            $row = $project->data()->firstOrFail();
            Livewire::actingAs(User::findOrFail($project->created_by))->test(DataTable::class, ['project' => $project])
                ->call('openEditModal', $row->id)->assertSee('Assigned')
                ->set('editData.booked', '90')->call('updateData')->assertHasNoErrors();
            $this->assertEquals(90, $row->refresh()->booked);
            $this->assertEquals(45, $row->booked_euros);
        } finally {
            $book->disconnectWorksheets();
            unlink($path);
        }
    }

    private function sourceProject(): Project
    {
        $this->seed();

        return Project::create([
            'company_id' => Company::where('company_code', 'CIESA')->value('id'),
            'created_by' => User::where('email', 'test@example.com')->value('id'),
            'name' => 'Export source', 'pda_code' => 'EXPORT-SOURCE',
            'forecast_start_date' => '2026-01-01', 'forecast_end_date' => '2027-12-31',
            'rate' => 2, 'state' => 'Planning', 'investments' => 'Innovation',
            'justification' => 'Normal Capex', 'classification_of_investments' => 'Buildings',
        ]);
    }
}
