// Confirmaciones con un modal de daisyUI (ModalConfirmacion.vue) en lugar de window.confirm()
// Uso: if (await confirmar({ titulo, mensaje, textoBoton, tipo: 'error' })) { ... }
// Con varias respuestas: confirmar({ ..., botones: [{ texto, valor, tipo }] }) devuelve el valor elegido o false al cancelar
import { reactive } from 'vue';

const cf3j_estado = reactive({
    abierto: false,
    titulo: '',
    mensaje: '',
    textoBoton: 'Aceptar',
    tipo: 'primary', // primary | error | warning | success
    botones: [], // vacío: un solo botón con textoBoton que responde true
    resolver: null,
});

export function useConfirmacion() {
    const confirmar = ({ titulo = 'Confirmar', mensaje = '', textoBoton = 'Aceptar', tipo = 'primary', botones = [] } = {}) =>
        new Promise((cf3j_resolver) => {
            cf3j_estado.resolver?.(false); // si había otra confirmación pendiente, se cancela
            Object.assign(cf3j_estado, { abierto: true, titulo, mensaje, textoBoton, tipo, botones, resolver: cf3j_resolver });
        });

    const responder = (cf3j_respuesta) => {
        cf3j_estado.resolver?.(cf3j_respuesta);
        Object.assign(cf3j_estado, { abierto: false, resolver: null });
    };

    return { estado: cf3j_estado, confirmar, responder };
}
