<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Documentos de identidad escaneados de una entidad (CI o NIT): una entidad puede tener varios (1:N)
return new class extends Migration
{
    // Crea la tabla
    public function up(): void
    {
        Schema::create('documentos_identidad_entidad', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->id();
            $cf3j_tabla->foreignId('entidad_id')->constrained('entidades')->restrictOnDelete()->comment('Entidad a la que identifica');
            $cf3j_tabla->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete()->comment('Usuario que lo subió o reemplazó');
            $cf3j_tabla->string('tipo', 3)->comment('CI o NIT (sin tabla de tipos: son los únicos que se escanean)');
            $cf3j_tabla->string('ruta_archivo', 500)->comment('Ruta en el disco privado (storage/app/private)');
        });
    }

    // Elimina la tabla
    public function down(): void
    {
        Schema::dropIfExists('documentos_identidad_entidad');
    }
};
