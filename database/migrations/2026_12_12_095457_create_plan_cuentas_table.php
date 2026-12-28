<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Plan de cuentas (tabla plan_cuentas del esquema aprobado): jerarquía de hasta 6 niveles
return new class extends Migration
{
    // Crea las tablas
    public function up(): void
    {
        Schema::create('plan_cuentas', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->id();
            $cf3j_tabla->string('codigo_cuenta', 50)->unique();
            $cf3j_tabla->string('nombre_cuenta', 150);
            $cf3j_tabla->text('descripcion_uso')->nullable()
                ->comment('Describe qué operaciones se registran en esta cuenta. Recomendado en cuentas de movimiento.');
            $cf3j_tabla->unsignedTinyInteger('nivel')->comment('1: Clase ... 6: subcuenta en bloque del nivel 5');
            $cf3j_tabla->foreignId('cuenta_padre_id')->nullable()->constrained('plan_cuentas')->restrictOnDelete();
            $cf3j_tabla->boolean('acepta_movimiento')->default(false); // solo las hojas reciben movimientos
            $cf3j_tabla->string('flujo_efectivo', 15)->nullable()
                ->comment('EFECTIVO, OPERACION, INVERSION o FINANCIACION; nulo en el nivel 1 y en ingresos y egresos');
            $cf3j_tabla->boolean('estado')->default(true);
        });
    }

    // Elimina las tablas
    public function down(): void
    {
        Schema::dropIfExists('plan_cuentas');
    }
};
