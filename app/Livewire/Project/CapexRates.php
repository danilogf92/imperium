<?php

namespace App\Livewire\Project;

use App\Models\ProjectRateSetting;
use App\Services\Project\CapexConversion;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

class CapexRates extends Component
{
    public string $year = '';
    public string $rate = '';

    #[Locked]
    public ?int $editing = null;

    public function edit(int $year): void
    {
        $this->authorizeAdmin();
        $row = DB::table('capex_rates')->where('year', $year)->firstOrFail();
        $this->resetValidation();
        $this->editing = $year;
        $this->year = (string) $year;
        $this->rate = number_format($row->rate, 2, '.', '');
    }

    public function cancel(): void
    {
        $this->reset();
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->authorizeAdmin();
        $limits = ProjectRateSetting::current();
        $this->validate([
            'year' => ['required', 'integer', 'between:2000,2099',
                $this->editing ? 'in:'.$this->editing : 'unique:capex_rates,year'],
            'rate' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'between:'.$limits->min_rate.','.$limits->max_rate],
        ], ['year.unique' => __('This year already has a rate.')], [
            'year' => __('Year'), 'rate' => __('CAPEX rate'),
        ]);

        if ($this->editing) {
            CapexConversion::changeRate($this->editing, (float) $this->rate);
        } else {
            DB::table('capex_rates')->insert(['year' => $this->year, 'rate' => $this->rate]);
        }
        session()->flash('capexSaved', __('Rate saved for :year.', ['year' => $this->year]));

        $this->cancel();
    }

    private function authorizeAdmin(): void
    {
        $user = auth()->user();
        abort_unless($user?->is_active && $user->can_access_admin, 403);
    }

    #[\Livewire\Attributes\Layout('layouts.app')]
    public function render(): View
    {
        $this->authorizeAdmin();

        return view('livewire.project.capex-rates', [
            'rates' => DB::table('capex_rates')->orderByDesc('year')->get(),
            'limits' => ProjectRateSetting::current(),
        ]);
    }
}
