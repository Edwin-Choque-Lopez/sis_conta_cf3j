<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Empleados del Campo Ferial, sus cuentas de acceso (usuarios) y las sesiones
return new class extends Migration
{
    // Crea las tablas
    public function up(): void
    {
        // Personal de la empresa (todos los campos obligatorios)
        Schema::create('empleados', function (Blueprint $table) {
            $table->id();
            $table->string('ci', 30)->unique()->comment('Cédula de identidad: 5 a 10 dígitos y complemento opcional (1234567-1B)');
            $table->string('nombres', 35)->comment('Solo letras y espacios');
            $table->string('apellidos', 35)->comment('Solo letras y espacios');
            $table->string('cargo', 100)->comment('Solo letras y espacios');
            $table->boolean('estado')->default(true)->comment('false: no puede iniciar sesión');
        });

        // Cuenta de acceso de un empleado (los roles y permisos los guarda Spatie)
        Schema::create('usuarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empleado_id')->unique()->constrained('empleados')->restrictOnDelete();
            $table->string('email', 60)->unique();
            $table->string('password_hash', 255)->comment('Contraseña cifrada con bcrypt');
            $table->boolean('estado')->default(true)->comment('false: no puede iniciar sesión');
        });

        // Sesiones abiertas (user_id es el id de la tabla usuarios)
        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    // Elimina las tablas
    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('usuarios');
        Schema::dropIfExists('empleados');
    }
};
