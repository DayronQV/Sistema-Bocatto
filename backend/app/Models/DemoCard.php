<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\DemoCardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Representa saldo ficticio del negocio; los datos de validación nunca se serializan. */
#[Fillable(['number_digest', 'last_four', 'holder_name', 'expires_on', 'cvv_hash', 'balance', 'is_active'])]
class DemoCard extends Model
{
    /** @use HasFactory<DemoCardFactory> */
    use BelongsToTenant, HasFactory;

    protected $hidden = ['number_digest', 'cvv_hash'];

    protected function casts(): array
    {
        return ['balance' => 'decimal:2', 'expires_on' => 'date', 'is_active' => 'boolean'];
    }

    /** La clave de Laravel protege también la búsqueda de números ficticios. */
    public static function digest(string $number): string
    {
        return hash_hmac('sha256', 'demo-card-number:'.$number, app('encrypter')->getKey());
    }
}
