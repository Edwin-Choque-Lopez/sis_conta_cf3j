// Pide confirmación para eliminar una deuda o quitar un cobro (listado, ficha y enlace de comprobantes)
import { router } from '@inertiajs/vue3';
import { useConfirmacion } from '@/composables/useConfirmacion';

export function usePartidas() {
    const { confirmar } = useConfirmacion();

    const eliminarPartida = async (cf3j_partida) => {
        const cf3j_acepta = await confirmar({
            titulo: 'Eliminar deuda',
            mensaje: `Se eliminará la deuda de ${cf3j_partida.nombre_deudor} por ${cf3j_partida.monto_texto} Bs. El comprobante no cambia.`,
            textoBoton: 'Eliminar',
            tipo: 'error',
        });
        if (cf3j_acepta) router.delete(route('partidas.destroy', cf3j_partida.id));
    };

    const quitarCobro = async (cf3j_cobro) => {
        const cf3j_acepta = await confirmar({
            titulo: 'Quitar cobro',
            mensaje: `La deuda volverá a deber ${cf3j_cobro.monto} Bs. El comprobante no cambia: solo deja de estar relacionado con ella.`,
            textoBoton: 'Quitar',
            tipo: 'error',
        });
        if (cf3j_acepta) router.delete(route('partidas.cobros.destroy', cf3j_cobro.id), { preserveScroll: true });
    };

    return { eliminarPartida, quitarCobro };
}
