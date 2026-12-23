<?php

namespace App\Filament\Resources\Users\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Tables\Filters\SelectFilter;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('Name'))
                    ->searchable(),

                TextColumn::make('country.country_name')->label('Pais')->sortable()->searchable(),
                TextColumn::make('primaryCompany.company_name')->label('Planta principal')->sortable()->searchable(),
                TextColumn::make('companies.company_name')->label('Plantas asociadas')->badge()->separator(','),
                TextColumn::make('jobTitle.name')->label('Cargo')->sortable()->searchable(),

                TextColumn::make('roles.name')
                    ->extraCellAttributes(['data-mobile-secondary' => 'true'])
                    ->extraHeaderAttributes(['data-mobile-secondary' => 'true'])
                    ->label(__('Role'))
                    ->badge()
                    ->separator(','),

                TextColumn::make('email')
                    ->extraCellAttributes(['data-mobile-secondary' => 'true'])
                    ->extraHeaderAttributes(['data-mobile-secondary' => 'true'])
                    ->label(__('Email address'))
                    ->searchable(),
                TextColumn::make('email_verified_at')->label(__('Email verified at'))
                    ->extraCellAttributes(['data-mobile-secondary' => 'true'])
                    ->extraHeaderAttributes(['data-mobile-secondary' => 'true'])
                    ->dateTime()
                    ->sortable(),
                IconColumn::make('is_active')->label(__('Active'))
                    ->boolean(),

                IconColumn::make('can_access_admin')
                    ->extraCellAttributes(['data-mobile-secondary' => 'true'])
                    ->extraHeaderAttributes(['data-mobile-secondary' => 'true'])
                    ->label(__('Admin access'))
                    ->boolean(),


                TextColumn::make('area.name')
                    ->extraCellAttributes(['data-mobile-secondary' => 'true'])
                    ->extraHeaderAttributes(['data-mobile-secondary' => 'true'])
                    ->label(__('Area'))
                    ->sortable()
                    ->searchable(),

                TextColumn::make('created_at')->label(__('Created at'))
                    ->extraCellAttributes(['data-mobile-secondary' => 'true'])
                    ->extraHeaderAttributes(['data-mobile-secondary' => 'true'])
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')->label(__('Updated at'))
                    ->extraCellAttributes(['data-mobile-secondary' => 'true'])
                    ->extraHeaderAttributes(['data-mobile-secondary' => 'true'])
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('country')->label('Pais')->relationship('country', 'country_name'),
                SelectFilter::make('companies')->label('Plantas asociadas')->relationship('companies', 'company_name'),
                SelectFilter::make('jobTitle')->label('Cargo')->relationship('jobTitle', 'name'),
            ])
            ->recordActions([
                EditAction::make()->button()->outlined()->labeledFrom('md'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
