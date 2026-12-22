<?php

namespace App\Filament\Resources\SensorReadings\Tables;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
// EditAction intentionally removed — sensor data must not be manually modified
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use App\Models\Faculty;

class SensorReadingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->heading('Kelola Data')
            ->description('Tambah data kualitas udara atau hapus data korup dari sensor. Data tidak dapat diedit secara manual.')
            ->columns([
                TextColumn::make('faculty_id')
                    ->label('ID Node')
                    ->sortable()
                    ->badge()
                    ->color('primary')
                    ->alignCenter(),

                TextColumn::make('faculty.name')
                    ->label('Fakultas')
                    ->searchable()
                    ->sortable()
                    ->weight('medium'),

                TextColumn::make('recorded_at')
                    ->label('Waktu')
                    ->dateTime('d M Y H:i')
                    ->sortable(),

                TextColumn::make('temperature')
                    ->label('Suhu (°C)')
                    ->sortable()
                    ->formatStateUsing(function ($state, $record): string {
                        $status = $record->temperature_status;
                        $bg     = $status === 'Baik' ? '#16a34a' : '#d97706';
                        $val    = number_format((float) $state, 1, ',', '.') . ' °C';

                        return '<span style="display:inline-flex;align-items:center;gap:0.4rem;white-space:nowrap;">'
                            . '<span style="color:#f59e0b;font-weight:500;">' . $val . '</span>'
                            . '<span style="background:' . $bg . ';color:#ffffff;font-size:0.7rem;font-weight:600;padding:0.12rem 0.5rem;border-radius:9999px;line-height:1.3;">' . $status . '</span>'
                            . '</span>';
                    })
                    ->html(),

                TextColumn::make('humidity')
                    ->label('Kelembaban (%)')
                    ->sortable()
                    ->formatStateUsing(function ($state, $record): string {
                        $status = $record->humidity_status;
                        $bg     = $status === 'Baik' ? '#16a34a' : '#d97706';
                        $val    = number_format((float) $state, 1, ',', '.') . '%';

                        return '<span style="display:inline-flex;align-items:center;gap:0.4rem;white-space:nowrap;">'
                            . '<span style="font-weight:500;">' . $val . '</span>'
                            . '<span style="background:' . $bg . ';color:#ffffff;font-size:0.7rem;font-weight:600;padding:0.12rem 0.5rem;border-radius:9999px;line-height:1.3;">' . $status . '</span>'
                            . '</span>';
                    })
                    ->html(),

                TextColumn::make('co2')
                    ->label('CO₂ (ppm)')
                    ->sortable()
                    ->formatStateUsing(function ($state, $record): string {
                        $status = $record->co2_status;
                        $bg     = $status === 'Baik' ? '#16a34a' : '#d97706';
                        $val    = number_format((float) $state, 1, ',', '.') . ' ppm';

                        return '<span style="display:inline-flex;align-items:center;gap:0.4rem;white-space:nowrap;">'
                            . '<span style="font-weight:500;">' . $val . '</span>'
                            . '<span style="background:' . $bg . ';color:#ffffff;font-size:0.7rem;font-weight:600;padding:0.12rem 0.5rem;border-radius:9999px;line-height:1.3;">' . $status . '</span>'
                            . '</span>';
                    })
                    ->html(),
            ])
            ->defaultSort('recorded_at', 'desc')
            ->filters([
                SelectFilter::make('faculty_id')
                    ->label('Semua Fakultas')
                    ->options(fn () => Faculty::orderBy('name')->pluck('name', 'id'))
                    ->placeholder('Semua Fakultas'),
            ])
            ->filtersFormMaxHeight('300px')
            ->recordActions([
                // Edit removed — sensor data must not be manually modified
                DeleteAction::make()
                    ->icon('heroicon-m-trash')
                    ->iconButton()
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Hapus Data Sensor?')
                    ->modalDescription('Hanya hapus jika data ini korup atau tidak valid dari sensor. Tindakan ini tidak dapat dibatalkan.')
                    ->modalSubmitActionLabel('Ya, Hapus'),
            ])
            ->toolbarActions([
                \Filament\Actions\BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->requiresConfirmation()
                        ->modalHeading('Hapus Data Terpilih?')
                        ->modalDescription('Hanya hapus jika data-data ini korup atau tidak valid dari sensor. Tindakan ini tidak dapat dibatalkan.')
                        ->modalSubmitActionLabel('Ya, Hapus Semua'),
                ]),
            ])
            // No headerActions — Create removed (IoT-only data source)
            ->headerActions([
                CreateAction::make()
                    ->label('Tambah Data')
                    ->icon('heroicon-m-plus')
                    ->color('primary'),
            ])
            ->emptyStateHeading('Belum Ada Data Sensor')
            ->emptyStateDescription('Data akan muncul otomatis ketika perangkat IoT mengirimkan pembacaan.')
            ->emptyStateIcon('heroicon-o-signal')
            ->striped();
    }
}
