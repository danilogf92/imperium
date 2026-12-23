<?php

namespace App\Livewire\Project;

use App\Enums\ProjectPermissionEnum;
use App\Models\Project;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class ExcelImports extends Component
{
    #[Locked]
    public ?string $selected = null;

    #[Locked]
    public int $quantity = 0;

    #[Locked]
    public ?string $result = null;

    private function companies(ProjectPermissionEnum $permission): array
    {
        $user = auth()->user();
        abort_unless($user?->is_active, 403);

        return $user->companyIdsForPermission($permission);
    }

    private function deletableCompanies(): array
    {
        return array_intersect(
            $this->companies(ProjectPermissionEnum::View),
            $this->companies(ProjectPermissionEnum::Delete),
        );
    }

    public function confirm(string $id): void
    {
        abort_unless(Str::isUlid($id), 404);
        $members = Project::where('excel_import_id', $id)->get(['company_id', 'imported_from_excel']);
        abort_if($members->isEmpty(), 404);
        abort_if($members->contains('imported_from_excel', '!=', true)
            || array_diff($members->pluck('company_id')->all(), $this->deletableCompanies()), 403);

        $this->resetValidation();
        $this->result = null;
        $this->selected = $id;
        $this->quantity = $members->count();
        $this->dispatch('open-modal', 'delete-excel-import');
    }

    public function cancel(): void
    {
        $this->reset('selected', 'quantity');
        $this->resetValidation();
        $this->dispatch('close-modal', 'delete-excel-import');
    }

    public function deleteImport(): void
    {
        abort_unless($this->selected && $this->quantity > 0, 403);

        try {
            $deleted = DB::transaction(function () {
                // Never scope the lock to a filter, a page or just the permitted subset.
                $projects = Project::where('excel_import_id', $this->selected)
                    ->orderBy('id')->lockForUpdate()->get();
                $allowed = $this->deletableCompanies();
                if ($projects->count() !== $this->quantity || $projects->contains(
                    fn (Project $project) => ! $project->imported_from_excel
                        || ! in_array((int) $project->company_id, $allowed, true)
                )) {
                    return false;
                }

                foreach ($projects as $project) {
                    // Keep Eloquent audit events and the existing database cascades.
                    if (! $project->delete()) {
                        throw new \RuntimeException('Project deletion was vetoed.');
                    }
                }

                return true;
            });
        } catch (\Throwable $error) {
            report($error);
            $deleted = false;
        }

        if (! $deleted) {
            $this->addError('batch', __('Import not deleted. Check the projects and permissions, then try again.'));

            return;
        }

        $this->result = __('Import deleted. Projects removed: :count.', ['count' => $this->quantity]);
        $this->cancel();
        $this->dispatch('excel-import-deleted');
    }

    #[On('project-created')]
    #[On('project-updated')]
    #[On('project-deleted')]
    public function refreshImports(): void
    {
        $this->result = null;
    }

    public function render(): View
    {
        $visible = $this->companies(ProjectPermissionEnum::View);
        $deletable = $this->companies(ProjectPermissionEnum::Delete);
        $groups = Project::query()->whereNotNull('excel_import_id')
            ->select('excel_import_id', 'company_id', 'project_order_year')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('excel_import_id', 'company_id', 'project_order_year')
            ->orderByDesc('excel_import_id')->get()->groupBy('excel_import_id')
            ->filter(fn ($rows) => ! array_diff($rows->pluck('company_id')->all(), $visible))
            ->map(fn ($rows) => [
                'count' => $rows->sum('total'),
                'years' => $rows->pluck('project_order_year')->unique()->implode(', '),
                'canDelete' => ! array_diff($rows->pluck('company_id')->all(), $deletable),
                'plants' => $rows->pluck('company_id')->unique(),
            ]);

        return view('livewire.project.excel-imports', [
            'groups' => $groups,
            'plants' => \App\Models\Company::whereIn('id', $visible)->pluck('company_code', 'id'),
        ]);
    }
}
