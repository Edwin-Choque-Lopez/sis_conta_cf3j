<script setup>
// Campos de la entidad, compartido por Create.vue y Edit.vue (el backend vuelve a validar todo)
import { computed } from 'vue';
import CampoFormulario from '@/components/ui/CampoFormulario.vue';
import { DOCUMENTO_POR_TIPO, ICONOS_TIPO } from '@/components/entidades/tiposEntidad';
import { AYUDA_CI, MAX_CI, limpiarCi } from '@/utils/documentos';

const cf3j_props = defineProps({
    form: { type: Object, required: true },
    tiposEntidad: { type: Object, required: true },
    tiposDocumento: { type: Object, required: true },
});

const cf3j_esPersona = computed(() => cf3j_props.form.tipo_entidad === 'PERSONA');
const cf3j_esOtro = computed(() => cf3j_props.form.tipo_entidad === 'OTRO');
const cf3j_esNit = computed(() => cf3j_props.form.tipo_documento === 'NIT');

// Máximo del nombre: persona 35, empresa u otro 150
const cf3j_maxNombre = computed(() => (cf3j_esPersona.value ? 35 : 150));

// NIT: solo dígitos; CI: E- de extranjero, dígitos, guion y complemento
const limpiarNitCi = () => {
    const cf3j_valor = cf3j_props.form.nit_ci;
    cf3j_props.form.nit_ci = cf3j_esNit.value ? cf3j_valor.replace(/\D/g, '').slice(0, 15) : limpiarCi(cf3j_valor);
};

// Persona: solo letras y espacios; empresa u otro: también números y . , - ( ) " / &
const limpiarRazonSocial = () => {
    const cf3j_valor = cf3j_props.form.razon_social.toUpperCase();
    cf3j_props.form.razon_social = (cf3j_esPersona.value ? cf3j_valor.replace(/[^\p{L}\s]/gu, '') : cf3j_valor.replace(/[^\p{L}\p{N}\s.,\-()"/&]/gu, '')).slice(0, cf3j_maxNombre.value);
};

// Persona y empresa tienen su documento fijo; al pasar a "Otro" se conserva el que tenía
const elegirTipoEntidad = (cf3j_tipo) => {
    cf3j_props.form.tipo_entidad = cf3j_tipo;
    cf3j_props.form.tipo_documento = DOCUMENTO_POR_TIPO[cf3j_tipo] ?? cf3j_props.form.tipo_documento;
    limpiarNitCi();
    limpiarRazonSocial();
};

// Solo para "Otro": CI o NIT
const elegirDocumento = (cf3j_documento) => {
    cf3j_props.form.tipo_documento = cf3j_documento;
    limpiarNitCi();
};
</script>

<template>
    <CampoFormulario etiqueta="Tipo de entidad" :error="form.errors.tipo_entidad" ayuda="¿Se registra una persona, una empresa u otro (institución, asociación...)?">
        <div class="join">
            <button
                v-for="(cf3j_etiqueta, cf3j_tipo) in tiposEntidad"
                :key="cf3j_tipo"
                type="button"
                class="btn join-item"
                :class="form.tipo_entidad === cf3j_tipo ? 'btn-primary' : 'btn-outline'"
                @click="elegirTipoEntidad(cf3j_tipo)"
            >
                <component :is="ICONOS_TIPO[cf3j_tipo]" class="size-4" /> {{ cf3j_etiqueta }}
            </button>
        </div>
    </CampoFormulario>

    <div class="grid sm:grid-cols-2 gap-x-4">
        <CampoFormulario v-if="cf3j_esOtro" etiqueta="Documento" :error="form.errors.tipo_documento">
            <div class="join">
                <button
                    v-for="(cf3j_etiqueta, cf3j_documento) in tiposDocumento"
                    :key="cf3j_documento"
                    type="button"
                    class="btn join-item"
                    :class="form.tipo_documento === cf3j_documento ? 'btn-primary' : 'btn-outline'"
                    @click="elegirDocumento(cf3j_documento)"
                >
                    {{ cf3j_etiqueta }}
                </button>
            </div>
        </CampoFormulario>

        <CampoFormulario
            :etiqueta="form.tipo_documento ? tiposDocumento[form.tipo_documento] : 'CI o NIT'"
            :error="form.errors.nit_ci"
            :ayuda="!form.tipo_documento ? 'Elija primero el tipo de entidad' : (cf3j_esNit ? 'Solo números, de 8 a 15 dígitos' : AYUDA_CI)"
        >
            <input
                v-model="form.nit_ci"
                class="input w-full font-mono"
                :class="{ 'input-error': form.errors.nit_ci }"
                :maxlength="cf3j_esNit ? 15 : MAX_CI"
                :inputmode="cf3j_esNit ? 'numeric' : 'text'"
                :disabled="!form.tipo_documento"
                required
                @input="limpiarNitCi"
            />
        </CampoFormulario>
    </div>

    <CampoFormulario
        :etiqueta="cf3j_esPersona ? 'Nombre completo' : 'Razón social'"
        :error="form.errors.razon_social"
        :ayuda="`${cf3j_esPersona ? 'Solo letras y espacios' : 'Letras, números y . , - ( ) &quot; / &'} · ${form.razon_social.length}/${cf3j_maxNombre}`"
    >
        <!-- Con teclas muertas (´ + a) se filtra al terminar de componer la letra, no a mitad -->
        <input
            v-model="form.razon_social"
            class="input w-full"
            :class="{ 'input-error': form.errors.razon_social }"
            :maxlength="cf3j_maxNombre"
            required
            :placeholder="cf3j_esPersona ? 'Ej.: JUAN PÉREZ MAMANI' : 'Ej.: DISTRIBUIDORA ORURO S.R.L.'"
            @input="!$event.isComposing && limpiarRazonSocial()"
        />
    </CampoFormulario>
</template>
