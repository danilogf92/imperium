<?php

namespace App\Livewire\Project\Concerns;

use App\Enums\InvestmentClassificationEnum;
use App\Enums\ProjectPermissionEnum;
use App\Enums\ProjectStateEnum;
use App\Livewire\Forms\ProjectForm;
use App\Models\Owner;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;

trait ImportsCapexProjects
{
    public mixed $capexFile = null;

    public ?int $capexYear = null;
    public ?int $capexCompany = null;

    #[\Livewire\Attributes\Locked]
    public bool $capexReady = false;

    #[\Livewire\Attributes\Locked]
    public ?string $capexRate = null;

    #[\Livewire\Attributes\Locked]
    public ?int $importedCount = null;

    public function updatedCapexYear(): void
    {
        $this->previewCapex();
    }

    public function updatedCapexCompany(): void
    {
        $this->previewCapex();
    }

    public function updatedCapexFile(): void
    {
        $this->previewCapex();
    }

    private function previewCapex(): void
    {
        $this->reset('capexReady', 'importedCount');
        $this->resetValidation(['capexFile', 'capexYear', 'capexCompany']);
        $this->loadRate();
        if ($this->capexCompany && $this->capexFile && $this->capexRate) {
            $this->capexReady = $this->readCapex() !== null;
        }
    }

    private function loadRate(): void
    {
        $this->capexRate = null;
        if (! $this->capexYear) {
            return;
        }
        $this->validateOnly('capexYear', ['capexYear' => 'integer|between:2000,2099']);
        $rate = DB::table('capex_rates')->where('year', $this->capexYear)->value('rate');
        if ($rate === null) {
            $this->addError('capexYear', auth()->user()->can_access_admin
                ? __('Set the rate for :year in Config.', ['year' => $this->capexYear])
                : __('Ask an administrator to set the rate for :year.', ['year' => $this->capexYear]));

            return;
        }
        $this->capexRate = number_format($rate, 2, '.', '');
    }

    private function readCapex(): ?array
    {
        $user = auth()->user();
        abort_unless($user?->is_active, 403);
        $this->validate([
            'capexCompany' => 'required|integer',
            'capexYear' => 'required|integer|between:2000,2099',
            'capexFile' => 'required|file|extensions:xlsx|mimes:xlsx|max:10240',
        ]);
        $company = $user->companiesForPermissionQuery(ProjectPermissionEnum::Create)->find($this->capexCompany);
        abort_unless($company, 403);

        $path = $this->capexFile->getRealPath();
        $temporary = null;
        try {
            // Windows ZIP streams can fail on long Livewire upload paths.
            if (PHP_OS_FAMILY === 'Windows') {
                $temporary = tempnam(sys_get_temp_dir(), 'capex');
                if (! $temporary || ! copy($path, $temporary)) {
                    throw new \PhpOffice\PhpSpreadsheet\Reader\Exception('Cannot copy workbook.');
                }
                $path = $temporary;
            }
            $book = (new Xlsx)->setReadDataOnly(true)->load($path);
            $sheet = $book->getSheet(0);
            $rows = $sheet->rangeToArray('A1:J'.$sheet->getHighestDataRow(), null, false, false);
            $book->disconnectWorksheets();
        } catch (\PhpOffice\PhpSpreadsheet\Exception|\PhpOffice\PhpSpreadsheet\Reader\Exception $e) {
            $this->addError('capexFile', __('Invalid CAPEX workbook.'));

            return null;
        } finally {
            if ($temporary) {
                unlink($temporary);
            }
        }

        $headers = array_map(fn ($v) => preg_replace('/\s+/', ' ', trim((string) $v)), $rows[0]);
        if (array_slice($headers, 0, 8) !== ['SITE', 'Order', 'Code', 'PROJECT NAME', 'OWNER', 'JUSTIFICATION', 'INVESTMENT', 'BUDGET (k€)']
            || ! preg_match('/^CASH OUT (20\d{2}) \(k€\)$/', $headers[8], $matches)) {
            $this->addError('capexFile', __('Invalid CAPEX workbook.'));

            return null;
        }

        if ((int) $matches[1] !== $this->capexYear) {
            $this->addError('capexFile', __('The workbook year must be :year.', ['year' => $this->capexYear]));

            return null;
        }

        unset($rows[0]);
        foreach ($rows as $index => $row) {
            $rows[$index] = array_map(fn ($value) => trim((string) $value), $row);
            [$site, $order, $pda, $name, $owner, $reason, $investment, $budget] = $rows[$index];
            if (blank(implode('', $row)) || (in_array($site, ['Totale', 'Total'], true) && blank($row[2]) && blank($row[3]))) {
                unset($rows[$index]);
                continue;
            }
            if ($site !== $company->company_code) {
                $this->addError('capexFile', __('Row :row', ['row' => $index + 1]).' — '.__('Expected plant :plant.', ['plant' => $company->company_code]));

                return null;
            }
            $validator = validator(compact('order', 'owner', 'budget', 'pda', 'name', 'reason', 'investment'), [
                'order' => ['required', 'max:20', 'regex:/^\d+[a-z]*$/i'],
                'owner' => 'required|max:255',
                'name' => 'required|max:255',
                'reason' => ['required', \Illuminate\Validation\Rule::in(\App\Enums\ProjectJustificationEnum::values())],
                'investment' => ['required', \Illuminate\Validation\Rule::in(\App\Enums\InvestmentEnum::values())],
                'budget' => 'required|numeric|min:0|max:'.(99999.99999 / max(1, (float) $this->capexRate)),
            ]);
            if ($validator->fails() || ! preg_match('/^'.preg_quote($site, '/').'-(\d{2})-.+$/', $pda, $code)) {
                $this->addError('capexFile', __('Row :row', ['row' => $index + 1]).' — '.
                    ($validator->errors()->first() ?: __('The PDA code is required.')));

                return null;
            }

            $year = 2000 + (int) $code[1];
            if ($year !== $this->capexYear) {
                $message = __('The code must match the batch year :year.', ['year' => $this->capexYear]);
                if (! DB::table('capex_rates')->where('year', $year)->exists()) {
                    $message .= ' '.__('Set the rate for :year in Config.', ['year' => $year]);
                }
                $this->addError('capexFile', __('Row :row', ['row' => $index + 1]).' — '.$message);

                return null;
            }
        }

        if (! $rows) {
            $this->addError('capexFile', __('Invalid CAPEX workbook.'));

            return null;
        }

        return [$rows, $company];
    }

