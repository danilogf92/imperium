<div>
    @if ($result)
        <p role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-900">
            {{ $result }}
        </p>
    @endif

    @if ($groups->isNotEmpty())
        <section class="module-accent-line dashboard-panel overflow-hidden">
            <header class="soft-title-surface border-b border-slate-200 px-4 py-3">
                <h2 class="text-sm font-semibold">{{ __('Excel imports') }} ({{ $groups->count() }})</h2>
            </header>
            <div class="divide-y divide-slate-200" style="max-height: 20rem; overflow-y: auto">
                @foreach ($groups as $id => $group)
                    <div wire:key="batch-{{ $id }}" class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
                        <div class="min-w-0">
                            <strong>{{ __('Batch') }} #{{ substr($id, -8) }}</strong>
                            <span> · {{ $group['plants']->map(fn ($plant) => $plants[$plant])->implode(', ') }} · {{ $group['years'] }}</span>
                            <p class="mt-1">{{ __('Projects in this import: :count', ['count' => $group['count']]) }}</p>
                        </div>
                        @if ($group['canDelete'])
                            <x-danger-button type="button" wire:click="confirm('{{ $id }}')" wire:loading.attr="disabled"
                                aria-label="{{ __('Delete import') }} #{{ substr($id, -8) }}">
                                {{ __('Delete import') }}
                            </x-danger-button>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <x-dialog-modal name="delete-excel-import" maxWidth="md" close-method="cancel">
        <x-slot name="title">{{ __('Delete import') }} #{{ substr($selected ?? '', -8) }}</x-slot>
        <x-slot name="content">
            <p class="font-semibold">{{ __('Projects in this import: :count', ['count' => $quantity]) }}</p>
            <p class="mt-2 text-sm">{{ __('All projects in this import will be deleted, including those hidden by filters.') }}</p>
            <p class="mt-2 text-sm font-semibold">{{ __('This action cannot be undone.') }}</p>
            @error('batch')
                <p role="alert" class="mt-3 rounded-lg border border-red-500 p-3 text-sm">{{ $message }}</p>
            @enderror
        </x-slot>
        <x-slot name="footer">
            <div class="flex flex-wrap justify-end gap-3">
                <x-secondary-button type="button" wire:click="cancel" wire:loading.attr="disabled">{{ __('Cancel') }}</x-secondary-button>
                <x-danger-button type="button" wire:click="deleteImport" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="deleteImport">{{ __('Delete import') }}</span>
                    <span wire:loading wire:target="deleteImport">{{ __('Deleting...') }}</span>
                </x-danger-button>
            </div>
        </x-slot>
    </x-dialog-modal>
</div>
