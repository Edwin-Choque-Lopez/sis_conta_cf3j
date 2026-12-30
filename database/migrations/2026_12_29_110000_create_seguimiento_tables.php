<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Seguimiento: quién hizo qué y cuándo (registros) y qué valor cambió (detalles). Solo inserción
return new class extends Migration
{
    // Crea las tablas
    public function up(): void
    {
        Schema::create('seguimiento_registros', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->id();
            $cf3j_tabla->foreignId('usuario_id')->nullable()->constrained('usuarios')->restrictOnDelete()->comment('Nulo: lo hizo el sistema (cierre automático)');
            $cf3j_tabla->string('tabla_afectada', 40);
            $cf3j_tabla->unsignedBigInteger('registro_id')->comment('Id en la tabla afectada (sin FK: apunta a tablas distintas)');
            $cf3j_tabla->unsignedBigInteger('comprobante_id')->nullable()->comment('Comprobante al que pertenece el cambio (sin FK)');
            $cf3j_tabla->string('referencia', 150)->comment('Nro. Doc. o nombre en ese momento');
            $cf3j_tabla->string('accion', 20)->comment('Clave de Seguimiento::ACCIONES');
            $cf3j_tabla->timestamp('fecha_hora')->useCurrent();
            $cf3j_tabla->string('ip_address', 45)->nullable();
            $cf3j_tabla->string('motivo', 300)->nullable()->comment('Motivo de la anulación o de la reapertura');

            $cf3j_tabla->index(['tabla_afectada', 'registro_id']);
            $cf3j_tabla->index('comprobante_id');
            $cf3j_tabla->index('fecha_hora');
        });

        Schema::create('seguimiento_detalles', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->id();
            $cf3j_tabla->foreignId('seguimiento_id')->constrained('seguimiento_registros')->restrictOnDelete();
            $cf3j_tabla->string('campo', 60);
            // mediumText: las 100 líneas de un comprobante, con sus glosas, no caben en los 64 KB de text
            $cf3j_tabla->mediumText('valor_anterior')->nullable()->comment('Nulo al crear');
            $cf3j_tabla->mediumText('valor_nuevo')->nullable()->comment('Nulo al eliminar');

            $cf3j_tabla->unique(['seguimiento_id', 'campo']);
        });
    }

    // Elimina las tablas
    public function down(): void
    {
        Schema::dropIfExists('seguimiento_detalles');
        Schema::dropIfExists('seguimiento_registros');
    }
};
