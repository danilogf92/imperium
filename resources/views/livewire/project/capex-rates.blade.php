<div class="dashboard-page-shell">
    <x-unified-table-theme />
    <style>
        .capex-config .capex-columns {
            display: grid;
            gap: 1.5rem;
            align-items: start;
            grid-template-columns: minmax(0, 1fr);
        }
        .capex-config .capex-fields {
            display: grid;
            align-items: start;
            gap: 1rem;
        }
        .capex-config .capex-fields input { height: 2.75rem; }
        .capex-config .capex-submit { display: flex; gap: .5rem; }
        .capex-config .capex-submit button { min-height: 2.75rem; }
        .capex-config .unified-data-table { width: 100%; table-layout: fixed; }
        .capex-config .unified-data-table :is(td, th) { padding-inline: .5rem; overflow-wrap: anywhere; }
        .capex-config tr[aria-current="true"] > td { background: var(--unified-table-row-hover); }
        .capex-config .capex-edit { color: #1d4ed8; }
        .dark .capex-config .capex-edit { color: #93c5fd; }
        .dark .capex-config [role="alert"] ul { color: #fca5a5; }
        .dark .capex-config [role="status"] { background: #052e26; color: #a7f3d0; border-color: #065f46; }
        @media (min-width: 48rem) {
            .capex-config .capex-fields { grid-template-columns: 1fr 1.5fr auto; }
            .capex-config .capex-submit { margin-top: 1.5rem; }
        }
        @media (min-width: 75rem) {
            .capex-config .capex-columns { grid-template-columns: minmax(36rem, 1.3fr) minmax(0, 1fr); }
        }
    </style>

    <div class="dashboard-page-content capex-config space-y-6">
        <section class="module-accent-line dashboard-panel overflow-hidden rounded-2xl border border-slate-200 shadow-sm">
            <header class="soft-title-surface border-b border-slate-200 px-5 py-4">
                <h1 class="text-xl font-bold">{{ __('Config') }}</h1>
            </header>

            <div class="capex-columns p-4 sm:p-6">
                <div class="min-w-0 space-y-5">
                    <div>
                        <h2 class="text-base font-bold">{{ __('CAPEX rate') }} · EUR → USD</h2>
                        <p class="mt-1 text-sm" style="color: var(--app-subtle)">
                            {{ __('Editing a rate recalculates existing projects for that year.') }}
                        </p>
                    </div>

                    <form wire:submit="save" novalidate class="space-y-3">
                        @if ($editing)
                            <p class="capex-edit text-sm font-semibold" aria-live="polite">
                                {{ __('Editing rate for :year', ['year' => $editing]) }}
                            </p>
                        @endif

                        <div class="capex-fields">
                            <div>
                                <label for="capex-year" class="block text-sm font-semibold">{{ __('Year') }}</label>
                                <x-text-input id="capex-year" type="number" inputmode="numeric" min="2000" max="2099"
                                    class="mt-1 block w-full rounded-lg border-slate-300 text-sm"
                                    wire:model="year" required :readonly="$editing !== null"
                                    aria-invalid="{{ $errors->has('year') ? 'true' : 'false' }}" aria-describedby="year-error" />
                                <div id="year-error" role="alert">
                                    <x-input-error :messages="$errors->get('year')" class="mt-1" />
                                </div>
                            </div>
                            <div>
                                <label for="capex-rate" class="block text-sm font-semibold">{{ __('CAPEX rate') }}</label>
                                <x-text-input id="capex-rate" type="number" inputmode="decimal" step="0.01"
                                    class="mt-1 block w-full rounded-lg border-slate-300 text-sm"
                                    min="{{ $limits->min_rate }}" max="{{ $limits->max_rate }}" wire:model="rate" required
                                    aria-invalid="{{ $errors->has('rate') ? 'true' : 'false' }}" aria-describedby="rate-range rate-error" />
                                <div id="rate-error" role="alert">
                                    <x-input-error :messages="$errors->get('rate')" class="mt-1" />
                                </div>
                                <p id="rate-range" class="mt-1 text-xs" style="color: var(--app-subtle)">
                                    {{ __('Range: :min – :max', ['min' => (float) $limits->min_rate, 'max' => (float) $limits->max_rate]) }}
                                </p>
                            </div>
                            <div class="capex-submit">
                                <x-tools-button type="submit" variant="primary" wire:target="save">
                                    <span wire:loading.remove wire:target="save">{{ __('Save') }}</span>
                                    <span wire:loading wire:target="save">{{ __('Saving...') }}</span>
                                </x-tools-button>
                                @if ($editing)
                                    <x-tools-button wire:click="cancel">{{ __('Cancel') }}</x-tools-button>
                                @endif
                            </div>
                        </div>
                        @if (session('capexSaved'))
                            <p role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                                {{ session('capexSaved') }}
                            </p>
                        @endif
                    </form>
                </div>

                <div class="unified-table-shell">
                    <div class="unified-table-scroll" style="border-radius: inherit">
                        <table class="unified-data-table text-center" aria-label="{{ __('CAPEX rate') }}">
                            <thead>
                                <tr>
                                    <th scope="col" class="text-center">{{ __('Year') }}</th>
                                    <th scope="col" class="text-center">{{ __('CAPEX rate') }}</th>
                                    <th scope="col" class="text-center">{{ __('Actions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($rates as $item)
                                    <tr wire:key="rate-{{ $item->year }}" aria-current="{{ $editing === (int) $item->year ? 'true' : 'false' }}">
                                        <td class="font-semibold">{{ $item->year }}</td>
                                        <td>{{ number_format($item->rate, 2, '.', '') }}</td>
                                        <td>
                                            <button type="button" class="capex-edit rounded-md px-2 py-2 text-sm font-semibold hover:underline"
                                                wire:click="edit({{ $item->year }})" wire:loading.attr="disabled"
                                                aria-label="{{ __('Edit') }} {{ $item->year }}">
                                                {{ __('Edit') }}
                                            </button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3">{{ __('No CAPEX rates yet.') }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>
    </div>
</div>
