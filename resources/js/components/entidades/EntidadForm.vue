<script setup>
// Campos de la entidad, compartido por Create.vue y Edit.vue (el backend vuelve a validar todo)
import { computed } from 'vue';
import { Building2, User } from 'lucide-vue-next';
import CampoFormulario from '@/components/ui/CampoFormulario.vue';

const cf3j_props = defineProps({
    form: { type: Object, required: true },
    tiposEntidad: { type: Object, required: true },
    tiposPersona: { type: Object, required: true },
});

const cf3j_esEmpresa = computed(() => cf3j_props.form.tipo_persona === 'JURIDICA');

// Empresa: solo dígitos; persona: dígitos, guion y complemento
const limpiarNitCi = () => {
    const cf3j_valor = cf3j_props.form.nit_ci.toUpperCase();
    cf3j_props.form.nit_ci = cf3j_esEmpresa.value ? cf3j_valor.replace(/\D/g, '') : cf3j_valor.replace(/[^0-9A-Z-]/g, '');
};

// Al cambiar a empresa se quita el complemento que no corresponde
const elegirTipoPersona = (cf3j_tipo) => {
    cf3j_props.form.tipo_persona = cf3j_tipo;
    limpiarNitCi();
};

// Mayúsculas y solo los caracteres permitidos
const limpiarRazonSocial = () => {
    cf3j_props.form.razon_social = cf3j_props.form.razon_social.toUpperCase().replace(/[^\p{L}\p{N}\s.,\-()"/&]/gu, '');
};
</script>

<template>
    <CampoFormulario etiqueta="Tipo de persona" :error="form.errors.tipo_persona">
        <div class="join">
            <button
                type="button"
                class="btn join-item"
                :class="form.tipo_persona === 'NATURAL' ? 'btn-primary' : 'btn-outline'"
                @click="elegirTipoPersona('NATURAL')"
            >
                <User class="size-4" /> {{ tiposPersona.NATURAL }}
            </button>
            <button
                type="button"
                class="btn join-item"
                :class="form.tipo_persona === 'JURIDICA' ? 'btn-primary' : 'btn-outline'"
                @click="elegirTipoPersona('JURIDICA')"
            >
                <Building2 class="size-4" /> {{ tiposPersona.JURIDICA }}
            </button>
        </div>
    </CampoFormulario>

    <div class="grid sm:grid-cols-2 gap-x-4">
        <CampoFormulario etiqueta="Tipo de entidad" :error="form.errors.tipo_entidad">
            <select v-model="form.tipo_entidad" class="select w-full" :class="{ 'select-error': form.errors.tipo_entidad }" required>
                <option value="" disabled>Seleccione</option>
                <option v-for="(cf3j_etiqueta, cf3j_valor) in tiposEntidad" :key="cf3j_valor" :value="cf3j_valor">{{ cf3j_etiqueta }}</option>
            </select>
        </CampoFormulario>

        <CampoFormulario
            :etiqueta="cf3j_esEmpresa ? 'NIT' : 'CI o NIT'"
            :error="form.errors.nit_ci"
            :ayuda="cf3j_esEmpresa ? 'Solo dígitos (5 a 15)' : 'De 5 a 15 dígitos; complemento opcional (ej.: 1234567-1B)'"
        >
            <input
                v-model="form.nit_ci"
                class="input w-full font-mono"
                :class="{ 'input-error': form.errors.nit_ci }"
                maxlength="18"
                required
                @input="limpiarNitCi"
            />
        </CampoFormulario>
    </div>

    <CampoFormulario
        :etiqueta="cf3j_esEmpresa ? 'Razón social' : 'Nombre completo'"
        :error="form.errors.razon_social"
        :ayuda="`Letras, números y . , - ( ) &quot; / & · ${form.razon_social.length}/150`"
    >
        <input
            v-model="form.razon_social"
            class="input w-full"
            :class="{ 'input-error': form.errors.razon_social }"
            maxlength="150"
            required
            :placeholder="cf3j_esEmpresa ? 'Ej.: DISTRIBUIDORA ORURO S.R.L.' : 'Ej.: JUAN PÉREZ MAMANI'"
            @input="limpiarRazonSocial"
        />
    </CampoFormulario>
</template>
