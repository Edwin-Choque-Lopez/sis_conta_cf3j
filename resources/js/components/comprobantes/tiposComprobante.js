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

// Para qué sirve cada clase de asiento (Comprobante::CLASES_ASIENTO)
export const AYUDAS_CLASE = {
    NORMAL: 'Operaciones de todos los días',
    APERTURA: 'Saldos con los que empieza la gestión',
    AJUSTE: 'Correcciones antes de cerrar; cuentan en los reportes',
    CIERRE: 'Deja las cuentas en cero al terminar el año; los reportes de resultados y saldos no lo suman',
};

// Dígitos del correlativo dentro del Nro. Doc. (Comprobante::DIGITOS_NUMERO)
export const DIGITOS_NUMERO = 4;

// Nro. Doc. [código del tipo]-[mes][correlativo]: 1-070001 (igual que Comprobante::formatearNumero)
export const formatearNumero = (codigo, mes, correlativo) =>
    codigo && mes && correlativo ? `${codigo}-${String(mes).padStart(2, '0')}${String(correlativo).padStart(DIGITOS_NUMERO, '0')}` : '—';

// Mes (1-12) de una fecha "AAAA-MM-DD"; null si está vacía
export const mesDeFecha = (fecha) => (/^\d{4}-\d{2}-\d{2}$/.test(fecha ?? '') ? Number(fecha.slice(5, 7)) : null);

// Año y mes "AAAA-MM" de una fecha "AAAA-MM-DD" (clave de los siguientes correlativos); null si está vacía
export const periodoDeFecha = (fecha) => (/^\d{4}-\d{2}-\d{2}$/.test(fecha ?? '') ? fecha.slice(0, 7) : null);

// Fecha "AAAA-MM-DD" como "DD/MM/AAAA"
export const mostrarFecha = (fecha) => fecha.split('-').reverse().join('/');

// Nombre del número de respaldo según su tipo (igual que Comprobante::etiquetaDocumento)
export const etiquetaDocumento = (tiposDocumento, tipoDocumento) => `N° de ${(tiposDocumento[tipoDocumento] ?? 'documento').toLowerCase()}`;

// C.I. o NIT delante del número de una entidad
export const documentoEntidad = (entidad) => `${entidad.tipo_documento === 'NIT' ? 'NIT' : 'C.I.'} ${entidad.nit_ci}`;
