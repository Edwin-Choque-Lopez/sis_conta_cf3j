<script setup>
// Menú lateral: grupos de resources/js/menu.js filtrados por ruta existente, permiso de Spatie y rol requerido.
// Colapsado (is-drawer-close) muestra solo los íconos con un tooltip.
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import Logo from '@/components/ui/Logo.vue';
import { menu } from '@/menu';
import { usePermission } from '@/composables/usePermission';

const cf3j_emitir = defineEmits(['navegar']);
const { can, hasRole } = usePermission();

const cf3j_gruposVisibles = computed(() =>
    menu
        .map((cf3j_grupo) => ({
            ...cf3j_grupo,
            items: cf3j_grupo.items.filter((cf3j_itemMenu) => route().has(cf3j_itemMenu.ruta) && (!cf3j_itemMenu.permiso || [cf3j_itemMenu.permiso].flat().some(can)) && (!cf3j_itemMenu.rol || hasRole(cf3j_itemMenu.rol))),
        }))
        .filter((cf3j_grupo) => cf3j_grupo.items.length > 0),
);

// "plan_cuentas.index" también queda activo en plan_cuentas.create, plan_cuentas.edit...
const esActivo = (cf3j_ruta) => route().current(cf3j_ruta.replace(/\.index$/, '.*')) || route().current(cf3j_ruta);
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
            <template v-for="cf3j_grupo in cf3j_gruposVisibles" :key="cf3j_grupo.grupo">
                <li class="menu-title is-drawer-close:hidden">{{ cf3j_grupo.grupo }}</li>
                <li class="menu-title is-drawer-open:hidden px-1 py-2"><hr class="border-base-300" /></li>
                <li v-for="cf3j_itemMenu in cf3j_grupo.items" :key="cf3j_itemMenu.ruta">
                    <Link
                        :href="route(cf3j_itemMenu.ruta)"
                        class="is-drawer-close:tooltip is-drawer-close:tooltip-right is-drawer-close:justify-center"
                        :class="{ 'menu-active': esActivo(cf3j_itemMenu.ruta) }"
                        :data-tip="cf3j_itemMenu.label"
                        @click="cf3j_emitir('navegar')"
                    >
                        <component :is="cf3j_itemMenu.icono" class="size-5 shrink-0" />
                        <span class="is-drawer-close:hidden">{{ cf3j_itemMenu.label }}</span>
                    </Link>
                </li>
            </template>
        </ul>
    </aside>
</template>
