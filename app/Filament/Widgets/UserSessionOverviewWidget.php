<?php

namespace App\Filament\Widgets;

use App\Support\BranchContext;
use Filament\Facades\Filament;
use Filament\Widgets\Widget;

class UserSessionOverviewWidget extends Widget
{
    protected static ?int $sort = -3;

    protected int | string | array $columnSpan = 'full';

    protected string $view = 'filament.widgets.user-session-overview-widget';

    public static function canView(): bool
    {
        return Filament::auth()->check();
    }

    /**
     * Prepara los datos del empleado autenticado (rol, sucursal asignada y accesos rápidos).
     *
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $user = auth()->user();
        $user?->loadMissing(['branch', 'roles']);

        $roleKey = $user?->roles->first()?->name ?? ($user?->isSuperAdmin() ? 'super_admin' : 'empleada');

        $roleLabels = [
            'super_admin' => 'Super Administrador',
            'supervisora' => 'Supervisora (2 Sucursales)',
            'encargado_sucursal' => 'Encargado de Sucursal',
            'farmaceutico' => 'Farmacéutico',
            'empleada' => 'Empleada (Caja y Bodega)',
            'cajero' => 'Cajero (POS y Bodega)',
            'bodeguero' => 'Bodeguero',
        ];

        $initials = collect(explode(' ', trim((string) $user?->name)))
            ->filter()
            ->take(2)
            ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');

        $activeBranch = BranchContext::activeBranch($user);
        if ($user?->hasGlobalBranchAccess()) {
            $branchLabel = $activeBranch
                ? "Viendo: {$activeBranch->name}"
                : 'Ambas sucursales (Global)';
        } else {
            $branchLabel = $user?->branch?->name ?? 'Sin sucursal asignada';
        }

        return [
            'user' => $user,
            'initials' => $initials !== '' ? $initials : 'US',
            'roleLabel' => $roleLabels[$roleKey] ?? ucfirst(str_replace('_', ' ', $roleKey)),
            'branchLabel' => $branchLabel,
            'logoutUrl' => Filament::getLogoutUrl(),
            'posUrl' => url('/admin/pos-cashier-page'),
            'profileUrl' => Filament::getProfileUrl(),
        ];
    }
}
