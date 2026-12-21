<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;

// Cantidad de registros por página de los listados: solo 20, 30 o 50 (?por_pagina=); cualquier otro valor usa 20
trait PaginaListados
{
    // Opciones que el usuario puede elegir (las mismas que muestra Paginacion.vue)
    public const OPCIONES_POR_PAGINA = [20, 30, 50];

    public const POR_PAGINA_DEFECTO = 20;

    // Registros por página pedidos, limitados a las opciones permitidas
    protected function porPagina(Request $cf3j_peticion): int
    {
        $cf3j_pedido = $cf3j_peticion->integer('por_pagina', self::POR_PAGINA_DEFECTO);

        return in_array($cf3j_pedido, self::OPCIONES_POR_PAGINA, true) ? $cf3j_pedido : self::POR_PAGINA_DEFECTO;
    }

    // Valor de ?por_pagina= para devolverlo en los filtros (null si no se pidió o no es válido)
    protected function porPaginaElegido(Request $cf3j_peticion): ?int
    {
        return $cf3j_peticion->filled('por_pagina') && $this->porPagina($cf3j_peticion) === $cf3j_peticion->integer('por_pagina')
            ? $cf3j_peticion->integer('por_pagina')
            : null;
    }
}
