<script setup>
// Botón desplegable para descargar un listado en CSV, Excel o PDF
// Uso: <BotonExportar ruta="plan_cuentas.exportar" /> (la ruta recibe el parámetro {formato})
import { Download, FileSpreadsheet, FileText, FileType } from 'lucide-vue-next';

const props = defineProps({
    ruta: { type: String, required: true }, // nombre de la ruta de Laravel
    parametros: { type: Object, default: () => ({}) }, // parámetros extra de la ruta (filtros, etc.)
    formatos: { type: Array, default: () => ['xlsx', 'pdf', 'csv'] }, // formatos a mostrar
});

// Texto e ícono de cada formato
const opciones = {
    xlsx: { etiqueta: 'Excel (.xlsx)', icono: FileSpreadsheet, color: 'text-success' },
    pdf: { etiqueta: 'PDF (.pdf)', icono: FileText, color: 'text-error' },
    csv: { etiqueta: 'CSV (.csv)', icono: FileType, color: 'text-info' },
};

// URL de descarga del formato elegido
const url = (formato) => route(props.ruta, { ...props.parametros, formato });

// Cierra el desplegable de daisyUI (se mantiene abierto mientras tenga el foco)
const cerrar = () => document.activeElement?.blur();
</script>

<template>
    <div class="dropdown dropdown-end">
        <div tabindex="0" role="button" class="btn btn-outline btn-sm">
            <Download class="size-4" /> Exportar
        </div>
        <ul tabindex="0" class="dropdown-content menu z-30 mt-2 w-48 rounded-box border border-base-300 bg-base-100 p-2 shadow-lg">
            <li v-for="formato in formatos" :key="formato">
                <!-- Enlace normal (no Link de Inertia) para que el navegador descargue el archivo -->
                <a :href="url(formato)" download @click="cerrar">
                    <component :is="opciones[formato].icono" class="size-4" :class="opciones[formato].color" />
                    {{ opciones[formato].etiqueta }}
                </a>
            </li>
        </ul>
    </div>
</template>
