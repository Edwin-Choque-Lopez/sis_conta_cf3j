<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Personal del Campo Ferial, sus cuentas de acceso (usuarios) y las sesiones
return new class extends Migration
{
    // Crea las tablas
    public function up(): void
    {
        // Personal de la empresa (todos los campos obligatorios)
        Schema::create('personal', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->id();
            $cf3j_tabla->string('ci', 15)->unique()->comment('Cédula de identidad: 5 a 10 dígitos, E- al inicio si es de extranjero y complemento opcional (1234567-1B, E-1234567)');
            $cf3j_tabla->string('nombres', 35)->comment('Solo letras y espacios');
            $cf3j_tabla->string('apellidos', 35)->comment('Solo letras y espacios');
            $cf3j_tabla->string('cargo', 100)->comment('Solo letras y espacios');
            $cf3j_tabla->boolean('estado')->default(true)->comment('false: no puede iniciar sesión');
        });

        // Cuenta de acceso de un personal (los roles y permisos los guarda Spatie)
        Schema::create('usuarios', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->id();
            $cf3j_tabla->foreignId('personal_id')->unique()->constrained('personal')->restrictOnDelete();
            $cf3j_tabla->string('email', 60)->unique();
            $cf3j_tabla->string('password_hash', 255)->comment('Contraseña cifrada con bcrypt');
            $cf3j_tabla->boolean('estado')->default(true)->comment('false: no puede iniciar sesión');
        });

        // Sesiones abiertas (user_id es el id de la tabla usuarios)
        Schema::create('sessions', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->string('id')->primary();
            $cf3j_tabla->foreignId('user_id')->nullable()->index();
            $cf3j_tabla->string('ip_address', 45)->nullable();
            $cf3j_tabla->text('user_agent')->nullable();
            $cf3j_tabla->longText('payload');
            $cf3j_tabla->integer('last_activity')->index();
        });
    }

    // Elimina las tablas
    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('usuarios');
        Schema::dropIfExists('personal');
    }
};
