// Menú lateral del sistema. Para agregar un módulo, agrega un ítem a su grupo:
//   { label: 'Texto', ruta: 'nombre.index', icono: IconoLucide, permiso: 'modulo.ver' }
// Un ítem solo se muestra si su ruta existe (Ziggy), el usuario tiene el permiso (Spatie; con una lista, alguno de ellos) y, si lo indica, el rol (`rol`);
// un grupo sin ítems visibles no se muestra. El backend valida siempre el permiso de cada ruta.
import {
    BookOpen, Building2, CalendarCheck, Coins, FileSpreadsheet, FileText, IdCard, LayoutDashboard, ShieldCheck, Users,
} from 'lucide-vue-next';
import { ROL_SUPER_ADMINISTRADOR } from '@/composables/usePermission';

export const menu = [
    {
        grupo: 'General',
        items: [
            { label: 'Dashboard', ruta: 'dashboard', icono: LayoutDashboard, permiso: null },
        ],
    },
    {
        grupo: 'Contabilidad',
        items: [
            { label: 'Plan de cuentas', ruta: 'plan_cuentas.index', icono: BookOpen, permiso: 'plan_cuentas.ver' },
            { label: 'Comprobantes', ruta: 'comprobantes.index', icono: FileText, permiso: 'comprobantes.ver' },
            { label: 'Entidades', ruta: 'entidades.index', icono: Building2, permiso: 'entidades.ver' },
            { label: 'Cotizaciones', ruta: 'cotizaciones.index', icono: Coins, permiso: 'cotizaciones.ver' },
            { label: 'Gestiones', ruta: 'gestiones.index', icono: CalendarCheck, permiso: 'gestiones.ver' },
            { label: 'Reportes', ruta: 'reportes.index', icono: FileSpreadsheet, permiso: ['reportes.libro_diario', 'reportes.libro_mayor'] },
        ],
    },
    {
        grupo: 'Administración',
        items: [
            { label: 'Personal', ruta: 'personal.index', icono: IdCard, permiso: 'personal.ver' },
            { label: 'Usuarios', ruta: 'usuarios.index', icono: Users, permiso: 'usuarios.ver' },
            { label: 'Roles', ruta: 'roles.index', icono: ShieldCheck, permiso: null, rol: ROL_SUPER_ADMINISTRADOR },
        ],
    },
];
