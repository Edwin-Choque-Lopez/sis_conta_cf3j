<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Cotizaciones: valor del dólar y de la UFV de cada día
return new class extends Migration
{
    // Crea la tabla
    public function up(): void
    {
        Schema::create('cotizaciones', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->id();
            $cf3j_tabla->date('fecha')->unique()->comment('Una cotización por día');
            $cf3j_tabla->decimal('valor_ufv', 10, 5)->comment('Bolivianos por UFV');
            $cf3j_tabla->decimal('valor_usd', 10, 4)->comment('Bolivianos por dólar (tipo de cambio oficial)');
            $cf3j_tabla->string('origen', 10)->comment('API o MANUAL');
        });
    }

    // Elimina la tabla
    public function down(): void
    {
        Schema::dropIfExists('cotizaciones');
    }
};
