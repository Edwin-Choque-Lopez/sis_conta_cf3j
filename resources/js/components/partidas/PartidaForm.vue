<script setup>
// Campos de una deuda por cobrar, compartidos por Create, Edit y Enlazar; el backend vuelve a validar todo
import { Building2, PenLine, User } from 'lucide-vue-next';
import CampoFormulario from '@/components/ui/CampoFormulario.vue';
import CampoAutocompletar from '@/components/ui/CampoAutocompletar.vue';
import { filtrarMonto } from '@/utils/montos';

const cf3j_props = defineProps({
    form: { type: Object, required: true },
    entidades: { type: Array, required: true },
    personal: { type: Array, required: true },
    // Solo un saldo anterior al sistema: sin comprobante, se escriben su documento y su fecha
    conDocumento: { type: Boolean, default: false },
    documentos: { type: Object, default: () => ({}) }, // { CI: 'Comprobante de ingreso', ... }
    hoy: { type: String, default: '' },
});

const cf3j_tiposDeudor = [
    { valor: 'entidad', texto: 'Entidad', icono: Building2 },
    { valor: 'personal', texto: 'Personal', icono: User },
    { valor: 'nombre', texto: 'Otro nombre', icono: PenLine },
];

// Letras, números y signos de escritura, sin ¿ ? (igual que TEXTO_DESCRIPTIVO en PHP)
const limpiarTexto = (cf3j_campo) => {
    cf3j_props.form[cf3j_campo] = cf3j_props.form[cf3j_campo].replace(/[^\p{L}\p{N}\s.,;:\-()"'/&%¡!°]/gu, '');
};

const estado = (cf3j_opcion) => (cf3j_opcion.estado ? '' : ' (desactivado)');
</script>

<template>
    <div v-if="conDocumento" class="grid sm:grid-cols-2 gap-x-4">
        <CampoFormulario etiqueta="Documento" :error="form.errors.documento" ayuda="Con qué comprobante se registró en su momento">
            <select v-model="form.documento" class="select w-full" :class="{ 'select-error': form.errors.documento }" required>
                <option v-for="(cf3j_texto, cf3j_clave) in documentos" :key="cf3j_clave" :value="cf3j_clave">{{ cf3j_clave }} · {{ cf3j_texto }}</option>
            </select>
        </CampoFormulario>
        <CampoFormulario etiqueta="Fecha" :error="form.errors.fecha" ayuda="Fecha en que nació la deuda">
            <input v-model="form.fecha" type="date" class="input w-full" :class="{ 'input-error': form.errors.fecha }" min="2000-01-01" :max="hoy" required />
        </CampoFormulario>
    </div>

    <fieldset class="fieldset">
        <legend class="fieldset-legend">¿Quién debe?</legend>
        <div class="join">
            <button
                v-for="cf3j_tipo in cf3j_tiposDeudor"
                :key="cf3j_tipo.valor"
                type="button"
                class="btn btn-sm join-item"
                :class="form.deudor_tipo === cf3j_tipo.valor ? 'btn-primary' : 'btn-outline'"
                @click="form.deudor_tipo = cf3j_tipo.valor"
            >
                <component :is="cf3j_tipo.icono" class="size-4" /> {{ cf3j_tipo.texto }}
            </button>
        </div>
    </fieldset>
    <CampoFormulario v-if="form.deudor_tipo === 'entidad'" etiqueta="Entidad" :error="form.errors.entidad_id">
        <CampoAutocompletar
            v-model="form.entidad_id"
            :opciones="entidades"
            :buscar-en="(cf3j_opcion) => `${cf3j_opcion.razon_social} ${cf3j_opcion.nit_ci}`"
            :mostrar="(cf3j_opcion) => `${cf3j_opcion.razon_social}${estado(cf3j_opcion)}`"
            :error="!!form.errors.entidad_id"
            placeholder="Razón social, CI o NIT"
        />
    </CampoFormulario>
    <CampoFormulario v-else-if="form.deudor_tipo === 'personal'" etiqueta="Personal" :error="form.errors.personal_id">
        <CampoAutocompletar
            v-model="form.personal_id"
            :opciones="personal"
            :buscar-en="(cf3j_opcion) => `${cf3j_opcion.nombre} ${cf3j_opcion.ci}`"
            :mostrar="(cf3j_opcion) => `${cf3j_opcion.nombre}${estado(cf3j_opcion)}`"
            :error="!!form.errors.personal_id"
            placeholder="Nombre o CI"
        />
    </CampoFormulario>
    <CampoFormulario v-else etiqueta="Nombre" :error="form.errors.nombre" ayuda="Para saldos sin una persona registrada, ej.: GESTIÓN 2022">
        <input v-model="form.nombre" type="text" class="input w-full uppercase" :class="{ 'input-error': form.errors.nombre }" maxlength="150" required />
    </CampoFormulario>

    <CampoFormulario etiqueta="Detalle" :error="form.errors.detalle" :ayuda="`${form.detalle.length} / 250 caracteres. Sale en el reporte`">
        <textarea v-model="form.detalle" class="textarea w-full" :class="{ 'textarea-error': form.errors.detalle }" rows="2" maxlength="250" required @change="limpiarTexto('detalle')"></textarea>
    </CampoFormulario>
    <div class="grid sm:grid-cols-3 gap-x-4">
        <CampoFormulario etiqueta="Monto (Bs)" :error="form.errors.monto || form.errors.comprobante_id">
            <input
                v-model="form.monto"
                type="text"
                inputmode="decimal"
                class="input w-full font-mono text-right"
                :class="{ 'input-error': form.errors.monto }"
                placeholder="0.00"
                required
                @input="form.monto = filtrarMonto(form.monto)"
            />
        </CampoFormulario>
        <CampoFormulario class="sm:col-span-2" etiqueta="Observaciones" opcional :error="form.errors.observaciones">
            <input v-model="form.observaciones" type="text" class="input w-full" :class="{ 'input-error': form.errors.observaciones }" maxlength="250" @change="limpiarTexto('observaciones')" />
        </CampoFormulario>
    </div>
</template>
