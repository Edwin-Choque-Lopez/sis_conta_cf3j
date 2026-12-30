// Menú lateral del sistema. Para agregar un módulo, agrega un ítem a su grupo:
//   { label: 'Texto', ruta: 'nombre.index', icono: IconoLucide, permiso: 'modulo.ver' }
// Un submenú lleva `hijos` en lugar de `ruta`: { label: 'Libros', icono: IconoLucide, hijos: [{ label, ruta, permiso }] }
// Un ítem solo se muestra si su ruta existe (Ziggy), el usuario tiene el permiso (Spatie) y, si lo indica, el rol (`rol`);
// un grupo o un submenú sin ítems visibles no se muestra. El backend valida siempre el permiso de cada ruta.
import {
    BookOpen, Building2, ChartColumn, CalendarCheck, Coins, FileText, FolderOpen, HandCoins, History, IdCard, LayoutDashboard, LibraryBig, Scale, ShieldCheck, Users,
} from 'lucide-vue-next';
import { ROL_SUPER_ADMINISTRADOR } from '@/composables/usePermission';

export const menu = [
    {
        grupo: 'General',
        items: [
            { label: 'Dashboard', ruta: 'dashboard', icono: LayoutDashboard, permiso: null },
            { label: 'Documentos generales', ruta: 'documentos_generales.index', icono: FolderOpen, permiso: 'documentos_generales.ver' },
        ],
    },
    {
        grupo: 'Contabilidad',
        items: [
            { label: 'Plan de cuentas', ruta: 'plan_cuentas.index', icono: BookOpen, permiso: 'plan_cuentas.ver' },
            { label: 'Comprobantes', ruta: 'comprobantes.index', icono: FileText, permiso: 'comprobantes.ver' },
            { label: 'Partidas por cobrar', ruta: 'partidas.index', icono: HandCoins, permiso: 'partidas.ver' },
            { label: 'Entidades', ruta: 'entidades.index', icono: Building2, permiso: 'entidades.ver' },
            { label: 'Cotizaciones', ruta: 'cotizaciones.index', icono: Coins, permiso: 'cotizaciones.ver' },
            { label: 'Gestiones', ruta: 'gestiones.index', icono: CalendarCheck, permiso: 'gestiones.ver' },
        ],
    },
    {
        grupo: 'Reportes',
        items: [
            {
                label: 'Libros',
                icono: LibraryBig,
                hijos: [
                    { label: 'Libro Diario', ruta: 'reportes.libro_diario', permiso: 'reportes.libro_diario' },
                    { label: 'Libro Mayor', ruta: 'reportes.libro_mayor', permiso: 'reportes.libro_mayor' },
                ],
            },
            {
                label: 'Estados financieros',
                icono: Scale,
                hijos: [
                    { label: 'Comprobación de Sumas y Saldos', ruta: 'reportes.sumas_y_saldos', permiso: 'reportes.balance_comprobacion' },
                    { label: 'Balance General', ruta: 'reportes.balance_general', permiso: 'reportes.balance_general' },
                    { label: 'Estado de Resultados', ruta: 'reportes.estado_resultados', permiso: 'reportes.estado_resultados' },
                    { label: 'Evolución del Patrimonio', ruta: 'reportes.evolucion_patrimonio', permiso: 'reportes.evolucion_patrimonio' },
                    { label: 'Flujo de Efectivo', ruta: 'reportes.flujo_efectivo', permiso: 'reportes.flujo_efectivo' },
                    { label: 'Archivo para el SIAT', ruta: 'reportes.archivo_siat', permiso: 'reportes.archivo_siat' },
                ],
            },
            {
                label: 'Análisis',
                icono: ChartColumn,
                hijos: [{ label: 'Estado de Cuenta', ruta: 'reportes.estado_cuenta', permiso: 'reportes.estado_cuenta' }],
            },
        ],
    },
    {
        grupo: 'Administración',
        items: [
            { label: 'Personal', ruta: 'personal.index', icono: IdCard, permiso: 'personal.ver' },
            { label: 'Usuarios', ruta: 'usuarios.index', icono: Users, permiso: 'usuarios.ver' },
            { label: 'Roles', ruta: 'roles.index', icono: ShieldCheck, permiso: null, rol: ROL_SUPER_ADMINISTRADOR },
            { label: 'Seguimiento', ruta: 'seguimiento.index', icono: History, permiso: 'seguimiento.ver' },
        ],
    },
];
