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

#[Fillable(['branch_id', 'name', 'email', 'password', 'is_active', 'has_email_authentication'])]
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
     * Indica si el usuario tiene visibilidad global de todas las sucursales.
     */
    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super_admin') || is_null($this->branch_id);
    }

    /**
     * Regla de negocio: solo el Administrador o Encargado de Sucursal pueden anular ventas.
     */
    public function canVoidSales(): bool
    {
        return $this->isSuperAdmin() || $this->hasAnyRole(['super_admin', 'encargado_sucursal']);
    }

    /**
     * Determina si el usuario puede crear o modificar categorías, laboratorios y productos.
     */
    public function canManageCatalog(): bool
    {
        return $this->isSuperAdmin() || $this->hasAnyRole(['super_admin', 'encargado_sucursal', 'farmaceutico', 'bodeguero']);
    }

    /**
     * Determina si el usuario puede gestionar lotes, kardex y traslados de inventario.
     */
    public function canManageInventory(): bool
    {
        return $this->isSuperAdmin() || $this->hasAnyRole(['super_admin', 'encargado_sucursal', 'farmaceutico', 'bodeguero']);
    }

    /**
     * Determina si el empleado puede ingresar al panel administrativo de Filament.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        // Solo los usuarios internos activos pueden acceder al panel administrativo.
        return (bool) ($this->is_active ?? true);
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
