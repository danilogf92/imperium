<?php

namespace App\Livewire\Project;

use App\Enums\ProjectPermissionEnum;
use App\Models\Project;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Delete extends Component
{
    #[Locked]
    public int $projectId;

    #[Locked]
    public string $projectName;

    #[Locked]
    public bool $fromExcel;

    #[Locked]
    public bool $confirming = false;

    public function mount(Project $project): void
    {
        $this->projectId = (int) $project->getKey();
        $this->projectName = $project->name;
        $this->fromExcel = (bool) $project->imported_from_excel;
    }

    public function openModal(): void
    {
        $project = $this->authorizedProject()->firstOrFail();
        $this->projectName = $project->name;
        $this->resetValidation();
        $this->confirming = true;
        $this->dispatch('open-modal', $this->modalName());
    }

    public function closeModal(): void
    {
        $this->confirming = false;
        $this->resetValidation();
        $this->dispatch('close-modal', $this->modalName());
    }

    public function deleteProject(): void
    {
        abort_unless($this->confirming, 403);
        $query = $this->authorizedProject();

        try {
            DB::transaction(function () use ($query) {
                // Recheck plant permissions and lock only the confirmed project.
                $project = $query->lockForUpdate()->first();
                if (! $project || ! $project->delete()) {
                    throw new \RuntimeException('Project unavailable for deletion.');
                }
            });
        } catch (\Throwable $error) {
            report($error);
            $this->addError('deletion', __('Could not delete the project. Refresh the list and try again.'));

            return;
        }

        $this->closeModal();
        $this->dispatch('project-deleted', projectId: $this->projectId);
    }

    public function render(): View
    {
        return view('livewire.project.delete', [
            'modalName' => $this->modalName(),
        ]);
    }

    private function authorizedProject(): Builder
    {
        $user = auth()->user();
        abort_unless($user?->is_active, 403);

        return Project::query()->whereKey($this->projectId)->whereIn(
            'company_id',
            $user->companiesForPermissionQuery(ProjectPermissionEnum::Delete)
                ->select('companies.id')->reorder()
        );
    }

    private function modalName(): string
    {
        return 'delete-project-'.$this->projectId;
    }
}
