<script setup>
// Botón para descargar un listado en CSV, Excel o PDF; con "alcances" abre una ventana para elegir qué registros exportar
// Uso: <BotonExportar ruta="plan_cuentas.exportar" :alcances="[...]" /> (la ruta recibe el parámetro {formato})
import { ref } from 'vue';
import { Download, FileSpreadsheet, FileText, FileType } from 'lucide-vue-next';

const props = defineProps({
    ruta: { type: String, required: true }, // nombre de la ruta de Laravel
    parametros: { type: Object, default: () => ({}) }, // parámetros extra de la ruta (filtros, etc.)
    formatos: { type: Array, default: () => ['xlsx', 'pdf', 'csv'] }, // formatos a mostrar
    alcances: { type: Array, default: () => [] }, // [{ valor, etiqueta, descripcion }]: se envían como ?alcance=
});

// Texto e ícono de cada formato
const opciones = {
    xlsx: { etiqueta: 'Excel (.xlsx)', icono: FileSpreadsheet, color: 'text-success' },
    pdf: { etiqueta: 'PDF (.pdf)', icono: FileText, color: 'text-error' },
    csv: { etiqueta: 'CSV (.csv)', icono: FileType, color: 'text-info' },
};

// Ventana de alcance: abierta o cerrada y alcance elegido (el primero por defecto)
const abierta = ref(false);
const alcance = ref(props.alcances[0]?.valor ?? null);

// URL de descarga del formato elegido
const url = (formato) => route(props.ruta, { ...props.parametros, ...(alcance.value ? { alcance: alcance.value } : {}), formato });

// Cierra el desplegable de daisyUI (se mantiene abierto mientras tenga el foco)
const cerrar = () => document.activeElement?.blur();
</script>

<template>
    <!-- Con alcances: botón que abre la ventana de dos pasos -->
    <template v-if="alcances.length">
        <button type="button" class="btn btn-outline btn-sm" @click="abierta = true">
            <Download class="size-4" /> Exportar
        </button>

        <dialog class="modal" :class="{ 'modal-open': abierta }">
            <div class="modal-box">
                <h3 class="flex items-center gap-2 text-lg font-semibold"><Download class="size-5" /> Exportar</h3>

                <p class="mt-4 text-sm font-medium">1. ¿Qué desea exportar?</p>
                <div class="mt-2 flex flex-col gap-2">
                    <label
                        v-for="opcion in alcances"
                        :key="opcion.valor"
                        class="flex cursor-pointer items-start gap-3 rounded-box border p-3"
                        :class="alcance === opcion.valor ? 'border-primary bg-primary/5' : 'border-base-300'"
                    >
                        <input v-model="alcance" type="radio" class="radio radio-primary radio-sm mt-0.5" :value="opcion.valor" />
                        <span>
                            <span class="font-medium">{{ opcion.etiqueta }}</span>
                            <span v-if="opcion.descripcion" class="block text-sm text-base-content/60">{{ opcion.descripcion }}</span>
                        </span>
                    </label>
                </div>

                <p class="mt-4 text-sm font-medium">2. Elija el formato para descargar</p>
                <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-3">
                    <!-- Enlace normal (no Link de Inertia) para que el navegador descargue el archivo -->
                    <a v-for="formato in formatos" :key="formato" :href="url(formato)" download class="btn btn-outline" @click="abierta = false">
                        <component :is="opciones[formato].icono" class="size-4" :class="opciones[formato].color" />
                        {{ opciones[formato].etiqueta }}
                    </a>
                </div>

                <div class="modal-action">
                    <button type="button" class="btn btn-ghost" @click="abierta = false">Cancelar</button>
                </div>
            </div>
            <div class="modal-backdrop" @click="abierta = false"></div>
        </dialog>
    </template>

    <!-- Sin alcances: desplegable directo con los formatos -->
    <div v-else class="dropdown dropdown-end">
        <div tabindex="0" role="button" class="btn btn-outline btn-sm">
            <Download class="size-4" /> Exportar
        </div>
        <ul tabindex="0" class="dropdown-content menu z-30 mt-2 w-48 rounded-box border border-base-300 bg-base-100 p-2 shadow-lg">
            <li v-for="formato in formatos" :key="formato">
                <a :href="url(formato)" download @click="cerrar">
                    <component :is="opciones[formato].icono" class="size-4" :class="opciones[formato].color" />
                    {{ opciones[formato].etiqueta }}
                </a>
            </li>
        </ul>
    </div>
</template>
