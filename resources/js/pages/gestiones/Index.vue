<script setup>
// Gestiones (GestionController@index): la en curso y la anterior; la anterior se cierra a mano (con todos sus escaneados) o se reabre
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { CalendarClock, FileText, FileWarning, Lock, LockOpen } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import ModalReabrir from '@/components/gestiones/ModalReabrir.vue';
import { useConfirmacion } from '@/composables/useConfirmacion';
import { usePermission } from '@/composables/usePermission';

const cf3j_props = defineProps({
    gestiones: { type: Array, required: true }, // la en curso y la anterior (GestionController::datosGestion)
    minMotivo: { type: Number, required: true },
    maxMotivo: { type: Number, required: true },
});

const { can } = usePermission();
const { confirmar } = useConfirmacion();

// Año de la gestión que se está reabriendo (null: modal cerrado)
const cf3j_reabriendo = ref(null);

// Cierre manual con confirmación: el servidor vuelve a revisar los escaneados
const cerrar = async (cf3j_gestion) => {
    const cf3j_acepta = await confirmar({
        titulo: `Cerrar la gestión ${cf3j_gestion.anio}`,
        mensaje: `Sus ${cf3j_gestion.vigentes + cf3j_gestion.anulados} comprobantes quedarán solo para consulta: no se podrán editar, anular ni registrar, ni subir o reemplazar escaneados. Se puede reabrir después con un motivo.`,
        textoBoton: 'Cerrar gestión',
        tipo: 'warning',
    });
    if (cf3j_acepta) {
        router.patch(route('gestiones.cerrar', cf3j_gestion.anio), {}, { preserveScroll: true });
    }
};
</script>

<template>
    <AppLayout titulo="Gestiones" subtitulo="Años contables: se trabaja en la gestión en curso y se revisa la anterior hasta cerrarla">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <div v-for="cf3j_gestion in gestiones" :key="cf3j_gestion.anio" class="card bg-base-100 border border-base-300">
                <div class="card-body gap-3">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="card-title">Gestión {{ cf3j_gestion.anio }}</h2>
                        <span class="badge" :class="cf3j_gestion.cerrada ? 'badge-neutral' : 'badge-success badge-soft'">
                            <Lock v-if="cf3j_gestion.cerrada" class="size-3" />
                            {{ cf3j_gestion.cerrada ? 'Cerrada' : cf3j_gestion.es_anterior ? 'Abierta (anterior)' : 'Abierta (en curso)' }}
                        </span>
                    </div>

                    <dl class="grid grid-cols-3 gap-2 text-center">
                        <div class="rounded-box bg-base-200 p-2">
                            <dt class="text-xs text-base-content/60">Vigentes</dt>
                            <dd class="text-lg font-semibold">{{ cf3j_gestion.vigentes }}</dd>
                        </div>
                        <div class="rounded-box bg-base-200 p-2">
                            <dt class="text-xs text-base-content/60">Anulados</dt>
                            <dd class="text-lg font-semibold">{{ cf3j_gestion.anulados }}</dd>
                        </div>
                        <div class="rounded-box p-2" :class="cf3j_gestion.sin_escaneado ? 'bg-warning/15' : 'bg-base-200'">
                            <dt class="text-xs text-base-content/60">Sin escaneado</dt>
                            <dd class="text-lg font-semibold" :class="{ 'text-warning': cf3j_gestion.sin_escaneado }">{{ cf3j_gestion.sin_escaneado }}</dd>
                        </div>
                    </dl>

                    <!-- Gestión en curso: no se cierra hasta que termine el año -->
                    <p v-if="!cf3j_gestion.es_anterior" class="text-sm text-base-content/70">
                        Es la gestión de trabajo. Se podrá cerrar desde el próximo año, cuando pase a ser la gestión anterior.
                    </p>

                    <template v-else>
                        <p v-if="cf3j_gestion.cerrada" class="text-sm">
                            Cerrada {{ cf3j_gestion.tipo_cierre === 'Automático' ? 'automáticamente' : 'a mano' }} el {{ cf3j_gestion.cerrada_en }}
                            <template v-if="cf3j_gestion.cerrada_por"> por {{ cf3j_gestion.cerrada_por }}</template>.
                            Sus comprobantes solo se consultan e imprimen.
                        </p>
                        <template v-else>
                            <p class="flex items-start gap-2 text-sm">
                                <CalendarClock class="size-4 mt-0.5 shrink-0 text-info" />
                                <span>Se cerrará automáticamente el <strong>{{ cf3j_gestion.cierre_automatico }}</strong> si nadie la cierra antes (aunque falten escaneados). Mientras tanto se pueden corregir sus comprobantes y registrar los de diciembre.</span>
                            </p>
                            <p v-if="cf3j_gestion.sin_escaneado" class="flex items-start gap-2 text-sm text-warning">
                                <FileWarning class="size-4 mt-0.5 shrink-0" />
                                <span>
                                    Para cerrarla a mano, todos sus comprobantes vigentes deben tener su escaneado firmado.
                                    <Link :href="route('dashboard')" class="link">Ver los que faltan</Link>
                                </span>
                            </p>
                        </template>

                        <p v-if="cf3j_gestion.reabierta_en" class="text-sm text-base-content/70">
                            Reabierta el {{ cf3j_gestion.reabierta_en }}<template v-if="cf3j_gestion.reabierta_por"> por {{ cf3j_gestion.reabierta_por }}</template>:
                            «{{ cf3j_gestion.motivo_reapertura }}»
                        </p>
                    </template>

                    <div class="card-actions justify-end mt-1">
                        <Link :href="route('comprobantes.index', { gestion: cf3j_gestion.anio })" class="btn btn-ghost btn-sm">
                            <FileText class="size-4" /> Ver comprobantes
                        </Link>
                        <button
                            v-if="cf3j_gestion.es_anterior && !cf3j_gestion.cerrada && can('gestiones.cerrar')"
                            type="button"
                            class="btn btn-warning btn-sm"
                            :disabled="!cf3j_gestion.puede_cerrar"
                            :title="cf3j_gestion.puede_cerrar ? '' : 'Faltan escaneados de comprobantes vigentes'"
                            @click="cerrar(cf3j_gestion)"
                        >
                            <Lock class="size-4" /> Cerrar gestión
                        </button>
                        <button
                            v-if="cf3j_gestion.puede_reabrir && can('gestiones.reabrir')"
                            type="button"
                            class="btn btn-outline btn-sm"
                            @click="cf3j_reabriendo = cf3j_gestion.anio"
                        >
                            <LockOpen class="size-4" /> Reabrir
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <ModalReabrir :anio="cf3j_reabriendo" :min-motivo="minMotivo" :max-motivo="maxMotivo" @cerrar="cf3j_reabriendo = null" />
    </AppLayout>
</template>
