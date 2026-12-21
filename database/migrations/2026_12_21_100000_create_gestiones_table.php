<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Gestiones (años contables): abiertas o cerradas, a mano o automáticamente, y su última reapertura
return new class extends Migration
{
    // Crea la tabla
    public function up(): void
    {
        Schema::create('gestiones', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->id();
            $cf3j_tabla->unsignedSmallInteger('anio')->unique()->comment('Año de la gestión (igual a comprobantes.gestion)');
            $cf3j_tabla->string('estado', 10)->default('ABIERTA')->comment('ABIERTA o CERRADA');
            $cf3j_tabla->string('tipo_cierre', 10)->nullable()->comment('MANUAL o AUTOMATICO (último cierre)');
            $cf3j_tabla->foreignId('cerrada_por')->nullable()->constrained('usuarios')->restrictOnDelete()->comment('Nulo si el cierre fue automático');
            $cf3j_tabla->timestamp('cerrada_en')->nullable();
            $cf3j_tabla->foreignId('reabierta_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $cf3j_tabla->timestamp('reabierta_en')->nullable()->comment('Última reapertura: el cierre automático llega un mes después');
            $cf3j_tabla->string('motivo_reapertura', 250)->nullable();
        });
    }

    // Elimina la tabla
    public function down(): void
    {
        Schema::dropIfExists('gestiones');
    }
};
