<script setup>
// Cotizaciones del dólar y la UFV (CotizacionController@index): la de hoy llega sola de la API; también se registran o corrigen a mano
import { reactive, ref, watch } from 'vue';
import { Deferred, router } from '@inertiajs/vue3';
import { CloudDownload, Pencil, Plus, TriangleAlert } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import Paginacion from '@/components/ui/Paginacion.vue';
import ModalCotizacion from '@/components/cotizaciones/ModalCotizacion.vue';
import { useConfirmacion } from '@/composables/useConfirmacion';
import { usePermission } from '@/composables/usePermission';
import { COLORES_ACCION } from '@/utils/coloresAcciones';

const cf3j_props = defineProps({
    cotizaciones: { type: Object, required: true }, // paginate() de Laravel
    deHoy: { type: Object, default: null }, // diferida: llega después de abrir la página
    hoy: { type: String, required: true },
    filtros: { type: Object, default: () => ({}) },
    meses: { type: Object, required: true },
});

const { can } = usePermission();
const { confirmar } = useConfirmacion();

const cf3j_filtros = reactive({ anio: cf3j_props.filtros.anio ?? '', mes: cf3j_props.filtros.mes ?? '' });
const filtrar = () => {
    router.get(route('cotizaciones.index'), { ...cf3j_filtros, por_pagina: cf3j_props.filtros.por_pagina ?? undefined }, { preserveState: true, replace: true });
};

// Si la de hoy se acaba de guardar, la lista (que se cargó antes) se actualiza
watch(
    () => cf3j_props.deHoy,
    (cf3j_cotizacion) => {
        const cf3j_enLista = cf3j_props.cotizaciones.data.some((cf3j_fila) => cf3j_fila.id === cf3j_cotizacion?.id);
        if (cf3j_cotizacion && !cf3j_enLista && cf3j_props.cotizaciones.current_page === 1 && !cf3j_filtros.anio && !cf3j_filtros.mes) {
            router.reload({ only: ['cotizaciones'] });
        }
    },
);

// Consulta a la API la fecha elegida; reemplazar una guardada se confirma
const cf3j_fechaApi = ref(cf3j_props.hoy);
const cf3j_consultando = ref(false);
const obtener = async () => {
    const cf3j_guardada = [cf3j_props.deHoy, ...cf3j_props.cotizaciones.data].find((cf3j_fila) => cf3j_fila?.fecha === cf3j_fechaApi.value);
    if (cf3j_guardada) {
        const cf3j_acepta = await confirmar({
            titulo: 'Reemplazar la cotización',
            mensaje: `La fecha ${cf3j_guardada.fecha_texto} ya tiene dólar ${cf3j_guardada.valor_usd} y UFV ${cf3j_guardada.valor_ufv}. Se reemplazarán por los valores de la API.`,
            textoBoton: 'Reemplazar',
            tipo: 'warning',
        });
        if (!cf3j_acepta) return;
    }
    router.post(route('cotizaciones.obtener'), { fecha: cf3j_fechaApi.value }, {
        preserveScroll: true,
        onStart: () => (cf3j_consultando.value = true),
        onFinish: () => (cf3j_consultando.value = false),
    });
};

// Modal de registro manual (null) o de corrección (la cotización elegida)
const cf3j_modalAbierto = ref(false);
const cf3j_editando = ref(null);
const abrirModal = (cf3j_cotizacion) => {
    cf3j_editando.value = cf3j_cotizacion;
    cf3j_modalAbierto.value = true;
};
</script>

