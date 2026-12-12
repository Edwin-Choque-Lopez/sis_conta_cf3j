<!-- [CONFIG] Layout principal: menú lateral (drawer de daisyUI) + barra superior + mensajes flash -->
<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    LayoutDashboard, BookOpen, NotebookPen, FileSpreadsheet,
    Users, ShieldCheck, LogOut, Menu, CircleUser, X,
} from 'lucide-vue-next';
import { usePermission } from '@/composables/usePermission';

defineProps({
    titulo: { type: String, default: '' },
});

const page = usePage();
const usuario = computed(() => page.props.auth.user);
const { can } = usePermission();

// Menú lateral: agregar aquí cada módulo nuevo (solo se muestra si la ruta existe y hay permiso)
const menu = [
    { label: 'Dashboard', ruta: 'dashboard', icono: LayoutDashboard, permiso: null },
    { label: 'Plan de cuentas', ruta: 'cuentas.index', icono: BookOpen, permiso: 'cuentas.ver' },
    { label: 'Asientos', ruta: 'asientos.index', icono: NotebookPen, permiso: 'asientos.ver' },
    { label: 'Reportes', ruta: 'reportes.index', icono: FileSpreadsheet, permiso: 'reportes.ver' },
    { label: 'Usuarios', ruta: 'usuarios.index', icono: Users, permiso: 'usuarios.ver' },
    { label: 'Roles', ruta: 'roles.index', icono: ShieldCheck, permiso: 'roles.ver' },
];

const menuVisible = computed(() =>
    menu.filter((item) => route().has(item.ruta) && (!item.permiso || can(item.permiso))),
);

// Marca como activo "cuentas.index" también cuando estamos en cuentas.create, cuentas.edit...
const esActivo = (ruta) => route().current(ruta.replace(/\.index$/, '.*')) || route().current(ruta);

// Mensajes flash enviados con Inertia::flash() desde los controladores
const mensaje = ref(null);
let temporizador;

watch(
    () => page.flash,
    (flash) => {
        if (!flash?.success && !flash?.error) return;

        mensaje.value = flash.success
            ? { tipo: 'success', texto: flash.success }
            : { tipo: 'error', texto: flash.error };

        clearTimeout(temporizador);
        temporizador = setTimeout(() => (mensaje.value = null), 4000);
    },
    { immediate: true },
);
</script>

<template>
    <Head :title="titulo" />

    <div class="drawer lg:drawer-open">
        <input id="menu-lateral" type="checkbox" class="drawer-toggle" />

        <!-- Contenido -->
        <div class="drawer-content flex flex-col min-h-screen bg-base-200">
            <nav class="navbar bg-base-100 shadow-sm px-4">
                <label for="menu-lateral" class="btn btn-ghost btn-square lg:hidden">
                    <Menu class="size-5" />
                </label>
                <div class="flex-1 text-lg font-semibold">{{ titulo }}</div>

                <div class="dropdown dropdown-end">
                    <div tabindex="0" role="button" class="btn btn-ghost gap-2">
                        <CircleUser class="size-5" />
                        <span class="hidden sm:inline">{{ usuario?.name }}</span>
                    </div>
                    <ul tabindex="0" class="dropdown-content menu bg-base-100 rounded-box shadow w-56 z-10 mt-2">
                        <li class="menu-title">{{ usuario?.roles?.join(', ') }}</li>
                        <li>
                            <Link :href="route('logout')" method="post" as="button">
                                <LogOut class="size-4" /> Cerrar sesión
                            </Link>
                        </li>
                    </ul>
                </div>
            </nav>

            <main class="flex-1 p-4 lg:p-6">
                <slot />
            </main>
        </div>

        <!-- Menú lateral -->
        <div class="drawer-side z-20">
            <label for="menu-lateral" class="drawer-overlay"></label>
            <aside class="bg-base-100 min-h-full w-64 border-r border-base-300">
                <div class="p-4 border-b border-base-300">
                    <p class="font-bold text-primary leading-tight">Campo Ferial<br />3 de Julio</p>
                    <p class="text-xs text-base-content/60">Sistema Contable</p>
                </div>
                <ul class="menu w-full gap-1">
                    <li v-for="item in menuVisible" :key="item.ruta">
                        <Link :href="route(item.ruta)" :class="{ 'menu-active': esActivo(item.ruta) }">
                            <component :is="item.icono" class="size-4" />
                            {{ item.label }}
                        </Link>
                    </li>
                </ul>
            </aside>
        </div>
    </div>

    <!-- Mensajes flash -->
    <div v-if="mensaje" class="toast toast-end z-30">
        <div class="alert" :class="mensaje.tipo === 'success' ? 'alert-success' : 'alert-error'">
            <span>{{ mensaje.texto }}</span>
            <button class="btn btn-ghost btn-xs btn-square" @click="mensaje = null">
                <X class="size-4" />
            </button>
        </div>
    </div>
</template>
