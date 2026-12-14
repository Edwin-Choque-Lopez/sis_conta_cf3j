<script setup>
// Menú lateral: grupos de resources/js/menu.js filtrados por ruta existente y permiso de Spatie.
// Colapsado (is-drawer-close) muestra solo los íconos con un tooltip.
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import Logo from '@/components/ui/Logo.vue';
import { menu } from '@/menu';
import { usePermission } from '@/composables/usePermission';

const emit = defineEmits(['navegar']);
const { can } = usePermission();

const gruposVisibles = computed(() =>
    menu
        .map((grupo) => ({
            ...grupo,
            items: grupo.items.filter((item) => route().has(item.ruta) && (!item.permiso || can(item.permiso))),
        }))
        .filter((grupo) => grupo.items.length > 0),
);

// "plan_cuentas.index" también queda activo en plan_cuentas.create, plan_cuentas.edit...
const esActivo = (ruta) => route().current(ruta.replace(/\.index$/, '.*')) || route().current(ruta);
</script>

<template>
    <aside
        class="flex min-h-full flex-col bg-base-100 border-r border-base-300 transition-[width] duration-200 is-drawer-open:w-64 is-drawer-close:w-16"
    >
        <div class="flex h-16 items-center border-b border-base-300 px-3">
            <Logo titulo="Sistema Contable" subtitulo="Campo Ferial 3 de Julio" class="is-drawer-close:hidden" />
            <Logo compacto class="is-drawer-open:hidden mx-auto" />
        </div>

        <ul class="menu w-full grow gap-0.5 px-2 py-3">
            <template v-for="grupo in gruposVisibles" :key="grupo.grupo">
                <li class="menu-title is-drawer-close:hidden">{{ grupo.grupo }}</li>
                <li class="menu-title is-drawer-open:hidden px-1 py-2"><hr class="border-base-300" /></li>
                <li v-for="item in grupo.items" :key="item.ruta">
                    <Link
                        :href="route(item.ruta)"
                        class="is-drawer-close:tooltip is-drawer-close:tooltip-right is-drawer-close:justify-center"
                        :class="{ 'menu-active': esActivo(item.ruta) }"
                        :data-tip="item.label"
                        @click="emit('navegar')"
                    >
                        <component :is="item.icono" class="size-5 shrink-0" />
                        <span class="is-drawer-close:hidden">{{ item.label }}</span>
                    </Link>
                </li>
            </template>
        </ul>
    </aside>
</template>
