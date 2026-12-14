<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Plan de cuentas (tabla plan_cuentas del esquema aprobado): jerarquía de hasta 7 niveles
return new class extends Migration
{
    // Crea las tablas
    public function up(): void
    {
        Schema::create('plan_cuentas', function (Blueprint $table) {
            $table->id();
            $table->string('codigo_cuenta', 50)->unique();
            $table->string('nombre_cuenta', 150);
            $table->text('descripcion_uso')->nullable()
                ->comment('Describe qué operaciones se registran en esta cuenta. Recomendado en cuentas de movimiento.');
            $table->unsignedTinyInteger('nivel')->comment('1: Clase ... 7: nivel más detallado');
            $table->foreignId('cuenta_padre_id')->nullable()->constrained('plan_cuentas')->restrictOnDelete();
            $table->boolean('acepta_movimiento')->default(false); // solo las hojas reciben movimientos
            $table->boolean('estado')->default(true);
        });
    }

    // Elimina las tablas
    public function down(): void
    {
        Schema::dropIfExists('plan_cuentas');
    }
};
