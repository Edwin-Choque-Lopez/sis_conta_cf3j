<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Numeración por tipo, gestión y mes (Nro. Doc. [tipo]-[mes][correlativo]) y medio de pago de los egresos
return new class extends Migration
{
    // Índice único de la numeración mensual
    private const INDICE_MENSUAL = 'comprobantes_numero_mensual_unique';

    // Agrega el mes y el medio de pago, y cambia el índice único de la numeración
    public function up(): void
    {
        Schema::table('comprobantes', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->unsignedTinyInteger('mes')->default(1)->after('gestion')->comment('Mes de la fecha; la numeración se reinicia cada mes');
            $cf3j_tabla->string('medio_pago', 15)->nullable()->after('numero_cheque')->comment('Solo egresos: CHEQUE o TRANSFERENCIA');
        });

        // Los comprobantes ya registrados toman el mes de su fecha (sus correlativos no chocan: eran únicos en el año)
        DB::table('comprobantes')->orderBy('id')->select(['id', 'fecha'])->each(function ($cf3j_fila) {
            DB::table('comprobantes')->where('id', $cf3j_fila->id)->update(['mes' => Carbon::parse($cf3j_fila->fecha)->month]);
        });

        // Los egresos con número de cheque quedan como pagados con cheque
        DB::table('comprobantes')->where('tipo_comprobante', 'EGRESO')->whereNotNull('numero_cheque')->update(['medio_pago' => 'CHEQUE']);

        // Nombre corto: el automático pasa los 64 caracteres que admite MariaDB
        Schema::table('comprobantes', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->unique(['tipo_comprobante', 'gestion', 'mes', 'numero_correlativo'], self::INDICE_MENSUAL);
            $cf3j_tabla->dropUnique(['tipo_comprobante', 'gestion', 'numero_correlativo']);
        });
    }

    // Vuelve a la numeración por gestión (falla si dos comprobantes del mismo tipo y año comparten correlativo)
    public function down(): void
    {
        Schema::table('comprobantes', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->unique(['tipo_comprobante', 'gestion', 'numero_correlativo']);
            $cf3j_tabla->dropUnique(self::INDICE_MENSUAL);
        });

        Schema::table('comprobantes', function (Blueprint $cf3j_tabla) {
            $cf3j_tabla->dropColumn(['mes', 'medio_pago']);
        });
    }
};
