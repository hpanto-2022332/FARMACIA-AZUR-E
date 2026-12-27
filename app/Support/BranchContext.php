<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\User;

class BranchContext
{
    public const SESSION_KEY = 'azur_active_branch_id';

    /**
     * Devuelve el ID de la sucursal activa para el usuario actual.
     * - Empleadas de sede fija: SIEMPRE su branch_id asignado (ignora sesión).
     * - Super Admin / Supervisoras: el ID elegido en el menú lateral, o null (Ambas sedes).
     */
    public static function activeBranchId(?User $user = null): ?int
    {
        $user ??= auth()->user();

        if (! $user) {
            return null;
        }

        if (! $user->hasGlobalBranchAccess()) {
            return $user->branch_id ? (int) $user->branch_id : null;
        }

        $raw = session(self::SESSION_KEY);
        if (is_numeric($raw) && (int) $raw > 0) {
            return (int) $raw;
        }

        return null;
    }

    /**
     * Devuelve el modelo Branch activo (o null si está viendo ambas sedes).
     */
    public static function activeBranch(?User $user = null): ?Branch
    {
        $branchId = static::activeBranchId($user);

        return $branchId ? Branch::query()->find($branchId) : null;
    }

    /**
     * Cambia la sucursal global en sesión (solo permitido para Super Admin y Supervisoras).
     */
    public static function set(?int $branchId, ?User $user = null): void
    {
        $user ??= auth()->user();

        if (! $user || ! $user->hasGlobalBranchAccess()) {
            abort(403, 'Solo el Super Admin o Supervisoras pueden cambiar la sucursal visualizada.');
        }

        if ($branchId === null || $branchId <= 0) {
            session()->forget(self::SESSION_KEY);

            return;
        }

        $exists = Branch::query()->whereKey($branchId)->where('is_active', true)->exists();
        if (! $exists) {
            session()->forget(self::SESSION_KEY);

            return;
        }

        session([self::SESSION_KEY => $branchId]);
    }

    /**
     * Etiqueta corta amigable para el selector del menú principal.
     */
    public static function shortName(Branch $branch): string
    {
        return match (strtoupper((string) $branch->code)) {
            'SUM-01' => 'Sumpango',
            'GUA-01' => 'La Capital',
            default => str_replace('Sucursal ', '', $branch->name),
        };
    }
}
