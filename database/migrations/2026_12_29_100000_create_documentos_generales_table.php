<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Documentos institucionales (contratos, solicitudes, reglamentos...): una sola tabla para todos los tipos
return new class extends Migration
{
    // Crea la tabla
    public function up(): void
    {
        Schema::create('documentos_generales', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->id();
            $cf3j_tabla->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete()->comment('Usuario que lo subió; no cambia al editar');
            $cf3j_tabla->string('tipo', 30)->comment('Clave de DocumentoGeneral::TIPOS (sin tabla de tipos)');
            $cf3j_tabla->string('titulo', 150)->comment('Título o nombre');
            $cf3j_tabla->string('numero', 50)->nullable()->comment('Número o código, ej.: ST-SOL-07/2025');
            $cf3j_tabla->date('fecha_documento')->nullable()->comment('Fecha del documento, no de la subida');
            $cf3j_tabla->string('relacionado', 150)->nullable()->comment('Persona o empresa a la que se refiere (texto libre)');
            $cf3j_tabla->string('descripcion', 300)->nullable();
            $cf3j_tabla->json('datos_adicionales')->nullable()->comment('Lo propio de cada tipo: [{dato, valor}]');
            $cf3j_tabla->text('texto_busqueda')->comment('Todos los datos juntos, sin tildes y en minúsculas; lo llena el modelo');
            $cf3j_tabla->string('ruta_archivo', 500)->comment('Ruta en el disco privado (storage/app/private)');
            $cf3j_tabla->timestamp('subido_en')->useCurrent();

            $cf3j_tabla->index(['tipo', 'numero']);
            $cf3j_tabla->index('fecha_documento');
        });
    }

    // Elimina la tabla
    public function down(): void
    {
        Schema::dropIfExists('documentos_generales');
    }
};
