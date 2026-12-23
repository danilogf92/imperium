<?php

namespace App\Filament\Resources\JobTitles;

use App\Filament\Resources\JobTitles\Pages\ManageJobTitles;
use App\Models\JobTitle;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class JobTitleResource extends Resource
{
    protected static ?string $model = JobTitle::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBriefcase;
    protected static ?string $recordTitleAttribute = 'name';
    protected static ?int $navigationSort = 4;

    public static function getNavigationGroup(): ?string
    {
        return __('resource.navigation.group.user');
    }

    public static function getModelLabel(): string { return 'Cargo'; }
    public static function getPluralModelLabel(): string { return 'Cargos'; }

    public static function canDelete(Model $record): bool
    {
        return parent::canDelete($record) && ! $record->users()->exists();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nombre del cargo')->required()->maxLength(255)->unique(ignoreRecord: true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Cargo')->searchable()->sortable(),
            TextColumn::make('users_count')->counts('users')->label('Usuarios')->sortable(),
        ])->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageJobTitles::route('/')];
    }
}
