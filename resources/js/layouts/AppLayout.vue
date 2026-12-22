<script setup>
// Layout principal: menú lateral colapsable (drawer de daisyUI) + cabecera + contenido + mensajes
import { ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import BarraSuperior from '@/components/layout/BarraSuperior.vue';
import MenuLateral from '@/components/layout/MenuLateral.vue';
import EncabezadoPagina from '@/components/ui/EncabezadoPagina.vue';
import MensajesFlash from '@/components/ui/MensajesFlash.vue';
import ModalConfirmacion from '@/components/ui/ModalConfirmacion.vue';

defineProps({
    titulo: { type: String, default: '' },
    subtitulo: { type: String, default: '' },
});

// Escritorio: el checkbox alterna menú completo / solo íconos (se recuerda)
// Móvil: el checkbox muestra el menú encima del contenido (empieza cerrado)
const ID_MENU = 'menu-lateral';
const esEscritorio = () => window.matchMedia('(min-width: 1024px)').matches;
const leerPreferencia = () => {
    try {
        return localStorage.getItem('menuAbierto') !== 'false';
    } catch {
        return true;
    }
};

const cf3j_menuAbierto = ref(esEscritorio() ? leerPreferencia() : false);

watch(cf3j_menuAbierto, (cf3j_abierto) => {
    if (!esEscritorio()) return;
    try {
        localStorage.setItem('menuAbierto', String(cf3j_abierto));
    } catch {
        // sin almacenamiento disponible: no se recuerda
    }
});

const alNavegar = () => {
    if (!esEscritorio()) cf3j_menuAbierto.value = false;
};
</script>

<template>
    <Head :title="titulo" />

    <div class="drawer lg:drawer-open">
        <input :id="ID_MENU" v-model="cf3j_menuAbierto" type="checkbox" class="drawer-toggle" />

        <div class="drawer-content flex min-h-screen min-w-0 flex-col bg-base-200">
            <BarraSuperior :menu-abierto="cf3j_menuAbierto" :id-menu="ID_MENU" />

            <main class="flex-1 p-4 lg:p-6">
                <EncabezadoPagina v-if="titulo" :titulo="titulo" :subtitulo="subtitulo">
                    <template v-if="$slots.acciones" #acciones>
                        <slot name="acciones" />
                    </template>
                </EncabezadoPagina>
                <slot />
            </main>
        </div>

        <div class="drawer-side z-40 is-drawer-close:overflow-visible">
            <label :for="ID_MENU" aria-label="Cerrar menú" class="drawer-overlay"></label>
            <MenuLateral :plegado="!cf3j_menuAbierto" @navegar="alNavegar" @expandir="cf3j_menuAbierto = true" />
        </div>
    </div>

    <MensajesFlash />
    <ModalConfirmacion />
</template>
