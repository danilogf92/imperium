<?php

namespace App\Livewire\Forms;

use App\Enums\ProjectPermissionEnum;
use App\Enums\ProjectStateEnum;
use App\Models\Company;
use App\Models\Project;
use App\Models\User;
use App\Validation\ProjectCreateValidation;
use App\Validation\ProjectUpdateValidation;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Form;

class ProjectForm extends Form
{
    public int|string|null $company_id = null;

    /** @var array<int, int|string> */
    public array $owner_ids = [];

    public ?string $sap_order = null;

    public ?string $order = null;

    public ?int $project_id = null;

    public string $company_code = '';

    public string $name = '';

    public string $pda_code = '';

    public string $rate = '';

    public string $state = ProjectStateEnum::Planning->value;

    public string $investments = '';

    public string $justification = '';

    public string $classification_of_investments = '';

    public ?string $forecast_start_date = null;

    public ?string $forecast_end_date = null;

    public ?string $remembered_forecast_start_date = null;

    public ?string $remembered_forecast_end_date = null;

    public ?string $approve_date = null;

    public ?string $close_date = null;

    public ?string $quartile_date = null;

    public bool $data_uploaded = false;

    public function updateCompanyCode(User $user): void
    {
        $this->company_code = '';
        $this->pda_code = '';

        $company = $this->findAvailableCompany($user);

        if ($company) {
            $this->company_code = $this->normalizeCode($company->company_code);
        }
    }

    /**
     * @throws ValidationException
     */
    public function store(User $user, ?string $excelImportId = null): Project
    {
        $company = $this->findCompanyForPermission(
            $user,
            ProjectPermissionEnum::Create
        );

        if (! $company) {
            throw ValidationException::withMessages([
                'form.company_id' => __('You cannot create projects in the selected company.'),
            ]);
        }

        $validated = $this->validatedData($company);

        $ownerIds = $validated['owner_ids'] ?? [];
        unset($validated['owner_ids']);

        $project = Project::create([
            'imported_from_excel' => $excelImportId !== null,
            'excel_import_id' => $excelImportId,
            ...$validated,
            'created_by' => $user->getKey(),
            'responsible_id' => null,
        ]);

        $project->owners()->sync($ownerIds);

        return $project;
    }

    public function setProject(Project $project): void
    {
        $companyCode = $this->normalizeCode(
            $project->company?->company_code ?? ''
        );

        $pdaPrefix = $companyCode.(str_starts_with($project->pda_code, $companyCode.'_') ? '_' : '-');

        $this->project_id = (int) $project->getKey();
        $this->company_id = (int) $project->company_id;
        $this->owner_ids = $project->owners()
            ->pluck('owners.id')
            ->map(fn ($id): int => (int) $id)
            ->all();
        $this->sap_order = $project->sap_order;
        $this->order = $project->order;
        $this->company_code = $companyCode;
        $this->name = $project->name;

        $this->pda_code = str_starts_with($project->pda_code, $pdaPrefix)
            ? substr($project->pda_code, strlen($pdaPrefix))
            : $project->pda_code;

        $this->rate = (string) $project->rate;
        $this->state = $project->state->value;
        $this->investments = $project->investments->value;
        $this->justification = $project->justification->value;
        $this->classification_of_investments =
            $project->classification_of_investments->value;

        $this->forecast_start_date =
            $project->forecast_start_date?->format('Y-m-d');

        $this->forecast_end_date =
            $project->forecast_end_date?->format('Y-m-d');

        $this->rememberForecastDates();

        $this->approve_date =
            $project->approve_date?->format('Y-m-d');

        $this->close_date =
            $project->close_date?->format('Y-m-d');

        $this->quartile_date =
            $project->quartile_date?->format('Y-m-d');

        $this->data_uploaded = (bool) $project->data_uploaded;

        $this->resetValidation();
    }

    public function update(User $user): Project
    {
        $project = $this->findAvailableProject($user);

        $company = $this->findCompanyForPermission(
            $user,
            ProjectPermissionEnum::Update
        );

        if (! $company) {
            throw ValidationException::withMessages([
                'form.company_id' => __('You cannot edit projects in the selected company.'),
            ]);
        }

        $validated = $this->validatedData($company, $project);
        $ownerIds = $validated['owner_ids'] ?? [];
        unset($validated['owner_ids']);

        $project->update($validated);
        $project->owners()->sync($ownerIds);

        return $project;
    }

    public function resetForm(): void
    {
        $this->reset();
        $this->state = ProjectStateEnum::Planning->value;
        $this->resetValidation();
    }

