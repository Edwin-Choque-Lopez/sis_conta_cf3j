<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Un solo tipo de entidad (PERSONA, EMPRESA u OTRO) y el tipo de documento (CI o NIT); convierte los datos existentes
return new class extends Migration
{
    // Agrega tipo_documento, convierte NATURAL/JURIDICA y quita tipo_persona
    public function up(): void
    {
        Schema::table('entidades', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->string('tipo_documento', 3)->nullable()->after('tipo_entidad')->comment('CI o NIT');
        });

        DB::table('entidades')->update([
            'tipo_entidad' => DB::raw("CASE WHEN tipo_persona = 'NATURAL' THEN 'PERSONA' ELSE 'EMPRESA' END"),
            'tipo_documento' => DB::raw("CASE WHEN tipo_persona = 'NATURAL' THEN 'CI' ELSE 'NIT' END"),
        ]);

        Schema::table('entidades', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->dropColumn('tipo_persona');
        });

        Schema::table('entidades', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->string('tipo_entidad', 30)->comment('PERSONA, EMPRESA, OTRO')->change();
            $cf3j_tabla->string('tipo_documento', 3)->nullable(false)->comment('CI o NIT')->change();
        });
    }

    // Vuelve a tipo_persona; la clasificación anterior (cliente, proveedor...) no se recupera y queda como OTRO
    public function down(): void
    {
        Schema::table('entidades', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->string('tipo_persona', 20)->nullable()->after('id')->comment('NATURAL o JURIDICA (empresa)');
        });

        DB::table('entidades')->update([
            'tipo_persona' => DB::raw("CASE WHEN tipo_entidad = 'PERSONA' THEN 'NATURAL' ELSE 'JURIDICA' END"),
            'tipo_entidad' => 'OTRO',
        ]);

        Schema::table('entidades', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->dropColumn('tipo_documento');
        });

        Schema::table('entidades', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->string('tipo_persona', 20)->nullable(false)->comment('NATURAL o JURIDICA (empresa)')->change();
            $cf3j_tabla->string('tipo_entidad', 30)->comment('CLIENTE, PROVEEDOR, PERSONAL, INSTITUCION, OTRO')->change();
        });
    }
};
