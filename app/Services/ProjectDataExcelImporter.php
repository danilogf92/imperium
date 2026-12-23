<?php

namespace App\Services;

use App\Models\Data;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ProjectDataExcelImporter
{
    /**
     * Encabezados aceptados y el campo del modelo al que corresponden.
     */
    private const HEADER_MAP = [
        'area' => 'area',

        'group 1' => 'group_1',
        'group1' => 'group_1',

        'group 2' => 'group_2',
        'group2' => 'group_2',

        'description' => 'description',

        'general classification' => 'general_classification',
        'classification' => 'general_classification',

        'item type' => 'item_type',

        'unit' => 'unit',
        'qty' => 'qty',
        'quantity' => 'qty',

        'unit price' => 'unit_price',
        'unit price $' => 'unit_price',

        'global price' => 'global_price',
        'global price $' => 'global_price',
        'budgeted' => 'global_price',
        'budgeted $' => 'global_price',

        'global price €' => 'global_price_euros',
        'global price euros' => 'global_price_euros',
        'budgeted €' => 'global_price_euros',
        'budgeted euros' => 'global_price_euros',

        'stage' => 'stage',

        'real' => 'real_value',
        'real value' => 'real_value',
        'real $' => 'real_value',
        'real dollars' => 'real_value',
        'real value $' => 'real_value',

        'real €' => 'real_value_euros',
        'real euros' => 'real_value_euros',
        'real value €' => 'real_value_euros',
        'real value euros' => 'real_value_euros',

        'percentage' => 'percentage',

        'executed dollars' => 'executed_dollars',
        'executed $' => 'executed_dollars',

        'executed euros' => 'executed_euros',
        'executed €' => 'executed_euros',

        'supplier' => 'supplier',
        'code' => 'code',

        'order no' => 'order_no',
        'order no.' => 'order_no',
        'order number' => 'order_no',
        'order year' => 'order_year',
        'year' => 'order_year',

        'input num' => 'input_num',
        'input no' => 'input_num',
        'input no.' => 'input_num',
        'input number' => 'input_num',

        'observations' => 'observations',

        'booked' => 'booked',
        'booked $' => 'booked',
        'booked dollars' => 'booked',
        'assigned' => 'booked',
        'assigned $' => 'booked',
        'assigned dollars' => 'booked',

        'assigned €' => 'booked_euros',
        'assigned euros' => 'booked_euros',
        'booked €' => 'booked_euros',
        'booked euros' => 'booked_euros',
    ];

    /**
     * Para cada campo requerido se admite cualquiera de estos encabezados.
     */
    private const REQUIRED_FIELDS = [
        'area' => [
            'area',
        ],

        'description' => [
            'description',
        ],

        'qty' => [
            'qty',
            'quantity',
        ],

        'unit_price' => [
            'unit price',
            'unit price $',
        ],

        'global_price' => [
            'global price',
            'global price $',
            'budgeted',
            'budgeted $',
            'global price €',
            'global price euros',
            'budgeted €',
            'budgeted euros',
        ],
    ];

    private const NUMERIC_FIELDS = [
        'qty',
        'unit_price',
        'global_price',
        'global_price_euros',
        'real_value',
        'real_value_euros',
        'booked',
        'booked_euros',
        'percentage',
        'executed_dollars',
        'executed_euros',
        'order_year',
    ];

    public function import(Project $project, string $path): int
    {
        $rate = (float) $project->rate;

        if ($rate <= 0) {
            throw ValidationException::withMessages([
                'dataImportFile' => __('The project rate must be greater than zero before importing data.'),
            ]);
        }

        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);

        $spreadsheet = $reader->load($path);
        $sheet = $spreadsheet->getSheet(0);

        $rows = $sheet->toArray(
            null,
            true,
            true,
            false
        );

        $spreadsheet->disconnectWorksheets();

        if (count($rows) < 2) {
            throw ValidationException::withMessages([
                'dataImportFile' => __('The workbook must contain a header row and at least one data row.'),
            ]);
        }

        $aliases = $this->translatedHeaders();
        $headers = collect(array_shift($rows))
            ->map(fn ($header): string => $this->normalizeHeader($header))
            ->map(fn ($header): string => $aliases[$header] ?? $header)
            ->all();

        $headerIndexes = [];

        foreach ($headers as $index => $header) {
            if ($header !== '') {
                $headerIndexes[$header] = $index;
            }
        }

        $missingFields = $this->getMissingRequiredFields($headers);

        if ($missingFields !== []) {
            throw ValidationException::withMessages([
                'dataImportFile' => __('Missing required columns: :columns.', ['columns' => implode(', ', $missingFields)]),
            ]);
        }

        // Compare assigned aliases left to right so errors identify the conflicting cell.
        $columns = [];
        foreach ($headers as $index => $header) {
            $field = self::HEADER_MAP[$header] ?? null;
            if (in_array($field, ['booked', 'booked_euros'], true)) {
                $columns[$index] = $field;
            }
        }

        // Keep the original mapping precedence for all other fields.
        foreach (self::HEADER_MAP as $header => $field) {
            if (isset($headerIndexes[$header])) {
                $columns[$headerIndexes[$header]] = $field;
            }
        }

        $records = [];
        $errors = [];

        foreach ($rows as $offset => $row) {
            $excelRow = $offset + 2;

            if ($this->rowIsEmpty($row)) {
                continue;
            }

            $record = $this->emptyRecord();

            $assigned = [];
            foreach ($columns as $columnIndex => $field) {
                $header = $headers[$columnIndex];
                $value = $row[$columnIndex] ?? null;

                if (in_array($field, self::NUMERIC_FIELDS, true)) {
                    if (filled($value) && ! is_numeric($value)) {
                        $column = $this->columnLetter($columnIndex);
                        $errors[] = __('Row :value1, column :value2 (:value3): value must be numeric.', ['value1' => $excelRow, 'value2' => $column, 'value3' => $header]);
                        continue;
                    }

                    $amount = round((float) $value, 2);
                    if (in_array($field, ['booked', 'booked_euros'], true)) {
                        if (blank($value)) {
                            continue;
                        }

                        if (isset($assigned[$field]) && $assigned[$field] !== $amount) {
                            $errors[] = __('Row :row, column :column. Assigned amounts conflict.', [
                                'row' => $excelRow, 'column' => $this->columnLetter($columnIndex),
                            ]);
                            continue;
                        }
                        $assigned[$field] = $amount;
                    }

                    $record[$field] = $amount;

                    continue;
                }

                $record[$field] = filled($value)
                    ? trim((string) $value)
                    : null;
            }

            foreach (self::REQUIRED_FIELDS as $field => $acceptedHeaders) {
                // Keep the template columns mandatory, but preserve nullable text
                // from existing project rows when importing an exported workbook.
                if (in_array($field, ['area', 'description'], true)) {
                    continue;
                }

                $columnIndex = $this->findHeaderIndex($headerIndexes, $acceptedHeaders);
                $value = $columnIndex === null ? null : ($row[$columnIndex] ?? null);
                if ($value === null || trim((string) $value) === '') {
                    $column = $columnIndex === null ? '?' : $this->columnLetter($columnIndex);
                    $label = str_replace('_', ' ', $field);
                    $errors[] = __('Row :value1, column :value2 (:value3): value is required.', ['value1' => $excelRow, 'value2' => $column, 'value3' => $label]);
                }
            }

            if ($record['percentage'] < 0 || $record['percentage'] > 100) {
                $errors[] = __('Row :value1, percentage: value must be between 0 and 100.', ['value1' => $excelRow]);
            }

            if ($record['order_year'] && ($record['order_year'] < 2000 || $record['order_year'] > 2100)) {
                $errors[] = __('Row :value1, order year: value must be between 2000 and 2100.', ['value1' => $excelRow]);
            }

            foreach (
                [
                    'area',
                    'group_1',
                    'group_2',
                    'general_classification',
                    'item_type',
                    'unit',
                    'stage',
                    'supplier',
                    'code',
                    'order_no',
                    'input_num',
                ] as $field
            ) {
                if (mb_strlen((string) $record[$field]) > 255) {
                    $label = str_replace('_', ' ', $field);
                    $errors[] = __('Row :value1, :value2: exceeds 255 characters.', ['value1' => $excelRow, 'value2' => $label]);
                }
            }

            if (mb_strlen((string) $record['description']) > 10000) {
                $errors[] = __('Row :value1, description: exceeds 10,000 characters.', ['value1' => $excelRow]);
            }

            if (mb_strlen((string) $record['observations']) > 10000) {
                $errors[] = __('Row :value1, observations: exceeds 10,000 characters.', ['value1' => $excelRow]);
            }

            $record['project_id'] = $project->id;
            $record['order_year'] = filled($record['order_no'])
                ? ((int) ($record['order_year'] ?: $project->forecast_start_date?->format('Y') ?: now()->year))
                : null;

            \App\Services\Project\CapexConversion::completeImport($record, $rate);

            $records[] = $record;

            if (count($records) > 5000) {
                throw ValidationException::withMessages([
                    'dataImportFile' => __('A maximum of 5,000 rows can be imported at once.'),
                ]);
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages([
                'dataImportErrors' => array_slice($errors, 0, 50),
            ]);
        }

        if ($records === []) {
            throw ValidationException::withMessages([
                'dataImportFile' => __('No data rows were found in the workbook.'),
            ]);
        }

        DB::transaction(function () use ($project, $records): void {
            foreach ($records as $record) {
                Data::query()->create($record);
            }

            $project->update([
                'data_uploaded' => true,
            ]);
        });

        return count($records);
    }

    /**
     * Devuelve un registro con todos los campos del modelo Data.
     */
    private function emptyRecord(): array
    {
        return [
            'project_id' => null,
            'area' => null,
            'group_1' => null,
            'group_2' => null,
            'description' => null,
            'general_classification' => null,
            'item_type' => null,
            'unit' => null,
            'qty' => 0,
            'unit_price' => 0,
            'global_price' => 0,
            'stage' => null,
            'real_value' => 0,
            'percentage' => 0,
            'executed_dollars' => 0,
            'executed_euros' => 0,
            'supplier' => null,
            'code' => null,
            'order_no' => null,
            'order_year' => null,
            'input_num' => null,
            'observations' => null,
            'booked' => 0,
            'global_price_euros' => 0,
            'real_value_euros' => 0,
            'booked_euros' => 0,
        ];
    }

    /**
     * Comprueba los campos requeridos aceptando distintos encabezados.
     */
    private function getMissingRequiredFields(array $headers): array
    {
        $missing = [];

        foreach (self::REQUIRED_FIELDS as $field => $acceptedHeaders) {
            $found = collect($acceptedHeaders)
                ->contains(fn(string $header): bool => in_array(
                    $header,
                    $headers,
                    true
                ));

            if (! $found) {
                $missing[] = str_replace('_', ' ', $field);
            }
        }

        return $missing;
    }

    private function translatedHeaders(): array
    {
        $aliases = [
            'contabilizado $' => 'booked $', 'contabilizado €' => 'booked €',
            'contabilizado en dólares' => 'booked dollars', 'contabilizado en euros' => 'booked euros',
            'contabilizzato $' => 'booked $', 'contabilizzato €' => 'booked €',
            'contabilizzato in dollari' => 'booked dollars', 'contabilizzato in euro' => 'booked euros',
        ];
        $labels = [
            'Area', 'Description', 'Qty', 'Unit price', 'Budgeted $', 'Budgeted €',
            'Assigned $', 'Assigned €', 'Assigned Dollars', 'Assigned Euros',
            'Real $', 'Real €', 'Real Dollars', 'Real Euros',
            'Executed $', 'Executed €', 'Executed Dollars', 'Executed Euros',
        ];
        foreach (['es', 'it'] as $locale) {
            foreach ($labels as $label) {
                $aliases[$this->normalizeHeader(__($label, [], $locale))] = $this->normalizeHeader($label);
            }
        }

        return $aliases;
    }

    private function normalizeHeader(mixed $header): string
    {
        return (string) str((string) $header)
            ->replace("\u{00A0}", ' ')
            ->trim()
            ->lower()
            ->replace(['_', '-'], ' ')
            ->squish();
    }

    private function rowIsEmpty(array $row): bool
    {
        return collect($row)
            ->every(fn($value): bool => blank($value));
    }

    private function columnLetter(int $zeroBasedIndex): string
    {
        $index = $zeroBasedIndex + 1;
        $letters = '';

        while ($index > 0) {
            $index--;
            $letters = chr(65 + ($index % 26)).$letters;
            $index = intdiv($index, 26);
        }

        return $letters;
    }

    private function findHeaderIndex(array $headerIndexes, array $acceptedHeaders): ?int
    {
        foreach ($acceptedHeaders as $header) {
            if (array_key_exists($header, $headerIndexes)) {
                return $headerIndexes[$header];
            }
        }

        return null;
    }
}
