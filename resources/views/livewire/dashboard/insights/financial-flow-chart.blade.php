<x-dashboard-chart-card
    title="{{ __('Financial commitment flow') }}"
    subtitle="{{ __('Budgeted, assigned, executed and real value in the selected currency') }}"
    filename="financial-commitment-flow"
    height="30rem">
    <livewire:livewire-column-chart
        key="{{ $financialFlowChart->reactiveKey() }}"
        :column-chart-model="$financialFlowChart" />
</x-dashboard-chart-card>
