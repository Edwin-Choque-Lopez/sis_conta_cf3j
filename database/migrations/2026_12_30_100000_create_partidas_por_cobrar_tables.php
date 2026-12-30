<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Estado de Cuenta: las deudas por cobrar (partidas), los comprobantes que las cobran y las cuentas elegidas para el reporte
return new class extends Migration
{
    // Crea las tablas
    public function up(): void
    {
        Schema::create('partidas_por_cobrar', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->id();
            $cf3j_tabla->foreignId('cuenta_id')->constrained('plan_cuentas')->restrictOnDelete()->comment('Cuenta por cobrar (al debe en el comprobante)');
            $cf3j_tabla->foreignId('comprobante_id')->constrained('comprobantes')->restrictOnDelete()->comment('Comprobante donde nació; de él salen la fecha, quien debe y la glosa');
            $cf3j_tabla->decimal('monto', 15, 2)->comment('Deuda original; el saldo se calcula, no se guarda');
            $cf3j_tabla->string('observaciones', 250)->nullable();
            $cf3j_tabla->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete()->comment('Usuario que la registró');
            $cf3j_tabla->timestamp('registrada_en')->useCurrent();
        });

        Schema::create('cobros_partida', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->id();
            $cf3j_tabla->foreignId('partida_id')->constrained('partidas_por_cobrar')->restrictOnDelete();
            $cf3j_tabla->foreignId('comprobante_id')->constrained('comprobantes')->restrictOnDelete()->comment('Comprobante del cobro (cuenta al haber); su fecha es la del cobro');
            $cf3j_tabla->decimal('monto', 15, 2)->comment('Parte del comprobante que paga esta partida');
            $cf3j_tabla->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete()->comment('Usuario que lo relacionó');
            $cf3j_tabla->timestamp('registrado_en')->useCurrent();

            $cf3j_tabla->unique(['partida_id', 'comprobante_id']);
        });

        Schema::create('cuentas_estado_cuenta', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->id();
            $cf3j_tabla->foreignId('cuenta_id')->unique()->constrained('plan_cuentas')->restrictOnDelete()->comment('Cuenta que sale en el reporte');
        });
    }

    // Elimina las tablas
    public function down(): void
    {
        Schema::dropIfExists('cuentas_estado_cuenta');
        Schema::dropIfExists('cobros_partida');
        Schema::dropIfExists('partidas_por_cobrar');
    }
};
