// Color, ícono y descripción de cada tipo de comprobante (clases completas para que Tailwind las detecte)
import { ArrowDownToLine, ArrowLeftRight, ArrowUpFromLine } from 'lucide-vue-next';

export const ESTILOS_TIPO = {
    INGRESO: {
        icono: ArrowDownToLine,
        descripcion: 'Entradas de dinero: cobros, ventas, alquileres.',
        badge: 'badge-success',
        texto: 'text-success',
        franja: 'border-success bg-success/10',
        tarjeta: 'border-success/40 hover:border-success hover:bg-success/10 focus-visible:border-success',
    },
    EGRESO: {
        icono: ArrowUpFromLine,
        descripcion: 'Salidas de dinero: pagos, compras, sueldos.',
        badge: 'badge-error',
        texto: 'text-error',
        franja: 'border-error bg-error/10',
        tarjeta: 'border-error/40 hover:border-error hover:bg-error/10 focus-visible:border-error',
    },
    TRASPASO: {
        icono: ArrowLeftRight,
        descripcion: 'Movimientos entre cuentas, sin entrada ni salida de dinero.',
        badge: 'badge-info',
        texto: 'text-info',
        franja: 'border-info bg-info/10',
        tarjeta: 'border-info/40 hover:border-info hover:bg-info/10 focus-visible:border-info',
    },
};
