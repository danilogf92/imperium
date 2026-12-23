<section x-show="activeSection === 'upload'" x-cloak class="rounded-xl border bg-white p-4 text-sm"
    x-data="{ uploading: false }" x-on:livewire-upload-start="uploading = true"
    x-on:livewire-upload-finish="uploading = false" x-on:livewire-upload-error="uploading = false"
    x-on:livewire-upload-cancel="uploading = false">
    <div class="grid gap-4 sm:grid-cols-3">
        <label class="min-w-0 font-semibold">{{ __('Plant') }}
            <select wire:model.live="capexCompany" class="mt-1 block w-full rounded-md text-sm" @disabled($companies->count() < 2)>
                <option value="">{{ __('Select a plant') }}</option>
                @foreach ($companies as $plant)
                    <option value="{{ $plant->id }}">{{ $plant->company_code }} · {{ $plant->company_name }}</option>
                @endforeach
            </select>
        </label>
        <label class="font-semibold">{{ __('Year') }}
            <select wire:model.live="capexYear" class="mt-1 block w-full rounded-md text-sm">
                <option value="">—</option>
                @foreach (range(2000, 2099) as $year)
                    <option value="{{ $year }}">{{ $year }}</option>
                @endforeach
            </select>
        </label>
        <div class="font-semibold">{{ __('CAPEX rate') }} · EUR → USD
            <output class="mt-1 block rounded-md bg-slate-100 p-2">{{ $capexRate ?? '—' }}</output>
        </div>
    </div>
    @error('capexCompany') <p role="alert" class="mt-2 text-red-600">{{ $message }}</p> @enderror
    @error('capexYear')
        <p role="alert" class="mt-2 text-red-600">{{ $message }}
            @if (auth()->user()->can_access_admin)
                <a class="underline" href="{{ route('capex.config') }}">{{ __('Config') }}</a>
            @endif
        </p>
    @enderror
    <label class="my-4 block rounded-lg border border-dashed p-3 font-semibold">
        Excel (.xlsx)
        <input type="file" wire:model="capexFile" accept=".xlsx" class="mt-2 block w-full min-w-0 font-normal"
            wire:loading.attr="disabled" wire:target="uploadProjects">
    </label>
    @if ($capexFile)
        <p class="mb-2 break-all">{{ $capexFile->getClientOriginalName() }}</p>
    @endif
    @error('capexFile') <p class="my-2 text-red-600" role="alert">{{ $message }}</p> @enderror
    <p x-show="uploading" role="status">{{ __('Uploading...') }}</p>
    <button type="button" wire:click="uploadProjects" wire:loading.attr="disabled" x-show="!uploading"
        @disabled(!$capexReady || !$capexRate)
        class="rounded-lg bg-blue-600 px-4 py-2 font-semibold text-white disabled:opacity-50">
        <span wire:loading.remove wire:target="uploadProjects">{{ __('Import projects') }}</span>
        <span wire:loading wire:target="uploadProjects">{{ __('Importing projects…') }}</span>
    </button>
</section>
