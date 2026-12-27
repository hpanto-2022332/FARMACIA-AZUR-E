<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LaboratoryResource\Pages\ManageLaboratories;
use App\Models\Branch;
use App\Models\Laboratory;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class LaboratoryResource extends Resource
{
    protected static ?string $model = Laboratory::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedBeaker;

    protected static string | UnitEnum | null $navigationGroup = 'Catálogo Farmacéutico';

    protected static ?string $navigationLabel = 'Casas Farmacéuticas';

    protected static ?string $modelLabel = 'Casa Farmacéutica';

    protected static ?string $pluralModelLabel = 'Casas Farmacéuticas';

    protected static ?int $navigationSort = 2;

    public static function canViewAny(): bool
    {
        return auth()->user()?->canManageCatalog() ?? false;
    }

    public static function getViewAnyAuthorizationResponse(): Response
    {
        return static::canViewAny() ? Response::allow() : Response::deny();
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function getCreateAuthorizationResponse(): Response
    {
        return static::canViewAny() ? Response::allow() : Response::deny();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function getEditAuthorizationResponse(Model $record): Response
    {
        return static::canViewAny() ? Response::allow() : Response::deny();
    }

    public static function canDelete(Model $record): bool
    {
        return auth()->user()?->isSuperAdmin() ?? false;
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return static::canDelete($record) ? Response::allow() : Response::deny();
    }

    public static function canDeleteAny(): bool
    {
        return auth()->user()?->isSuperAdmin() ?? false;
    }

    public static function getDeleteAnyAuthorizationResponse(): Response
    {
        return static::canDeleteAny() ? Response::allow() : Response::deny();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nombre de la casa farmacéutica')
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(255),
                Toggle::make('is_active')
                    ->label('Activo')
                    ->default(true),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();
        $isGlobal = $user?->hasGlobalBranchAccess() ?? false;
        $scopedBranchId = ($user && ! $isGlobal) ? $user->branch_id : null;

        return parent::getEloquentQuery()
            ->withCount([
                'products as products_count' => fn (Builder $query): Builder => $scopedBranchId !== null
                    ? $query->forBranch((int) $scopedBranchId)
                    : $query,
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Casa Farmacéutica')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('products_count')
                    ->label('Medicamentos')
                    ->badge()
                    ->color('info')
                    ->tooltip('Haz clic para ver los medicamentos de esta casa farmacéutica')
                    ->action(
                        Action::make('ver_medicamentos_badge')
                            ->modalWidth('5xl')
                            ->modalHeading(fn (Laboratory $record): string => "Medicamentos — {$record->name}")
                            ->modalSubmitAction(false)
                            ->modalCancelActionLabel('Cerrar')
                            ->modalContent(fn (Laboratory $record) => static::renderProductsModal($record))
                    ),
                IconColumn::make('is_active')
                    ->label('Activo')
                    ->boolean(),
            ])
            ->recordActions([
                Action::make('ver_medicamentos')
                    ->label('Ver medicamentos')
                    ->icon(Heroicon::OutlinedQueueList)
                    ->color('info')
                    ->modalWidth('5xl')
                    ->modalHeading(fn (Laboratory $record): string => "Medicamentos — {$record->name}")
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Cerrar')
                    ->modalContent(fn (Laboratory $record) => static::renderProductsModal($record)),
                EditAction::make()->label('Editar'),
                DeleteAction::make()->label('Eliminar'),
            ]);
    }

    protected static function renderProductsModal(Laboratory $record)
    {
        $user = auth()->user();
        $isGlobal = $user?->hasGlobalBranchAccess() ?? false;
        $scopedBranchId = ($user && ! $isGlobal) ? $user->branch_id : null;
        $today = now()->toDateString();

        $branches = Branch::query()
            ->where('is_active', true)
            ->when($scopedBranchId !== null, fn ($q) => $q->whereKey($scopedBranchId))
            ->orderBy('id')
            ->get();

        $query = $record->products()->with(['presentations', 'branchProducts']);
        if ($scopedBranchId !== null) {
            $query->forBranch((int) $scopedBranchId);
        }

        $totalCount = (clone $query)->count();

        foreach ($branches as $branch) {
            $alias = 'stock_branch_' . $branch->id;
            $query->withSum(['inventoryBatches as ' . $alias => fn ($q) => $q
                ->where('branch_id', $branch->id)
                ->where('expiration_date', '>=', $today),
            ], 'quantity');
        }

        $products = $query->orderBy('name')->limit(300)->get();

        return view('filament.laboratories.products-modal', [
            'laboratory' => $record,
            'products' => $products,
            'branches' => $branches,
            'scopedBranchId' => $scopedBranchId,
            'totalCount' => $totalCount,
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageLaboratories::route('/'),
        ];
    }
}

