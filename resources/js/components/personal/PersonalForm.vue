<script setup>
// Campos del personal, compartido por Create.vue y Edit.vue (el backend vuelve a validar todo)
import { IdCard } from 'lucide-vue-next';
import CampoFormulario from '@/components/ui/CampoFormulario.vue';
import { AYUDA_CI, MAX_CI, limpiarCi } from '@/utils/documentos';

const cf3j_props = defineProps({
    form: { type: Object, required: true },
});

// Quita todo lo que no sea letra o espacio mientras se escribe
const soloLetras = (cf3j_campo) => {
    cf3j_props.form[cf3j_campo] = cf3j_props.form[cf3j_campo].replace(/[^\p{L}\s]/gu, '').replace(/\s{2,}/g, ' ');
};
</script>

<template>
    <div class="grid sm:grid-cols-2 gap-x-4">
        <CampoFormulario etiqueta="CI" :error="form.errors.ci" :ayuda="AYUDA_CI">
            <label class="input w-full" :class="{ 'input-error': form.errors.ci }">
                <IdCard class="size-4 opacity-60" />
                <input v-model="form.ci" :maxlength="MAX_CI" required autofocus @input="form.ci = limpiarCi(form.ci)" />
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
