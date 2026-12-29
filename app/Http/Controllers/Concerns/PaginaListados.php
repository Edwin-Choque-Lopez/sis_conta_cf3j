<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;

// Lectura de los filtros de los listados y cantidad de registros por página: solo 20, 30 o 50 (?por_pagina=); cualquier otro valor usa 20
trait PaginaListados
{
    // Opciones que el usuario puede elegir (las mismas que muestra Paginacion.vue)
    public const OPCIONES_POR_PAGINA = [20, 30, 50];

    public const POR_PAGINA_DEFECTO = 20;

    // Filtro de texto de la dirección, sin espacios sobrantes; si llega como arreglo (?buscar[]=x) se ignora
    protected function textoFiltro(Request $cf3j_peticion, string $cf3j_clave): string
    {
        $cf3j_valor = $cf3j_peticion->query($cf3j_clave);

        return is_string($cf3j_valor) ? trim($cf3j_valor) : '';
    }

    // Fecha AAAA-MM-DD de la dirección; vacía si no es válida
    protected function fechaFiltro(Request $cf3j_peticion, string $cf3j_clave): string
    {
        $cf3j_texto = $this->textoFiltro($cf3j_peticion, $cf3j_clave);

        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $cf3j_texto, $cf3j_partes) && checkdate((int) $cf3j_partes[2], (int) $cf3j_partes[3], (int) $cf3j_partes[1])
            ? $cf3j_texto
            : '';
    }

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
