<?php

namespace App\Filament\Pages;

use App\Models\Branch;
use App\Support\BranchContext;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    protected static ?string $navigationLabel = 'Inicio';

    protected static ?string $title = 'Panel Principal';

    public function mount(): void
    {
        if (auth()->user()?->hasGlobalBranchAccess() ?? false) {
            $activeBranchId = BranchContext::activeBranchId();
            $this->filters['branch_id'] = $activeBranchId !== null ? (string) $activeBranchId : null;
        }
    }

    public function filtersForm(Schema $schema): Schema
    {
        if (! (auth()->user()?->hasGlobalBranchAccess() ?? false)) {
            return $schema->components([]);
        }

        return $schema->components([
            Section::make()
                ->columnSpanFull()
                ->schema([
                    Select::make('branch_id')
                        ->label('Ver datos de la sucursal (sincronizado con todo el sistema)')
                        ->placeholder('Todas las sucursales (Vista global)')
                        ->options(fn (): array => Branch::query()
                            ->where('is_active', true)
                            ->orderBy('id')
                            ->pluck('name', 'id')
                            ->all())
                        ->live()
                        ->afterStateUpdated(function ($state): void {
                            BranchContext::set(filled($state) ? (int) $state : null);
                            $this->redirect(static::getUrl(), navigate: false);
                        }),
                ]),
        ]);
    }
}
