<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Comprobante escaneado y firmado (un PDF por comprobante); sin tipo de documento, título ni descripción
return new class extends Migration
{
    // Crea la tabla
    public function up(): void
    {
        Schema::create('comprobantes_escaneados', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->id();
            $cf3j_tabla->foreignId('comprobante_id')->unique()->constrained('comprobantes')->restrictOnDelete()->comment('Comprobante al que pertenece (uno por comprobante)');
            $cf3j_tabla->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete()->comment('Usuario que lo subió o reemplazó');
            $cf3j_tabla->string('ruta_archivo', 500)->comment('Ruta en el disco privado (storage/app/private)');
        });
    }

    // Elimina la tabla
    public function down(): void
    {
        Schema::dropIfExists('comprobantes_escaneados');
    }
};
