<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/** Representa una cuenta; su negocio y sus permisos se asignan desde el backend. */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'auth_version'])]
class User extends Authenticatable
{
    /** Roles del personal que el administrador gestiona desde Usuarios. */
    public const STAFF_ROLES = ['admin', 'dispatcher', 'delivery'];

    /** Roles que administran la atención del negocio (ven y avanzan los pedidos pagados). */
    public const FULFILLMENT_ROLES = ['admin', 'dispatcher'];

    /** @use HasFactory<UserFactory> */
    use BelongsToTenant, HasApiTokens, HasFactory, Notifiable;

    /** Versión de acceso con la que se emitió el token de esta solicitud; -1 si no hay un token propio. */
    public function tokenAuthVersion(): int
    {
        $token = $this->currentAccessToken();

        return $token instanceof PersonalAccessToken ? (int) $token->auth_version : -1;
    }

    /** Obtiene el negocio al que pertenece esta cuenta. */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function cart(): HasOne
    {
        return $this->hasOne(Cart::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'customer_id');
    }

    /** Guarda el correo en minúsculas y sin espacios exteriores. */
    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (string $value): string => mb_strtolower(trim($value)),
        );
    }

    /**
     * Maneja las fechas, protege la contraseña y convierte el estado a verdadero o falso.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'auth_version' => 'integer',
        ];
    }
}
