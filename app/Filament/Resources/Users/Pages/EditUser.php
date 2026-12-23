<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Validation\ValidationException;
use App\Services\User\UserOrganizationService;
use Illuminate\Database\Eloquent\Model;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected ?bool $hasDatabaseTransactions = true;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['company_ids'] = $this->record->companies()->pluck('companies.id')->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(UserOrganizationService::class)->save($record, $data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (
            (int) $this->record->getKey() === (int) auth()->id()
            && array_key_exists('is_active', $data)
            && ! (bool) $data['is_active']
        ) {
            throw ValidationException::withMessages([
                'data.is_active' => __('You cannot disable your own account. Another administrator must do it.'),
            ]);
        }

        if (
            (int) $this->record->getKey() === (int) auth()->id()
            && array_key_exists('can_access_admin', $data)
            && (bool) $data['can_access_admin'] !== (bool) $this->record->can_access_admin
        ) {
            throw ValidationException::withMessages([
                'data.can_access_admin' => __('You cannot change your own admin access. Another administrator must do it.'),
            ]);
        }

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
