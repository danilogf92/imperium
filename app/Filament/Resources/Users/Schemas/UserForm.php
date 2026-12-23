<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\Company;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Hash;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->label(__('Name'))
                    ->required(),

                TextInput::make('email')
                    ->label(__('Email address'))
                    ->email()
                    ->unique(ignoreRecord: true)
                    ->required(),

                DateTimePicker::make('email_verified_at')->label(__('Email verified at')),

                TextInput::make('password')->label(__('Password'))
                    ->password()
                    ->afterStateHydrated(fn (TextInput $component) => $component->state(''))
                    ->minLength(8)
                    ->required(fn(string $operation): bool => $operation === 'create')
                    ->dehydrated(fn($state) => filled($state))
                    ->dehydrateStateUsing(fn($state) => Hash::make($state)),

                Toggle::make('is_active')->label(__('Active'))
                    ->default(true)
                    ->disabled(fn ($record): bool => $record?->is(auth()->user()) ?? false)
                    ->required(),

                Toggle::make('can_access_admin')
                    ->label(__('Admin access'))
                    ->helperText(__('Admin users can enter Filament. Normal users only access the application.'))
                    ->default(false)
                    ->disabled(fn ($record): bool => $record?->is(auth()->user()) ?? false)
                    ->required(),

                Select::make('country_id')
                    ->label('Pais de la planta principal')
                    ->relationship('country', 'country_name')
                    ->searchable()->preload()->required()->live()
                    ->afterStateUpdated(fn (Set $set) => $set('primary_company_id', null)),

                Select::make('company_ids')
                    ->label('Plantas asociadas')
                    ->options(fn () => Company::query()->orderBy('company_name')->pluck('company_name', 'id'))
                    ->multiple()->searchable()->preload()->required()->live()
                    ->helperText('Puede asociar plantas de distintos paises. Los permisos se asignan mediante roles.'),

                Select::make('primary_company_id')
                    ->label('Planta principal')
                    ->options(fn (Get $get) => Company::query()
                        ->whereIn('id', $get('company_ids') ?: [])
                        ->whereHas('city', fn ($query) => $query->where('country_id', $get('country_id')))
                        ->orderBy('company_name')->pluck('company_name', 'id'))
                    ->searchable()->preload()->required(),

                Select::make('job_title_id')
                    ->label('Cargo')
                    ->relationship('jobTitle', 'name')
                    ->searchable()->preload()->required(),

                Select::make('area_id')
                    ->label(__('Area'))
                    ->relationship('area', 'name')
                    ->searchable()
                    ->preload()
                    ->nullable(),

                Select::make('roles')
                    ->label(__('Roles'))
                    ->relationship('roles', 'name')
                    ->multiple()
                    ->searchable()
                    ->preload(),
            ]);
    }
}
