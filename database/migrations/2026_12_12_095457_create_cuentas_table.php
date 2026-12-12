<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// [EJEMPLO] Plan de cuentas: ajustar los campos al esquema de base de datos definido para el proyecto
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('cuentas', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 20)->unique();
            $table->string('nombre', 150);
            $table->enum('tipo', ['activo', 'pasivo', 'patrimonio', 'ingreso', 'egreso']);
            $table->unsignedTinyInteger('nivel');
            $table->foreignId('cuenta_padre_id')->nullable()->constrained('cuentas')->restrictOnDelete();
            $table->boolean('es_de_movimiento')->default(false); // solo estas reciben asientos
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cuentas');
    }
};
