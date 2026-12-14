<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Terceros de la empresa: clientes, proveedores, personal, instituciones (personas o empresas)
return new class extends Migration
{
    // Crea la tabla
    public function up(): void
    {
        Schema::create('entidades', function (Blueprint $table) {
            $table->id();
            $table->string('tipo_persona', 20)->comment('NATURAL o JURIDICA (empresa)');
            $table->string('tipo_entidad', 30)->comment('CLIENTE, PROVEEDOR, PERSONAL, INSTITUCION, OTRO');
            $table->string('nit_ci', 30)->unique()->comment('NIT o CI, obligatorio y único');
            $table->string('razon_social', 150)->index()->comment('Razón social o nombre completo');
            $table->boolean('estado')->default(true)->comment('false: inactiva (no se borra, sigue en la lista)');
        });
    }

    // Elimina la tabla
    public function down(): void
    {
        Schema::dropIfExists('entidades');
    }
};
