<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Comprobantes contables (cabecera) y su detalle (debe / haber por cuenta de movimiento)
return new class extends Migration
{
    // Crea las tablas
    public function up(): void
    {
        Schema::create('comprobantes', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->id();
            $cf3j_tabla->string('tipo_comprobante', 20)->comment('INGRESO, EGRESO o TRASPASO');
            $cf3j_tabla->string('clase_asiento', 10)->default('NORMAL')->comment('NORMAL, APERTURA, AJUSTE o CIERRE (los reportes excluyen el cierre)');
            $cf3j_tabla->date('fecha')->index()->comment('Fecha contable: del día 1 de su mes hasta hoy');
            $cf3j_tabla->unsignedSmallInteger('gestion')->comment('Año de la fecha');
            $cf3j_tabla->unsignedTinyInteger('mes')->comment('Mes de la fecha; la numeración se reinicia cada mes');
            $cf3j_tabla->unsignedInteger('numero_correlativo')->comment('Correlativo por tipo y mes (Nro. Doc. [tipo]-[mes][4 dígitos])');
            $cf3j_tabla->foreignId('entidad_id')->nullable()->constrained('entidades')->restrictOnDelete()->comment('Destinatario entidad (o personal_id)');
            $cf3j_tabla->foreignId('personal_id')->nullable()->constrained('personal')->restrictOnDelete()->comment('Destinatario personal (o entidad_id)');
            $cf3j_tabla->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete()->comment('Usuario que lo registró');
            $cf3j_tabla->string('moneda', 3)->default('BOB')->comment('Solo BOB: la empresa opera en bolivianos');
            $cf3j_tabla->decimal('tipo_cambio', 10, 4)->nullable()->comment('Bolivianos por dólar en su fecha (de cotizaciones o escrito); opcional');
            $cf3j_tabla->string('glosa_general', 250);
            $cf3j_tabla->string('tipo_documento', 15)->nullable()->comment('Documento de respaldo: CHEQUE, RECIBO o BANCO');
            $cf3j_tabla->string('numero_documento', 50)->nullable();
            $cf3j_tabla->string('estado', 10)->default('VIGENTE')->comment('VIGENTE o ANULADO (no se borran)');
            $cf3j_tabla->string('motivo_anulacion', 250)->nullable();
            $cf3j_tabla->foreignId('anulado_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $cf3j_tabla->timestamp('anulado_en')->nullable();

            // Calculada: el correlativo mientras está vigente y nulo al anularse, para que otro pueda usar ese número
            $cf3j_tabla->unsignedInteger('numero_vigente')->nullable()->virtualAs("case when estado = 'VIGENTE' then numero_correlativo end");

            // Nombre corto: el automático pasa los 64 caracteres que admite MariaDB
            $cf3j_tabla->unique(['tipo_comprobante', 'gestion', 'mes', 'numero_vigente'], 'comprobantes_numero_mensual_unique');
            $cf3j_tabla->index(['gestion', 'estado']);
        });

        Schema::create('detalle_comprobantes', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->id();
            $cf3j_tabla->foreignId('comprobante_id')->constrained('comprobantes')->restrictOnDelete();
            $cf3j_tabla->foreignId('cuenta_id')->constrained('plan_cuentas')->restrictOnDelete();
            $cf3j_tabla->unsignedSmallInteger('orden')->comment('Posición de la línea en el comprobante');
            $cf3j_tabla->string('glosa_linea', 250)->nullable();
            $cf3j_tabla->decimal('debe', 15, 2)->default(0);
            $cf3j_tabla->decimal('haber', 15, 2)->default(0);
        });
    }

    // Elimina las tablas
    public function down(): void
    {
        Schema::dropIfExists('detalle_comprobantes');
        Schema::dropIfExists('comprobantes');
    }
};
