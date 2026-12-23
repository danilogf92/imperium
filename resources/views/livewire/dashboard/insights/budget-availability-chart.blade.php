<x-dashboard-chart-card
    title="{{ __('Committed vs available budget') }}"
    subtitle="{{ __('Share of budget already assigned and the remaining uncommitted balance') }}"
    filename="committed-vs-available-budget"
    height="30rem">
    <livewire:livewire-pie-chart
        key="{{ $budgetAvailabilityChart->reactiveKey() }}"
        :pie-chart-model="$budgetAvailabilityChart" />
</x-dashboard-chart-card>
