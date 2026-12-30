<script setup>
// Reparte lo que cobra un comprobante entre las deudas pendientes de la cuenta (una o varias, en todo o en parte)
import { computed, reactive, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { Link2 } from 'lucide-vue-next';
import { aCentavos, filtrarMonto, mostrarMonto } from '@/utils/montos';

const cf3j_props = defineProps({
    comprobanteId: { type: Number, required: true },
    disponible: { type: String, required: true }, // "150.00": lo que queda del comprobante
    deudas: { type: Array, required: true },
});

const cf3j_montos = reactive({}); // id de la deuda => monto escrito
const cf3j_buscar = ref('');
const cf3j_errores = ref([]);
const cf3j_enviando = ref(false);

const normalizar = (cf3j_texto) => cf3j_texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
const cf3j_visibles = computed(() => {
    const cf3j_texto = normalizar(cf3j_buscar.value.trim());
    // Las que ya tienen un monto escrito no se esconden al buscar
    return cf3j_props.deudas.filter((cf3j_deuda) => cf3j_montos[cf3j_deuda.id] || normalizar(`${cf3j_deuda.nombre_deudor} ${cf3j_deuda.detalle} ${cf3j_deuda.texto_documento}`).includes(cf3j_texto));
});

const cf3j_asignado = computed(() => Object.values(cf3j_montos).reduce((cf3j_suma, cf3j_monto) => cf3j_suma + aCentavos(cf3j_monto), 0n));
const cf3j_resto = computed(() => aCentavos(cf3j_props.disponible) - cf3j_asignado.value);
const excede = (cf3j_deuda) => aCentavos(cf3j_montos[cf3j_deuda.id]) > aCentavos(cf3j_deuda.saldo);
const cf3j_listo = computed(() => cf3j_asignado.value > 0n && cf3j_resto.value >= 0n && !cf3j_props.deudas.some(excede));

// Llena la deuda con todo su saldo o con lo que queda del comprobante, lo que sea menor
const completar = (cf3j_deuda) => {
    const cf3j_saldo = aCentavos(cf3j_deuda.saldo);
    const cf3j_libre = cf3j_resto.value + aCentavos(cf3j_montos[cf3j_deuda.id]);
    const cf3j_monto = cf3j_saldo < cf3j_libre ? cf3j_saldo : cf3j_libre;
    cf3j_montos[cf3j_deuda.id] = cf3j_monto > 0n ? mostrarMonto(cf3j_monto).replace(/,/g, '') : '';
};

const guardar = () => {
    const cf3j_cobros = Object.entries(cf3j_montos)
        .filter(([, cf3j_monto]) => aCentavos(cf3j_monto) > 0n)
        .map(([cf3j_id, cf3j_monto]) => ({ partida_id: Number(cf3j_id), monto: cf3j_monto.replace(/\.$/, '') }));
    router.post(route('partidas.cobros.store'), { comprobante_id: cf3j_props.comprobanteId, cobros: cf3j_cobros }, {
        preserveScroll: true,
        onStart: () => (cf3j_enviando.value = true),
        onFinish: () => (cf3j_enviando.value = false),
        onSuccess: () => {
            cf3j_errores.value = [];
            Object.keys(cf3j_montos).forEach((cf3j_id) => delete cf3j_montos[cf3j_id]);
        },
        onError: (cf3j_recibidos) => (cf3j_errores.value = Object.values(cf3j_recibidos)),
    });
};
</script>

<template>
    <p v-if="!deudas.length" class="text-sm text-base-content/70">
        No hay deudas pendientes en esta cuenta hasta la fecha del comprobante. Registre primero la deuda (desde su comprobante o como saldo anterior) y vuelva a esta página.
    </p>
    <form v-else @submit.prevent="guardar">
        <input v-if="deudas.length > 8" v-model="cf3j_buscar" type="search" class="input input-sm w-full sm:w-80 mb-2" placeholder="Buscar nombre o detalle" aria-label="Buscar deuda" />
        <div class="overflow-x-auto max-h-96">
            <table class="table table-sm table-pin-rows">
                <thead>
                    <tr>
                        <th>Documento</th>
                        <th>Nombre / detalle</th>
                        <th class="text-right">Saldo</th>
                        <th class="text-right w-52">Cobra ahora</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="cf3j_deuda in cf3j_visibles" :key="cf3j_deuda.id">
                        <td class="whitespace-nowrap font-mono text-xs">{{ cf3j_deuda.texto_documento }}</td>
                        <td>
                            {{ cf3j_deuda.nombre_deudor }}
                            <span v-if="cf3j_deuda.misma_persona" class="badge badge-success badge-soft badge-xs">Misma persona</span>
                            <span class="block text-xs text-base-content/60">{{ cf3j_deuda.detalle }}</span>
                        </td>
                        <td class="text-right font-mono">{{ cf3j_deuda.saldo_texto }}</td>
                        <td>
                            <div class="join w-full">
                                <input
                                    v-model="cf3j_montos[cf3j_deuda.id]"
                                    type="text"
                                    inputmode="decimal"
                                    class="input input-sm join-item w-full font-mono text-right"
                                    :class="{ 'input-error': excede(cf3j_deuda) }"
                                    placeholder="0.00"
                                    :aria-label="`Monto que cobra de ${cf3j_deuda.nombre_deudor}`"
                                    @input="cf3j_montos[cf3j_deuda.id] = filtrarMonto(cf3j_montos[cf3j_deuda.id])"
                                />
                                <button type="button" class="btn btn-sm join-item" title="Cobrar todo lo posible" @click="completar(cf3j_deuda)">Todo</button>
                            </div>
                            <p v-if="excede(cf3j_deuda)" class="text-error text-xs mt-1">Supera su saldo</p>
                        </td>
                    </tr>
                    <tr v-if="!cf3j_visibles.length"><td colspan="4" class="text-center text-base-content/60 py-4">Sin resultados.</td></tr>
                </tbody>
            </table>
        </div>
        <p v-for="cf3j_error in cf3j_errores" :key="cf3j_error" class="text-error text-sm mt-2">{{ cf3j_error }}</p>
        <div class="flex flex-wrap items-center justify-end gap-3 mt-3">
            <span class="text-sm" :class="cf3j_resto < 0n ? 'text-error' : 'text-base-content/70'">
                {{ cf3j_resto < 0n ? 'Se pasa por' : 'Queda por enlazar' }}: <span class="font-mono">{{ mostrarMonto(cf3j_resto < 0n ? -cf3j_resto : cf3j_resto) }}</span>
            </span>
            <button class="btn btn-primary" :disabled="!cf3j_listo || cf3j_enviando">
                <span v-if="cf3j_enviando" class="loading loading-spinner loading-sm"></span>
                <Link2 v-else class="size-4" /> Registrar cobro
            </button>
        </div>
    </form>
</template>
