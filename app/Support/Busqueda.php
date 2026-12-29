<?php

namespace App\Support;

// Búsqueda «contiene» en los listados: % y _ se buscan como texto, no como comodines
class Busqueda
{
    // Condición de una columna; "!" sirve de escape en MariaDB y en SQLite
    public static function condicion(string $cf3j_columna): string
    {
        return "{$cf3j_columna} like ? escape '!'";
    }

    // Texto rodeado de % con sus comodines escapados
    public static function patron(string $cf3j_texto): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $cf3j_texto).'%';
    }

    // Filas en las que alguna de las columnas contiene el texto (los nombres de columna van en el código, nunca de la petición)
    public static function enColumnas(mixed $cf3j_consulta, array $cf3j_columnas, string $cf3j_texto): mixed
    {
        return $cf3j_consulta->where(function ($cf3j_grupo) use ($cf3j_columnas, $cf3j_texto) {
            foreach ($cf3j_columnas as $cf3j_columna) {
                $cf3j_grupo->orWhereRaw(self::condicion($cf3j_columna), [self::patron($cf3j_texto)]);
            }
        });
    }
}