<template>
    <AppLayout titulo="Cotizaciones" subtitulo="Dólar oficial y UFV de cada día, publicados por el Banco Central de Bolivia">
        <template v-if="can('cotizaciones.crear')" #acciones>
            <button type="button" class="btn btn-primary" @click="abrirModal(null)"><Plus class="size-4" /> Registrar a mano</button>
        </template>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
            <!-- Valores de hoy -->
            <div class="card bg-base-100 border border-base-300 lg:col-span-2">
                <div class="card-body">
                    <h2 class="card-title text-base">Hoy</h2>
                    <Deferred data="deHoy">
                        <template #fallback>
                            <p class="flex items-center gap-2 text-sm text-base-content/70"><span class="loading loading-spinner loading-sm"></span> Consultando los valores de hoy…</p>
                        </template>
                        <dl v-if="deHoy" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="rounded-box bg-base-200 p-3">
                                <dt class="text-sm text-base-content/60">Dólar (Bs por 1 $us)</dt>
                                <dd class="font-mono text-2xl font-semibold">{{ deHoy.valor_usd }}</dd>
                            </div>
                            <div class="rounded-box bg-base-200 p-3">
                                <dt class="text-sm text-base-content/60">UFV (Bs por 1 UFV)</dt>
                                <dd class="font-mono text-2xl font-semibold">{{ deHoy.valor_ufv }}</dd>
                            </div>
                        </dl>
                        <div v-else role="alert" class="alert alert-warning alert-soft">
                            <TriangleAlert class="size-5" />
                            <span>No se pudieron obtener los valores de hoy. Intente de nuevo en unos minutos o regístrelos a mano.</span>
                        </div>
                    </Deferred>
                </div>
            </div>

            <!-- Consulta de una fecha a la API -->
            <form v-if="can('cotizaciones.crear')" class="card bg-base-100 border border-base-300" @submit.prevent="obtener">
                <div class="card-body">
                    <h2 class="card-title text-base">Obtener de internet</h2>
                    <div class="join">
                        <input v-model="cf3j_fechaApi" type="date" class="input join-item" :max="hoy" aria-label="Fecha que se consulta" required />
                        <button class="btn btn-outline join-item" :disabled="cf3j_consultando">
                            <span v-if="cf3j_consultando" class="loading loading-spinner loading-sm"></span>
                            <CloudDownload v-else class="size-4" /> Obtener
                        </button>
                    </div>
                    <p class="text-xs text-base-content/60">Datos del BCB a través de la API independiente de cucu. El dólar se obtiene desde el 29/06/2026; las fechas anteriores se registran a mano.</p>
                </div>
            </form>
        </div>

        <div class="card bg-base-100 border border-base-300">
            <div class="card-body">
                <div class="flex flex-wrap gap-2">
                    <input
                        v-model="cf3j_filtros.anio"
                        type="text"
                        inputmode="numeric"
                        class="input w-28"
                        maxlength="4"
                        placeholder="Año"
                        aria-label="Año"
                        @input="cf3j_filtros.anio = cf3j_filtros.anio.replace(/\D/g, '')"
                        @change="filtrar"
                    />
                    <select v-model="cf3j_filtros.mes" class="select w-44" aria-label="Mes" @change="filtrar">
                        <option value="">Todos los meses</option>
                        <option v-for="(cf3j_nombre, cf3j_numero) in meses" :key="cf3j_numero" :value="String(cf3j_numero)">{{ cf3j_nombre }}</option>
                    </select>
                </div>

                <div class="overflow-x-auto">
                    <table class="table table-zebra">
                        <thead>
                            <tr>
                                <th class="w-12">N°</th>
                                <th>Fecha</th>
                                <th class="text-right">Dólar (Bs)</th>
                                <th class="text-right">UFV (Bs)</th>
                                <th>Origen</th>
                                <th v-if="can('cotizaciones.editar')" class="text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(cf3j_cotizacion, cf3j_indice) in cotizaciones.data" :key="cf3j_cotizacion.id">
                                <td class="text-base-content/60">{{ cotizaciones.from + cf3j_indice }}</td>
                                <td>{{ cf3j_cotizacion.fecha_texto }}</td>
                                <td class="text-right font-mono">{{ cf3j_cotizacion.valor_usd }}</td>
                                <td class="text-right font-mono">{{ cf3j_cotizacion.valor_ufv }}</td>
                                <td>
                                    <span class="badge badge-sm badge-soft" :class="cf3j_cotizacion.origen === 'MANUAL' ? 'badge-warning' : 'badge-info'">
                                        {{ cf3j_cotizacion.origen === 'MANUAL' ? 'A mano' : 'Internet (BCB)' }}
                                    </span>
                                </td>
                                <td v-if="can('cotizaciones.editar')" class="text-right">
                                    <button type="button" class="btn btn-ghost btn-sm btn-square" :class="COLORES_ACCION.editar" title="Corregir" @click="abrirModal(cf3j_cotizacion)">
                                        <Pencil class="size-4" />
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="cotizaciones.data.length === 0">
                                <td colspan="6" class="text-center text-base-content/60 py-8">No hay cotizaciones registradas.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <Paginacion :datos="cotizaciones" />
            </div>
        </div>

        <ModalCotizacion :abierto="cf3j_modalAbierto" :cotizacion="cf3j_editando" :hoy="hoy" @cerrar="cf3j_modalAbierto = false" />
    </AppLayout>
</template>