    public function uploadProjects(): void
    {
        $previous = $this->capexRate;
        $this->resetValidation(['capexFile', 'capexYear', 'capexCompany']);
        $this->loadRate();
        if ($this->capexYear && ! $this->capexRate) {
            $this->capexReady = false;

            return;
        }
        $batch = $this->readCapex();
        if (! $batch) {
            return;
        }
        if ($previous !== $this->capexRate) {
            $this->addError('capexFile', __('Review the updated rate and try again.'));

            return;
        }

        [$rows, $company] = $batch;
        $user = auth()->user();
        $year = (string) $this->capexYear;
        $rate = $this->capexRate;
        $count = DB::transaction(function () use ($rows, $user, $company, $year, $rate) {
            $locked = DB::table('capex_rates')->where('year', $year)->lockForUpdate()->value('rate');
            if ($locked != $rate) {
                throw ValidationException::withMessages(['capexFile' => __('Review the updated rate and try again.')]);
            }
            $importId = (string) \Illuminate\Support\Str::ulid();
            $count = 0;
            foreach ($rows as $index => $row) {
                [$site, $order, $code, $name, $owner, $reason, $investment, $budget] = $row;
                try {
                    $person = Owner::firstOrCreate(['name' => $owner]);
                    if ($person->wasRecentlyCreated) {
                        $person->companies()->attach($company);
                    }
                    $form = new ProjectForm($this, 'form');
                    $form->company_id = $company->id;
                    $form->owner_ids = [$person->id];
                    $form->order = $order;
                    $form->pda_code = substr($code, strlen($site) + 1);
                    $form->name = $name;
                    $form->rate = (string) $rate;
                    $form->state = ProjectStateEnum::Capex->value;
                    $form->justification = $reason;
                    $form->investments = $investment;
                    $form->classification_of_investments = InvestmentClassificationEnum::Other->value;
                    $form->forecast_start_date = "$year-01-01";
                    $form->forecast_end_date = "$year-12-31";
                    $form->data_uploaded = true;
                    $project = $form->store($user, excelImportId: $importId);
                    $euros = round($budget * 1000, 2);
                    $project->data()->create([
                        'description' => $name,
                        'currency_sources' => array_fill_keys(array_keys(\App\Support\Data\DataTableDefinition::DOLLAR_TO_EURO_COLUMNS), 'EUR'),
                        'global_price_euros' => $euros,
                        'global_price' => round($euros * $rate, 2),
                    ]);
                    $count++;
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(['capexFile' => __('Row :row', ['row' => $index + 1])
                        .' — '.implode(' ', $e->validator->errors()->all())]);
                }
            }

            return $count;
        });

        if (! $count) {
            $this->addError('capexFile', __('Invalid CAPEX workbook.'));

            return;
        }

        $this->closeCreateModal();
        $this->importedCount = $count;
        $this->dispatch('project-created');
    }
}
