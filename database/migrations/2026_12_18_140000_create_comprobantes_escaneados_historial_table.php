<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Escaneados anteriores de un comprobante (1:N): se guardan al editar sus datos o al reemplazar el PDF; nunca se borran
return new class extends Migration
{
    // Crea la tabla
    public function up(): void
    {
        Schema::create('comprobantes_escaneados_historial', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->id();
            $cf3j_tabla->foreignId('comprobante_id')->constrained('comprobantes')->restrictOnDelete()->comment('Comprobante al que perteneció');
            $cf3j_tabla->unsignedSmallInteger('gestion')->index()->comment('Año del comprobante, para buscarlo fácil');
            $cf3j_tabla->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete()->comment('Usuario que lo había subido');
            $cf3j_tabla->foreignId('desvinculado_por')->constrained('usuarios')->restrictOnDelete()->comment('Usuario que editó el comprobante o reemplazó el PDF');
            $cf3j_tabla->dateTime('desvinculado_en')->comment('Cuándo dejó de ser el escaneado vigente');
            $cf3j_tabla->string('motivo', 15)->comment('EDITADO (cambiaron los datos del comprobante) o REEMPLAZADO (se subió otro PDF)');
            $cf3j_tabla->string('ruta_archivo', 500)->comment('Ruta en el disco privado: comprobantes/historial/{gestión}/...');
        });
    }

    // Elimina la tabla
    public function down(): void
    {
        Schema::dropIfExists('comprobantes_escaneados_historial');
    }
};
