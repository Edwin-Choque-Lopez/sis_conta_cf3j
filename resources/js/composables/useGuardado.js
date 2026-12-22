// Guarda un formulario de Inertia; si el servidor responde con un aviso (error «confirmacion»), lo muestra y reenvía si se acepta
// Uso: guardar(cf3j_form, 'put', route('entidades.update', id)); el último parámetro cambia los datos antes de enviarlos
import { useConfirmacion } from '@/composables/useConfirmacion';

export function useGuardado() {
    const { confirmar } = useConfirmacion();

    const guardar = (cf3j_form, cf3j_metodo, cf3j_url, cf3j_transformar = (cf3j_datos) => cf3j_datos) => {
        // Muestra el aviso del servidor y, si el usuario continúa, guarda con confirmado = true
        const preguntar = async (cf3j_mensaje) => {
            const cf3j_acepta = await confirmar({ titulo: 'Revise antes de guardar', mensaje: cf3j_mensaje, textoBoton: 'Continuar', tipo: 'warning' });
            if (cf3j_acepta) enviar(true);
        };

        const enviar = (cf3j_confirmado) =>
            cf3j_form
                .transform((cf3j_datos) => ({ ...cf3j_transformar(cf3j_datos), confirmado: cf3j_confirmado }))
                .submit(cf3j_metodo, cf3j_url, {
                    onError: (cf3j_errores) => {
                        // Sin devolver la promesa: Inertia la esperaría y el botón Guardar seguiría «enviando»
                        if (cf3j_errores.confirmacion) preguntar(cf3j_errores.confirmacion);
                    },
                });

        enviar(false);
    };

    return { guardar };
}
