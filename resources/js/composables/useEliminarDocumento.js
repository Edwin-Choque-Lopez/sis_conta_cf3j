// Pide confirmación y elimina un documento general con su PDF (listado y ficha)
import { router } from '@inertiajs/vue3';
import { useConfirmacion } from '@/composables/useConfirmacion';

export function useEliminarDocumento() {
    const { confirmar } = useConfirmacion();

    const eliminar = async (cf3j_documento) => {
        const cf3j_confirmado = await confirmar({
            titulo: 'Eliminar documento',
            mensaje: `«${cf3j_documento.titulo}» y su PDF se borrarán y no se podrán recuperar.`,
            textoBoton: 'Eliminar',
            tipo: 'error',
        });

        if (cf3j_confirmado) router.delete(route('documentos_generales.destroy', cf3j_documento.id));
    };

    return { eliminar };
}
