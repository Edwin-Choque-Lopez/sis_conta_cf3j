// Confirmaciones con un modal de daisyUI (ModalConfirmacion.vue) en lugar de window.confirm()
// Uso: if (await confirmar({ titulo, mensaje, textoBoton, tipo: 'error' })) { ... }
import { reactive } from 'vue';

const estado = reactive({
    abierto: false,
    titulo: '',
    mensaje: '',
    textoBoton: 'Aceptar',
    tipo: 'primary', // primary | error | warning | success
    resolver: null,
});

export function useConfirmacion() {
    const confirmar = ({ titulo = 'Confirmar', mensaje = '', textoBoton = 'Aceptar', tipo = 'primary' } = {}) =>
        new Promise((resolve) => {
            estado.resolver?.(false); // si había otra confirmación pendiente, se cancela
            Object.assign(estado, { abierto: true, titulo, mensaje, textoBoton, tipo, resolver: resolve });
        });

    const responder = (respuesta) => {
        estado.resolver?.(respuesta);
        Object.assign(estado, { abierto: false, resolver: null });
    };

    return { estado, confirmar, responder };
}
