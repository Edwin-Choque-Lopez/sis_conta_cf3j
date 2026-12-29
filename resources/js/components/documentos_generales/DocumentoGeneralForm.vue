<script setup>
// Campos de un documento general (Create y Edit): las etiquetas y lo obligatorio salen de DocumentoGeneral::TIPOS (prop tipos)
import { computed, ref, watch } from 'vue';
import CampoFormulario from '@/components/ui/CampoFormulario.vue';

const cf3j_props = defineProps({
    form: { type: Object, required: true },
    tipos: { type: Object, required: true }, // { CONTRATO: { nombre, codigo, referencia, razon_social } }
    maximos: { type: Object, required: true }, // largo máximo de cada campo
    maxMb: { type: Number, default: 10 },
    editando: { type: Boolean, default: false },
});

const cf3j_tipo = computed(() => cf3j_props.tipos[cf3j_props.form.tipo] ?? null);
const cf3j_errorLocal = ref('');
const cf3j_errorArchivo = computed(() => cf3j_errorLocal.value || cf3j_props.form.errors.archivo);

// Al cambiar el tipo cambia lo obligatorio: los errores anteriores ya no valen
watch(
    () => cf3j_props.form.tipo,
    () => cf3j_props.form.clearErrors(),
);

// El código solo admite letras, números, guiones y barras (ayuda: el servidor vuelve a validar)
const filtrarCodigo = (cf3j_evento) => {
    const cf3j_limpio = cf3j_evento.target.value.toUpperCase().replace(/[^A-ZÑ0-9/-]/g, '').slice(0, cf3j_props.maximos.codigo);
    cf3j_evento.target.value = cf3j_limpio;
    cf3j_props.form.codigo = cf3j_limpio;
};

// Revisa el archivo elegido antes de enviarlo (solo ayuda)
const elegirArchivo = (cf3j_evento) => {
    const cf3j_archivo = cf3j_evento.target.files[0] ?? null;
    cf3j_props.form.clearErrors('archivo');
    cf3j_errorLocal.value = '';

    if (cf3j_archivo && !cf3j_archivo.name.toLowerCase().endsWith('.pdf')) {
        cf3j_errorLocal.value = 'El documento debe ser un archivo PDF.';
    } else if (cf3j_archivo && cf3j_archivo.size > cf3j_props.maxMb * 1024 * 1024) {
        cf3j_errorLocal.value = `El PDF no puede pesar más de ${cf3j_props.maxMb} MB.`;
    }

    // Se vacía el campo para que el navegador no muestre un archivo que no se enviará
    if (cf3j_errorLocal.value) cf3j_evento.target.value = '';
    cf3j_props.form.archivo = cf3j_errorLocal.value ? null : cf3j_archivo;
};
</script>

<template>
    <CampoFormulario etiqueta="Tipo de documento" :error="form.errors.tipo">
        <select v-model="form.tipo" class="select w-full" :class="{ 'select-error': form.errors.tipo }" required>
            <option value="" disabled>Elija el tipo de documento</option>
            <option v-for="(cf3j_opcion, cf3j_clave) in tipos" :key="cf3j_clave" :value="cf3j_clave">{{ cf3j_opcion.nombre }}</option>
        </select>
    </CampoFormulario>

    <template v-if="cf3j_tipo">
        <CampoFormulario v-if="cf3j_tipo.codigo" :etiqueta="cf3j_tipo.codigo.etiqueta" :opcional="!cf3j_tipo.codigo.obligatorio" :error="form.errors.codigo" :ayuda="`Letras, números, guiones y barras, hasta ${maximos.codigo}. Ej.: ST-SOL-07/2025`">
            <input
                :value="form.codigo"
                @input="filtrarCodigo"
                type="text"
                :maxlength="maximos.codigo"
                class="input w-full uppercase"
                :class="{ 'input-error': form.errors.codigo }"
                :required="cf3j_tipo.codigo.obligatorio"
            />
        </CampoFormulario>

        <CampoFormulario v-if="cf3j_tipo.referencia" :etiqueta="cf3j_tipo.referencia.etiqueta" :opcional="!cf3j_tipo.referencia.obligatorio" :error="form.errors.referencia" ayuda="De qué trata el documento">
            <input
                v-model="form.referencia"
                type="text"
                :maxlength="maximos.referencia"
                class="input w-full"
                :class="{ 'input-error': form.errors.referencia }"
                :required="cf3j_tipo.referencia.obligatorio"
            />
        </CampoFormulario>

        <CampoFormulario v-if="cf3j_tipo.razon_social" :etiqueta="cf3j_tipo.razon_social.etiqueta" :opcional="!cf3j_tipo.razon_social.obligatorio" :error="form.errors.razon_social" ayuda="Nombre de la persona o empresa">
            <input
                v-model="form.razon_social"
                type="text"
                :maxlength="maximos.razon_social"
                class="input w-full uppercase"
                :class="{ 'input-error': form.errors.razon_social }"
                :required="cf3j_tipo.razon_social.obligatorio"
            />
        </CampoFormulario>

        <CampoFormulario
            :etiqueta="editando ? 'Cambiar el PDF' : 'Archivo'"
            :opcional="editando"
            :error="cf3j_errorArchivo"
            :ayuda="editando ? `Solo si desea cambiarlo: el PDF actual se borrará. Hasta ${maxMb} MB` : `Solo PDF, hasta ${maxMb} MB`"
        >
            <input
                type="file"
                accept="application/pdf,.pdf"
                class="file-input w-full"
                :class="{ 'file-input-error': cf3j_errorArchivo }"
                :required="!editando"
                @change="elegirArchivo"
            />
        </CampoFormulario>

        <progress v-if="form.progress" class="progress progress-primary w-full mt-2" :value="form.progress.percentage" max="100"></progress>
    </template>
</template>
