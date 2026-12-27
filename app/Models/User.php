<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\Email\Contracts\HasEmailAuthentication;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['branch_id', 'name', 'username', 'email', 'password', 'is_active', 'has_email_authentication'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasEmailAuthentication
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'has_email_authentication' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            $raw = preg_replace('/[^a-z0-9._-]/', '', mb_strtolower(trim((string) $user->username)));

            if ($raw === '' && filled($user->email)) {
                $local = explode('@', (string) $user->email)[0] ?? 'usuario';
                $raw = preg_replace('/[^a-z0-9._-]/', '', mb_strtolower(trim($local))) ?: 'usuario';
            }

            if ($raw === '') {
                $raw = 'usuario';
            }

            $base = mb_substr($raw, 0, 50);
            $candidate = $base;
            $suffix = 2;

            while (
                static::query()
                    ->where('username', $candidate)
                    ->when($user->exists, fn ($q) => $q->whereKeyNot($user->id))
                    ->exists()
            ) {
                $candidate = $base . $suffix;
                $suffix++;
            }

            $user->username = $candidate;
        });
    }

    /**
     * Sucursal a la que pertenece el empleado (null para Super Admin global).
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Movimientos de inventario realizados por este usuario.
     */
    public function inventoryMovements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    /**
     * Indica si el usuario es Super Administrador con privilegios totales.
     */
    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super_admin');
    }

    /**
     * Indica si el usuario tiene acceso operativo a ambas sucursales (Super Admin o Supervisora).
     */
    public function hasGlobalBranchAccess(): bool
    {
        return $this->isSuperAdmin() || $this->hasRole('supervisora');
    }

    /**
     * Indica si el usuario está autorizado para consultar u operar sobre una sucursal específica.
     */
    public function canAccessBranch(?int $branchId): bool
    {
        if ($this->hasGlobalBranchAccess()) {
            return true;
        }

        return $this->branch_id !== null
            && $branchId !== null
            && (int) $this->branch_id === (int) $branchId;
    }

    /**
     * Regla de negocio: solo el Super Admin puede anular ventas en el registro interno.
     */
    public function canVoidSales(): bool
    {
        return $this->isSuperAdmin();
    }

    /**
     * Determina si el usuario puede consultar y administrar categorías, laboratorios y productos.
     */
    public function canManageCatalog(): bool
    {
        return $this->isSuperAdmin() || $this->hasAnyRole(['super_admin', 'supervisora', 'encargado_sucursal', 'farmaceutico', 'bodeguero', 'empleada', 'cajero']);
    }

    /**
     * Determina si el usuario puede gestionar bodega (lotes, kardex y traslados entre sucursales).
     */
    public function canManageInventory(): bool
    {
        return $this->isSuperAdmin() || $this->hasAnyRole(['super_admin', 'supervisora', 'encargado_sucursal', 'farmaceutico', 'bodeguero', 'empleada', 'cajero']);
    }

    /**
     * Determina si el usuario puede importar y parametrizar inventario masivo desde Excel.
     */
    public function canImportInventoryExcel(): bool
    {
        return $this->isSuperAdmin() || $this->hasAnyRole(['super_admin', 'supervisora', 'encargado_sucursal']);
    }

    /**
     * Registro interno de ventas y tickets: reservado exclusivamente al Super Admin.
     */
    public function canViewInternalSales(): bool
    {
        return $this->isSuperAdmin();
    }

    /**
     * Cierres mensuales y reportes contables consolidados: exclusivo de Super Admin.
     */
    public function canViewAccounting(): bool
    {
        return $this->isSuperAdmin();
    }

    /**
     * Determina si el empleado puede ingresar al panel administrativo de Filament.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        // Solo usuarios internos activos con rol operativo válido y sucursal asignada (salvo roles globales).
        return $this->is_active === true
            && $this->hasAnyRole([
                'super_admin',
                'supervisora',
                'encargado_sucursal',
                'farmaceutico',
                'empleada',
                'cajero',
                'bodeguero',
            ])
            && ($this->hasGlobalBranchAccess() || $this->branch_id !== null);
    }

    /**
     * Indica si este usuario tiene activado el código de verificación 2FA por correo.
     */
    public function hasEmailAuthentication(): bool
    {
        return (bool) $this->has_email_authentication;
    }

    /**
     * Activa o desactiva el código de verificación 2FA por correo desde el perfil de usuario.
     */
    public function toggleEmailAuthentication(bool $condition): void
    {
        $this->has_email_authentication = $condition;
        $this->save();
    }
}
