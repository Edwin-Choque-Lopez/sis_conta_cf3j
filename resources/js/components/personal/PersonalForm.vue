<script setup>
// Campos del personal, compartido por Create.vue y Edit.vue (el backend vuelve a validar todo)
import { IdCard } from 'lucide-vue-next';
import CampoFormulario from '@/components/ui/CampoFormulario.vue';

const cf3j_props = defineProps({
    form: { type: Object, required: true },
});

// Quita todo lo que no sea letra o espacio mientras se escribe
const soloLetras = (cf3j_campo) => {
    cf3j_props.form[cf3j_campo] = cf3j_props.form[cf3j_campo].replace(/[^\p{L}\s]/gu, '').replace(/\s{2,}/g, ' ');
};

// CI: solo dígitos, un guion y el complemento en mayúsculas
const limpiarCi = () => {
    cf3j_props.form.ci = cf3j_props.form.ci.toUpperCase().replace(/[^0-9A-Z-]/g, '');
};
</script>

<template>
    <div class="grid sm:grid-cols-2 gap-x-4">
        <CampoFormulario etiqueta="CI" :error="form.errors.ci" ayuda="De 5 a 10 dígitos; complemento opcional (ej.: 1234567-1B)">
            <label class="input w-full" :class="{ 'input-error': form.errors.ci }">
                <IdCard class="size-4 opacity-60" />
                <input v-model="form.ci" maxlength="13" required autofocus @input="limpiarCi" />
            </label>
        </CampoFormulario>

        <CampoFormulario etiqueta="Cargo" :error="form.errors.cargo" ayuda="Solo letras y espacios">
            <!-- Con teclas muertas (´ + a) se filtra al terminar de componer la letra, no a mitad -->
            <input
                v-model="form.cargo"
                class="input w-full"
                :class="{ 'input-error': form.errors.cargo }"
                maxlength="40"
                required
                placeholder="Ej.: Auxiliar Contable"
                @input="!$event.isComposing && soloLetras('cargo')"
            />
        </CampoFormulario>

        <CampoFormulario etiqueta="Nombres" :error="form.errors.nombres" :ayuda="`Solo letras y espacios · ${form.nombres.length}/35`">
            <!-- Con teclas muertas (´ + a) se filtra al terminar de componer la letra, no a mitad -->
            <input
                v-model="form.nombres"
                class="input w-full"
                :class="{ 'input-error': form.errors.nombres }"
                maxlength="35"
                required
                @input="!$event.isComposing && soloLetras('nombres')"
            />
        </CampoFormulario>

        <CampoFormulario etiqueta="Apellidos" :error="form.errors.apellidos" :ayuda="`Solo letras y espacios · ${form.apellidos.length}/35`">
            <!-- Con teclas muertas (´ + a) se filtra al terminar de componer la letra, no a mitad -->
            <input
                v-model="form.apellidos"
                class="input w-full"
                :class="{ 'input-error': form.errors.apellidos }"
                maxlength="35"
                required
                @input="!$event.isComposing && soloLetras('apellidos')"
            />
        </CampoFormulario>
    </div>
</template>
