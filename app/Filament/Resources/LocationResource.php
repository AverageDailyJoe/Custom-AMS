<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LocationResource\Pages;
use App\Models\Location;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class LocationResource extends Resource
{
    protected static ?string $model = Location::class;

    protected static ?string $navigationIcon = 'heroicon-o-map-pin';

    protected static ?string $navigationGroup = 'Setup';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')->required()->maxLength(255),

            Forms\Components\TextInput::make('city')
                ->label('Kota')
                ->maxLength(100)
                ->helperText('Isi untuk lokasi fisik (Jakarta, Cikarang, Medan, ...). Kosongkan untuk lokasi payung seperti AREA.'),

            Forms\Components\Select::make('type')
                ->label('Tipe')
                ->options([
                    'kantor' => 'Kantor',
                    'pabrik' => 'Pabrik',
                    'gudang' => 'Gudang',
                    'cabang' => 'Cabang',
                    'area' => 'Area (payung)',
                ]),

            Forms\Components\Select::make('parent_id')
                ->label('Induk / Wilayah')
                ->relationship('parent', 'name')
                ->searchable()
                ->preload()
                ->placeholder('Tidak ada (lokasi mandiri)'),

            Forms\Components\Textarea::make('address')->maxLength(500),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),

                Tables\Columns\TextColumn::make('city')
                    ->label('Kota')
                    ->searchable()
                    ->placeholder('-'),

                Tables\Columns\TextColumn::make('type')
                    ->label('Tipe')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => match ($state) {
                        'kantor' => 'Kantor',
                        'pabrik' => 'Pabrik',
                        'gudang' => 'Gudang',
                        'cabang' => 'Cabang',
                        'area' => 'Area',
                        default => '-',
                    })
                    ->color(fn (?string $state) => match ($state) {
                        'pabrik' => 'warning',
                        'gudang' => 'info',
                        'area' => 'primary',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('parent.name')
                    ->label('Induk')
                    ->placeholder('-')
                    ->toggleable(),

                Tables\Columns\TextColumn::make('address')->limit(40)->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('assets_count')->counts('assets')->label('Assets'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLocations::route('/'),
            'create' => Pages\CreateLocation::route('/create'),
            'edit' => Pages\EditLocation::route('/{record}/edit'),
        ];
    }
}
