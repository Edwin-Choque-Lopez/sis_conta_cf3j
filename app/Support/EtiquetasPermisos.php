<?php

namespace App\Support;

// Títulos y descripciones legibles de los permisos ("modulo.accion") para las pantallas de roles y usuarios
class EtiquetasPermisos
{
    // Título y descripción de cada módulo
    public const MODULOS = [
        'activos_fijos' => ['Activos fijos', 'Bienes de la empresa'],
        'auditoria' => ['Auditoría', 'Cambios en comprobantes y gestiones'],
        'comprobantes' => ['Comprobantes', 'Ingresos, egresos y traspasos'],
        'comprobantes_escaneados' => ['Comprobantes escaneados', 'PDF firmado de cada comprobante'],
        'cotizaciones' => ['Cotizaciones', 'Dólar y UFV de cada día'],
        'depreciacion_activos' => ['Depreciación de activos', 'Cálculo y comprobante de depreciación'],
        'documentos_generales' => ['Documentos generales', 'Contratos, órdenes de servicio y solicitudes'],
        'documentos_identidad' => ['Documentos de identidad de entidades', 'CI o NIT escaneado de cada entidad'],
        'entidades' => ['Entidades', 'Personas y empresas con las que se trabaja'],
        'gestiones' => ['Gestiones', 'Cierre y reapertura del año contable'],
        'personal' => ['Personal', 'Personas que trabajan en la empresa'],
        'plan_cuentas' => ['Plan de cuentas', 'Cuentas contables'],
        'reportes' => ['Reportes', 'Libros y estados financieros'],
        'usuarios' => ['Usuarios', 'Cuentas de acceso al sistema'],
    ];

    // Descripción de acciones que necesitan más contexto que su nombre
    public const ACCIONES = [
        'auditoria.ver' => 'Ver quién cambió comprobantes y gestiones',
        'auditoria.exportar' => 'Exportar (también necesita Ver)',
        'comprobantes.copiar' => 'Copiar (también necesita Ver y Crear)',
        'comprobantes_escaneados.ver' => 'Ver el PDF escaneado',
        'comprobantes_escaneados.subir' => 'Subir el PDF escaneado',
        'comprobantes_escaneados.reemplazar' => 'Reemplazar el PDF escaneado',
        'comprobantes_escaneados.ver_historial' => 'Ver el historial de escaneados anteriores',
        'cotizaciones.crear' => 'Registrar a mano u obtener del BCB',
        'documentos_generales.ver' => 'Ver solo los documentos que subió',
        'documentos_generales.ver_todos' => 'Ver los documentos de todos (también necesita Ver)',
        'documentos_generales.subir' => 'Subir documentos (también necesita Ver)',
        'documentos_generales.editar' => 'Editar solo los que subió (también necesita Ver)',
        'documentos_generales.eliminar' => 'Eliminar solo los que subió (también necesita Ver)',
        'documentos_generales.descargar' => 'Descargar los que puede ver (también necesita Ver)',
        'documentos_identidad.ver' => 'Ver el CI o NIT escaneado',
        'documentos_identidad.subir' => 'Subir un CI o NIT escaneado',
        'documentos_identidad.reemplazar' => 'Reemplazar un CI o NIT escaneado',
        'documentos_identidad.descargar' => 'Descargar un CI o NIT escaneado',
        'gestiones.cerrar' => 'Cerrar la gestión anterior',
        'gestiones.reabrir' => 'Reabrir la gestión anterior',
        'reportes.balance_comprobacion' => 'Balance de comprobación de sumas y saldos',
        'reportes.balance_general' => 'Balance general',
        'reportes.estado_resultados' => 'Estado de resultados',
        'reportes.evolucion_patrimonio' => 'Evolución del patrimonio',
        'reportes.flujo_efectivo' => 'Flujo de efectivo',
        'reportes.archivo_siat' => 'Archivo de los estados financieros para el SIAT',
        'usuarios.asignar_roles' => 'Asignar roles',
        'usuarios.restablecer_password' => 'Restablecer contraseña',
    ];

    // Título del módulo ("plan_cuentas" → "Plan de cuentas")
    public static function titulo(string $cf3j_modulo): string
    {
        return self::MODULOS[$cf3j_modulo][0] ?? str($cf3j_modulo)->replace('_', ' ')->ucfirst()->value();
    }

    // Descripción breve del módulo
    public static function descripcion(string $cf3j_modulo): string
    {
        return self::MODULOS[$cf3j_modulo][1] ?? '';
    }

    // Texto de la acción ("comprobantes_escaneados.subir" → "Subir el PDF escaneado")
    public static function accion(string $cf3j_permiso): string
    {
        return self::ACCIONES[$cf3j_permiso] ?? str($cf3j_permiso)->after('.')->replace('_', ' ')->ucfirst()->value();
    }

    // Permisos agrupados por módulo: [{ modulo, titulo, descripcion, permisos: [{ nombre, accion }] }]
    public static function agrupar(iterable $cf3j_permisos): array
    {
        return collect($cf3j_permisos)
            ->sort()
            ->groupBy(fn (string $cf3j_permiso) => str($cf3j_permiso)->before('.')->value())
            ->map(fn ($cf3j_lista, string $cf3j_modulo) => [
                'modulo' => $cf3j_modulo,
                'titulo' => self::titulo($cf3j_modulo),
                'descripcion' => self::descripcion($cf3j_modulo),
                'permisos' => $cf3j_lista->map(fn (string $cf3j_permiso) => [
                    'nombre' => $cf3j_permiso,
                    'accion' => self::accion($cf3j_permiso),
                ])->values()->all(),
            ])
            ->sortBy('titulo')
            ->values()
            ->all();
    }
}