    public function handleStateChange(): void
    {
        if ($this->isPostponed()) {
            $this->rememberForecastDates();
            $this->forecast_start_date = null;
            $this->forecast_end_date = null;
        } else {
            $this->forecast_start_date ??= $this->remembered_forecast_start_date;
            $this->forecast_end_date ??= $this->remembered_forecast_end_date;
        }

        $this->resetValidation();
    }

    private function findAvailableCompany(User $user): ?Company
    {
        if (! $this->company_id) {
            return null;
        }

        return $user
            ->availableCompaniesQuery()
            ->select([
                'companies.id',
                'companies.company_code',
            ])
            ->find($this->company_id);
    }

    private function findCompanyForPermission(
        User $user,
        ProjectPermissionEnum $permission
    ): ?Company {
        if (! $this->company_id) {
            return null;
        }

        return $user
            ->companiesForPermissionQuery($permission)
            ->select([
                'companies.id',
                'companies.company_code',
            ])
            ->find($this->company_id);
    }

    private function findAvailableProject(User $user): Project
    {
        return Project::query()
            ->whereIn(
                'company_id',
                $user
                    ->companiesForPermissionQuery(
                        ProjectPermissionEnum::Update
                    )
                    ->select('companies.id')
                    ->reorder()
            )
            ->findOrFail($this->project_id);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(
        Company $company,
        ?Project $project = null
    ): array {
        $this->prepareDataForValidation($company);

        $editablePdaCode = $this->normalizeCode($this->pda_code);
        $this->pda_code = $this->company_code.'-'.$editablePdaCode;

        try {
            $validatorClass = $project
                ? ProjectUpdateValidation::class
                : ProjectCreateValidation::class;

            $rules = $project
                ? ProjectUpdateValidation::rules($project)
                : ProjectCreateValidation::rules();

            /*
             * La validación base de order ya viene
             * de ProjectCreateValidation / ProjectUpdateValidation.
             *
             * El orden es único por empresa y año.
             */
            $rules['order'][] = $this->orderUniqueRule(
                $company,
                $project
            );

            /*
             * Postponed no requiere fechas de forecast.
             *
             * No modificamos las propiedades del formulario.
             * Por eso el usuario puede cambiar:
             *
             * Planning -> Postponed -> Planning
             *
             * y las fechas permanecen mientras no guarde.
             */
            if ($this->isPostponed()) {
                $rules['forecast_start_date'] = ['nullable'];
                $rules['forecast_end_date'] = ['nullable'];
                $rules['approve_date'] = ['nullable', 'date'];
                $rules['close_date'] = ['nullable', 'date'];
            }

            $validated = $this->validate(
                $rules,
                $validatorClass::messages(),
                $validatorClass::attributes(),
            );

            $validOwnerCount = $company->owners()
                ->whereKey($validated['owner_ids'] ?? [])
                ->count();

            if ($validOwnerCount !== count($validated['owner_ids'] ?? [])) {
                throw ValidationException::withMessages([
                    'form.owner_ids' => __('Every selected owner must belong to the project company.'),
                ]);
            }

            /*
             * Solo al guardar definitivamente como Postponed
             * eliminamos las fechas.
             */
            if ($this->isPostponed()) {
                $validated['forecast_start_date'] = null;
                $validated['forecast_end_date'] = null;
            }

            return $validated;
        } finally {
            $this->pda_code = $editablePdaCode;
        }
    }

    private function prepareDataForValidation(Company $company): void
    {
        $this->company_code = $this->normalizeCode(
            $company->company_code
        );

        $this->name = trim($this->name);
        $this->owner_ids = array_values(array_unique(array_map('intval', $this->owner_ids)));
        $this->sap_order = filled($this->sap_order) ? trim($this->sap_order) : null;

        $this->order = filled($this->order)
            ? strtolower(trim($this->order))
            : null;
    }

    private function orderUniqueRule(
        Company $company,
        ?Project $project = null
    ) {
        $year = (int) substr((string) $this->forecast_start_date, 0, 4);
        if (! $year || $this->isPostponed()) {
            $year = preg_match('/^[^-]+-(\d{2})-/', $this->pda_code, $matches)
                ? 2000 + (int) $matches[1] : 0;
        }

        $rule = Rule::unique('projects', 'order')
            ->where('company_id', $company->getKey())
            ->where('project_order_year', $year);

        if ($project) {
            $rule->ignore($project->getKey());
        }

        return $rule;
    }

    private function isPostponed(): bool
    {
        return $this->state === ProjectStateEnum::Postponed->value;
    }

    private function rememberForecastDates(): void
    {
        if (filled($this->forecast_start_date)) {
            $this->remembered_forecast_start_date = $this->forecast_start_date;
        }

        if (filled($this->forecast_end_date)) {
            $this->remembered_forecast_end_date = $this->forecast_end_date;
        }
    }

    private function normalizeCode(string $code): string
    {
        return strtoupper(trim($code));
    }
}
