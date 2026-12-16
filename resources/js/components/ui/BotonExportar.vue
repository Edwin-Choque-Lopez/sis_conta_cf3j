<script setup>
// Botón para descargar un listado en CSV, Excel o PDF; con "alcances" abre una ventana para elegir qué registros exportar
// Uso: <BotonExportar ruta="plan_cuentas.exportar" :alcances="[...]" /> (la ruta recibe el parámetro {formato})
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { Download, FileSpreadsheet, FileText, FileType } from 'lucide-vue-next';

const cf3j_props = defineProps({
    ruta: { type: String, required: true }, // nombre de la ruta de Laravel
    parametros: { type: Object, default: () => ({}) }, // parámetros extra de la ruta (filtros, etc.)
    formatos: { type: Array, default: () => ['xlsx', 'pdf', 'csv'] }, // formatos a mostrar
    alcances: { type: Array, default: () => [] }, // [{ valor, etiqueta, descripcion }]: se envían como ?alcance=
});

// Texto e ícono de cada formato
const cf3j_opcionesFormato = {
    xlsx: { etiqueta: 'Excel (.xlsx)', icono: FileSpreadsheet, color: 'text-success' },
    pdf: { etiqueta: 'PDF (.pdf)', icono: FileText, color: 'text-error' },
    csv: { etiqueta: 'CSV (.csv)', icono: FileType, color: 'text-info' },
};

// Ventana de alcance: abierta o cerrada y alcance elegido (el primero por defecto)
const cf3j_ventanaAbierta = ref(false);
const cf3j_alcance = ref(cf3j_props.alcances[0]?.valor ?? null);

// URL de descarga del formato elegido
const url = (cf3j_formato) => route(cf3j_props.ruta, { ...cf3j_props.parametros, ...(cf3j_alcance.value ? { alcance: cf3j_alcance.value } : {}), formato: cf3j_formato });

// Cierra el desplegable de daisyUI (se mantiene abierto mientras tenga el foco)
const cerrar = () => document.activeElement?.blur();

// La tecla Esc cierra la ventana de exportar
const cerrarConEsc = (cf3j_evento) => {
    if (cf3j_evento.key === 'Escape') cf3j_ventanaAbierta.value = false;
};
onMounted(() => window.addEventListener('keydown', cerrarConEsc));
onBeforeUnmount(() => window.removeEventListener('keydown', cerrarConEsc));
</script>

<template>
    <!-- Con alcances: botón que abre la ventana de dos pasos -->
    <template v-if="alcances.length">
        <button type="button" class="btn btn-outline btn-sm" @click="cf3j_ventanaAbierta = true">
            <Download class="size-4" /> Exportar
        </button>

        <dialog class="modal" :class="{ 'modal-open': cf3j_ventanaAbierta }">
            <div class="modal-box">
                <h3 class="flex items-center gap-2 text-lg font-semibold"><Download class="size-5" /> Exportar</h3>

                <p class="mt-4 text-sm font-medium">1. ¿Qué desea exportar?</p>
                <div class="mt-2 flex flex-col gap-2">
                    <label
                        v-for="cf3j_opcionAlcance in alcances"
                        :key="cf3j_opcionAlcance.valor"
                        class="flex cursor-pointer items-start gap-3 rounded-box border p-3"
                        :class="cf3j_alcance === cf3j_opcionAlcance.valor ? 'border-primary bg-primary/5' : 'border-base-300'"
                    >
                        <input v-model="cf3j_alcance" type="radio" class="radio radio-primary radio-sm mt-0.5" :value="cf3j_opcionAlcance.valor" />
                        <span>
                            <span class="font-medium">{{ cf3j_opcionAlcance.etiqueta }}</span>
                            <span v-if="cf3j_opcionAlcance.descripcion" class="block text-sm text-base-content/60">{{ cf3j_opcionAlcance.descripcion }}</span>
                        </span>
                    </label>
                </div>

                <p class="mt-4 text-sm font-medium">2. Elija el formato para descargar</p>
                <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-3">
                    <!-- Enlace normal (no Link de Inertia): el servidor envía el archivo como adjunto; si hay un error (sesión vencida, 403), se muestra como página -->
                    <a v-for="cf3j_formato in formatos" :key="cf3j_formato" :href="url(cf3j_formato)" class="btn btn-outline" @click="cf3j_ventanaAbierta = false">
                        <component :is="cf3j_opcionesFormato[cf3j_formato].icono" class="size-4" :class="cf3j_opcionesFormato[cf3j_formato].color" />
                        {{ cf3j_opcionesFormato[cf3j_formato].etiqueta }}
                    </a>
                </div>

                <div class="modal-action">
                    <button type="button" class="btn btn-ghost" @click="cf3j_ventanaAbierta = false">Cancelar</button>
                </div>
            </div>
            <div class="modal-backdrop" @click="cf3j_ventanaAbierta = false"></div>
        </dialog>
    </template>

    <!-- Sin alcances: desplegable directo con los formatos -->
    <div v-else class="dropdown dropdown-end">
        <div tabindex="0" role="button" class="btn btn-outline btn-sm">
            <Download class="size-4" /> Exportar
        </div>
        <ul tabindex="0" class="dropdown-content menu z-30 mt-2 w-48 rounded-box border border-base-300 bg-base-100 p-2 shadow-lg">
            <li v-for="cf3j_formato in formatos" :key="cf3j_formato">
                <a :href="url(cf3j_formato)" @click="cerrar">
                    <component :is="cf3j_opcionesFormato[cf3j_formato].icono" class="size-4" :class="cf3j_opcionesFormato[cf3j_formato].color" />
                    {{ cf3j_opcionesFormato[cf3j_formato].etiqueta }}
                </a>
            </li>
        </ul>
    </div>
</template>
