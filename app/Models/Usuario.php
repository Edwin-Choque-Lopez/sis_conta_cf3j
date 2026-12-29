<?php

namespace App\Models;

use Database\Factories\UsuarioFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

// Cuenta de acceso de un personal; sus roles y permisos los maneja Spatie (HasRoles)
#[Table('usuarios', timestamps: false)]
#[Fillable(['personal_id', 'email', 'password_hash', 'estado'])]
#[Hidden(['password_hash'])]
class Usuario extends Authenticatable
{
    /** @use HasFactory<UsuarioFactory> */
    use HasFactory, HasRoles;

    // Rol con acceso total (ver Gate::before en AppServiceProvider)
    public const ROL_SUPER_ADMINISTRADOR = 'SUPER ADMINISTRADOR';

    // Rol del área contable
    public const ROL_CONTADOR = 'CONTADOR';

    // Error al intentar dar el rol SUPER ADMINISTRADOR a otra cuenta (solo existe uno)
    public const ERROR_ROL_UNICO = 'El rol SUPER ADMINISTRADOR es único: no se puede asignar a otro usuario.';

    // Error al intentar desactivar la cuenta o el personal del súper administrador
    public const ERROR_SUPER_ADMINISTRADOR_PROTEGIDO = 'Los datos del SUPER ADMINISTRADOR no se pueden desactivar.';

    // La contraseña está en la columna password_hash (esquema aprobado)
    protected $authPasswordName = 'password_hash';

    // Sin columna remember_token: el sistema no usa "recordarme"
    protected $rememberTokenName = '';

    // Conversión de tipos de las columnas
    protected function casts(): array
    {
        return [
            'password_hash' => 'hashed',
            'estado' => 'boolean',
        ];
    }

    // Personal dueño de la cuenta
    public function personal(): BelongsTo
    {
        return $this->belongsTo(Personal::class);
    }

    // Nombre para mostrar: el de su personal o, si no lo tiene, su correo
    public function nombreVisible(): string
    {
        return $this->personal?->nombre_completo ?? $this->email;
    }

    // Solo entra si la cuenta y el personal están activos
    public function puedeIniciarSesion(): bool
    {
        return $this->estado && (bool) $this->personal?->estado;
    }

    // ¿Es súper administrador?
    public function esSuperAdministrador(): bool
    {
        return $this->hasRole(self::ROL_SUPER_ADMINISTRADOR);
    }

    // ¿Es el único súper administrador que puede entrar? (no se le puede desactivar ni quitar el rol)
    public function esUltimoSuperAdministrador(): bool
    {
        if (! $this->esSuperAdministrador() || ! $this->puedeIniciarSesion()) {
            return false;
        }

        // Otros súper administradores con cuenta y personal activos
        $cf3j_otrosSuperAdministradores = static::role(self::ROL_SUPER_ADMINISTRADOR)
            ->whereKeyNot($this->id)
            ->where('estado', true)
            ->whereHas('personal', fn ($cf3j_consulta) => $cf3j_consulta->where('estado', true))
            ->count();

        return $cf3j_otrosSuperAdministradores === 0;
    }

    // ¿Puede dar este rol a alguien? Nadie otorga permisos que no tiene (evita la escalada de privilegios)
    public function puedeAsignarRol(Role $cf3j_rol): bool
    {
        // El rol SUPER ADMINISTRADOR es único: nadie lo asigna, ni siquiera el propio súper administrador
        if ($cf3j_rol->name === self::ROL_SUPER_ADMINISTRADOR) {
            return false;
        }

        if ($this->esSuperAdministrador()) {
            return true;
        }

        return $this->tieneTodosLosPermisos($cf3j_rol->permissions->pluck('name'));
    }

    // ¿Puede editar, desactivar o cambiar la contraseña de otro usuario? Solo si este no tiene más permisos
    public function puedeAdministrar(Usuario $cf3j_otroUsuario): bool
    {
        if ($this->esSuperAdministrador()) {
            return true;
        }

        return ! $cf3j_otroUsuario->esSuperAdministrador()
            && $this->tieneTodosLosPermisos($cf3j_otroUsuario->getAllPermissions()->pluck('name'));
    }

    // ¿Tiene todos los permisos de la lista?
    public function tieneTodosLosPermisos(iterable $cf3j_permisosRequeridos): bool
    {
        return collect($cf3j_permisosRequeridos)->diff($this->getAllPermissions()->pluck('name'))->isEmpty();
    }
}
