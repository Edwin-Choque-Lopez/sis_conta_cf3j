<script setup>
// Modal de confirmación (daisyUI) controlado por composables/useConfirmacion.js; se monta una vez en AppLayout
import { computed, ref, watch } from 'vue';
import { CircleAlert, CircleCheck, Info, TriangleAlert } from 'lucide-vue-next';
import { useConfirmacion } from '@/composables/useConfirmacion';

const { estado: cf3j_estado, responder } = useConfirmacion();
const cf3j_dialogo = ref(null);

watch(
    () => cf3j_estado.abierto,
    (cf3j_abierto) => {
        if (cf3j_abierto && !cf3j_dialogo.value.open) cf3j_dialogo.value.showModal();
        if (!cf3j_abierto && cf3j_dialogo.value.open) cf3j_dialogo.value.close();
    },
);

// Clases completas (Tailwind no detecta clases armadas con variables)
const cf3j_estilos = {
    primary: { boton: 'btn-primary', icono: 'text-primary', componente: Info },
    error: { boton: 'btn-error', icono: 'text-error', componente: CircleAlert },
    warning: { boton: 'btn-warning', icono: 'text-warning', componente: TriangleAlert },
    success: { boton: 'btn-success', icono: 'text-success', componente: CircleCheck },
};
const cf3j_estilo = computed(() => cf3j_estilos[cf3j_estado.tipo] ?? cf3j_estilos.primary);

// Clase de cada botón opcional: su propio tipo o, si no tiene, un botón con borde del tipo del modal
const claseBoton = (cf3j_boton) => (cf3j_boton.tipo ? (cf3j_estilos[cf3j_boton.tipo] ?? cf3j_estilos.primary).boton : `${cf3j_estilo.value.boton} btn-outline`);
</script>

<template>
    <!-- "close" cubre la tecla Esc y el clic fuera del cuadro -->
    <dialog ref="cf3j_dialogo" class="modal" @close="cf3j_estado.abierto && responder(false)">
        <div class="modal-box max-w-md">
            <div class="flex gap-3">
                <component :is="cf3j_estilo.componente" class="size-6 shrink-0" :class="cf3j_estilo.icono" />
                <div>
                    <h3 class="font-semibold text-base">{{ cf3j_estado.titulo }}</h3>
                    <p class="mt-2 text-base-content/80 whitespace-pre-line">{{ cf3j_estado.mensaje }}</p>
                </div>
            </div>
            <div class="modal-action">
                <button type="button" class="btn btn-ghost" @click="responder(false)">Cancelar</button>
                <template v-if="cf3j_estado.botones.length">
                    <button
                        v-for="cf3j_boton in cf3j_estado.botones"
                        :key="cf3j_boton.texto"
                        type="button"
                        class="btn"
                        :class="claseBoton(cf3j_boton)"
                        @click="responder(cf3j_boton.valor)"
                    >
                        {{ cf3j_boton.texto }}
                    </button>
                </template>
                <button v-else type="button" class="btn" :class="cf3j_estilo.boton" @click="responder(true)">{{ cf3j_estado.textoBoton }}</button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop">
            <button>Cerrar</button>
        </form>
    </dialog>
</template>
