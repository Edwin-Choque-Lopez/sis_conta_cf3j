<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Documentos institucionales (contratos, órdenes de servicio y solicitudes): una sola tabla para todos los tipos
return new class extends Migration
{
    // Crea la tabla
    public function up(): void
    {
        Schema::create('documentos_generales', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->id();
            $cf3j_tabla->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete()->comment('Usuario que lo subió; no cambia al editar');
            $cf3j_tabla->string('tipo', 30)->comment('Clave de DocumentoGeneral::TIPOS (sin tabla de tipos)');
            $cf3j_tabla->string('codigo', 50)->nullable()->comment('Opcional, ej.: ST-SOL-07/2025; el máximo está en DocumentoGeneral::MAX_CODIGO');
            $cf3j_tabla->string('referencia', 150)->nullable()->comment('De qué trata; opcional solo en la orden de servicio');
            $cf3j_tabla->string('razon_social', 150)->comment('Persona o empresa (texto libre)');
            $cf3j_tabla->text('texto_busqueda')->comment('Todos los datos juntos, sin tildes y en minúsculas; lo llena el modelo');
            $cf3j_tabla->string('ruta_archivo', 500)->comment('Ruta en el disco privado (storage/app/private)');
            $cf3j_tabla->timestamp('subido_en')->useCurrent();

            $cf3j_tabla->index(['tipo', 'codigo']);
            $cf3j_tabla->index('subido_en');
        });
    }

    // Elimina la tabla
    public function down(): void
    {
        Schema::dropIfExists('documentos_generales');
    }
};
