<script setup>
// Lista de reportes contables (ReporteController@index). Para agregar uno, añada su tarjeta: { titulo, descripcion, ruta, icono, permiso }
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { BookOpenText, NotebookText } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import { usePermission } from '@/composables/usePermission';

const { can } = usePermission();

const cf3j_reportes = [
    {
        titulo: 'Libro Diario',
        descripcion: 'Todos los asientos en orden de fecha, con sus cuentas, debe y haber.',
        ruta: 'reportes.libro_diario',
        icono: NotebookText,
        permiso: 'reportes.libro_diario',
    },
    {
        titulo: 'Libro Mayor',
        descripcion: 'Movimientos de cada cuenta, con su saldo anterior y su saldo acumulado.',
        ruta: 'reportes.libro_mayor',
        icono: BookOpenText,
        permiso: 'reportes.libro_mayor',
    },
];

const cf3j_visibles = computed(() => cf3j_reportes.filter((cf3j_reporte) => can(cf3j_reporte.permiso)));
</script>

<template>
    <AppLayout titulo="Reportes" subtitulo="Libros contables en pantalla, Excel y PDF">
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4">
            <Link
                v-for="cf3j_reporte in cf3j_visibles"
                :key="cf3j_reporte.ruta"
                :href="route(cf3j_reporte.ruta)"
                class="card bg-base-100 border border-base-300 hover:border-primary focus-visible:border-primary transition-colors"
            >
                <div class="card-body flex-row items-start gap-4">
                    <component :is="cf3j_reporte.icono" class="size-6 shrink-0 text-primary" />
                    <div>
                        <h2 class="card-title">{{ cf3j_reporte.titulo }}</h2>
                        <p class="text-sm text-base-content/70">{{ cf3j_reporte.descripcion }}</p>
                    </div>
                </div>
            </Link>
        </div>
    </AppLayout>
</template>
