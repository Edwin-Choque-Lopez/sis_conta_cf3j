<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

// Usuario del sistema; sus roles y permisos los maneja Spatie (HasRoles)
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    // Rol con acceso total (ver Gate::before en AppServiceProvider)
    public const ROL_SUPER_ADMINISTRADOR = 'SUPER ADMINISTRADOR';

    // Rol del área contable
    public const ROL_CONTADOR = 'CONTADOR';

    // Conversión de tipos de las columnas
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
