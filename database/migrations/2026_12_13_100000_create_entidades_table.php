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
        Schema::create('entidades', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->id();
            $cf3j_tabla->string('tipo_persona', 20)->comment('NATURAL o JURIDICA (empresa)');
            $cf3j_tabla->string('tipo_entidad', 30)->comment('CLIENTE, PROVEEDOR, PERSONAL, INSTITUCION, OTRO');
            $cf3j_tabla->string('nit_ci', 30)->unique()->comment('NIT o CI, obligatorio y único');
            $cf3j_tabla->string('razon_social', 150)->index()->comment('Razón social o nombre completo');
            $cf3j_tabla->boolean('estado')->default(true)->comment('false: inactiva (no se borra, sigue en la lista)');
        });
    }

    // Elimina la tabla
    public function down(): void
    {
        Schema::dropIfExists('entidades');
    }
};
