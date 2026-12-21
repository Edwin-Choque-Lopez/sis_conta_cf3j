<?php

namespace Database\Seeders;

use App\Models\Entidad;
use App\Models\Personal;
use Illuminate\Database\Seeder;

// Datos de ejemplo de personal (sin cuenta de usuario) y entidades; se identifican por su CI o NIT y no se duplican
class PersonalEntidadesSeeder extends Seeder
{
    // CI => [nombres, apellidos, cargo, estado]
    public const PERSONAL = [
        '4521876' => ['Juan Carlos', 'Mamani Quispe', 'Encargado de Mantenimiento', true],
        '5638294' => ['María Elena', 'Choque Flores', 'Auxiliar Contable', true],
        '6012457' => ['Luis Fernando', 'Gutiérrez Vargas', 'Cajero', true],
        '3987152' => ['Rosa Amalia', 'Condori Mendoza', 'Secretaria', true],
        '7245689-1B' => ['Pedro Pablo', 'Huanca Rojas', 'Guardia de Seguridad', true],
        '5874123' => ['Ana Lucía', 'Torrez Villca', 'Encargada de Eventos', true],
        '4789561' => ['Jorge Alberto', 'Copa Mamani', 'Chofer', false],
        '6325874' => ['Carla Patricia', 'Aguilar Ríos', 'Asistente Administrativa', true],
    ];

    // NIT o CI => [tipo de entidad, tipo de documento, razón social o nombre, estado]
    public const ENTIDADES = [
        '1020703023' => ['EMPRESA', 'NIT', 'EMPRESA NACIONAL DE TELECOMUNICACIONES S.A.', true],
        '1023187029' => ['EMPRESA', 'NIT', 'DISTRIBUIDORA DE ELECTRICIDAD ORURO S.A.', true],
        '312548021' => ['EMPRESA', 'NIT', 'SERVICIO LOCAL DE ACUEDUCTOS Y ALCANTARILLADO ORURO', true],
        '298745016' => ['EMPRESA', 'NIT', 'FERRETERÍA EL CONSTRUCTOR SRL', true],
        '345678012' => ['EMPRESA', 'NIT', 'IMPRENTA Y PUBLICIDAD ANDINA', true],
        '187452013' => ['EMPRESA', 'NIT', 'LIMPIEZA INTEGRAL ORURO SRL', false],
        '4875126' => ['PERSONA', 'CI', 'ROBERTO CARLOS FLORES MAMANI', true],
        '5214789' => ['PERSONA', 'CI', 'SILVIA ROCÍO QUISPE CHOQUE', true],
        '6547812-2A' => ['PERSONA', 'CI', 'MARCO ANTONIO VARGAS LÓPEZ', true],
        '3654127' => ['PERSONA', 'CI', 'GLADYS NORMA CONDORI APAZA', true],
        '45781236' => ['OTRO', 'NIT', 'ASOCIACIÓN DE COMERCIANTES FERIALES ORURO', true],
        '7412589' => ['OTRO', 'CI', 'JUNTA VECINAL ZONA NORTE', true],
    ];

    public function run(): void
    {
        foreach (self::PERSONAL as $cf3j_ci => [$cf3j_nombres, $cf3j_apellidos, $cf3j_cargo, $cf3j_estado]) {
            Personal::updateOrCreate(
                ['ci' => (string) $cf3j_ci],
                ['nombres' => $cf3j_nombres, 'apellidos' => $cf3j_apellidos, 'cargo' => $cf3j_cargo, 'estado' => $cf3j_estado],
            );
        }

        foreach (self::ENTIDADES as $cf3j_documento => [$cf3j_tipo, $cf3j_tipoDocumento, $cf3j_nombre, $cf3j_estado]) {
            Entidad::updateOrCreate(
                ['nit_ci' => (string) $cf3j_documento],
                ['tipo_entidad' => $cf3j_tipo, 'tipo_documento' => $cf3j_tipoDocumento, 'razon_social' => $cf3j_nombre, 'estado' => $cf3j_estado],
            );
        }
    }
}
