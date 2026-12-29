<script setup>
// Campos de un documento general (Create y Edit): las etiquetas y lo obligatorio salen de DocumentoGeneral::TIPOS (prop tipos)
import { computed, ref, watch } from 'vue';
import { Plus, Trash2 } from 'lucide-vue-next';
import CampoFormulario from '@/components/ui/CampoFormulario.vue';

const cf3j_props = defineProps({
    form: { type: Object, required: true },
    tipos: { type: Object, required: true }, // { CONTRATO: { nombre, numero, fecha_documento, relacionado, sugeridos } }
    maxDatos: { type: Number, default: 10 },
    maxMb: { type: Number, default: 10 },
    editando: { type: Boolean, default: false },
});

const cf3j_tipo = computed(() => cf3j_props.tipos[cf3j_props.form.tipo] ?? null);
const cf3j_errorLocal = ref('');
const cf3j_errorArchivo = computed(() => cf3j_errorLocal.value || cf3j_props.form.errors.archivo);

// Al cambiar el tipo se ofrecen sus datos sugeridos y se quitan los que quedaron sin valor
watch(
    () => cf3j_props.form.tipo,
    () => {
        const cf3j_conValor = cf3j_props.form.datos_adicionales.filter((cf3j_fila) => cf3j_fila.valor);
        const cf3j_nuevos = (cf3j_tipo.value?.sugeridos ?? [])
            .filter((cf3j_dato) => !cf3j_conValor.some((cf3j_fila) => cf3j_fila.dato === cf3j_dato))
            .map((cf3j_dato) => ({ dato: cf3j_dato, valor: '' }));
        cf3j_props.form.datos_adicionales = [...cf3j_conValor, ...cf3j_nuevos].slice(0, cf3j_props.maxDatos);
        cf3j_props.form.clearErrors();
    },
);

const agregarDato = () => cf3j_props.form.datos_adicionales.push({ dato: '', valor: '' });

// Los errores llegan por posición: al quitar una fila dejarían de coincidir
const quitarDato = (cf3j_indice) => {
    cf3j_props.form.datos_adicionales.splice(cf3j_indice, 1);
    limpiarErroresDatos();
};

const limpiarErroresDatos = () => {
    const cf3j_claves = Object.keys(cf3j_props.form.errors).filter((cf3j_clave) => cf3j_clave.startsWith('datos_adicionales'));
    if (cf3j_claves.length) cf3j_props.form.clearErrors(...cf3j_claves);
};

// El servidor descarta las filas sin valor, así que sus posiciones cuentan solo las que lo tienen
const errorDato = (cf3j_indice, cf3j_campo) => {
    if (!cf3j_props.form.datos_adicionales[cf3j_indice].valor?.trim()) return '';
    const cf3j_posicion = cf3j_props.form.datos_adicionales.slice(0, cf3j_indice).filter((cf3j_fila) => cf3j_fila.valor?.trim()).length;
    return cf3j_props.form.errors[`datos_adicionales.${cf3j_posicion}.${cf3j_campo}`] ?? '';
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
        <CampoFormulario etiqueta="Título" :error="form.errors.titulo">
            <input v-model="form.titulo" type="text" maxlength="150" class="input w-full" :class="{ 'input-error': form.errors.titulo }" required />
        </CampoFormulario>

        <div class="grid sm:grid-cols-2 gap-x-4">
            <CampoFormulario v-if="cf3j_tipo.numero" :etiqueta="cf3j_tipo.numero.etiqueta" :opcional="!cf3j_tipo.numero.obligatorio" :error="form.errors.numero">
                <input
                    v-model="form.numero"
                    type="text"
                    maxlength="50"
                    class="input w-full uppercase"
                    :class="{ 'input-error': form.errors.numero }"
                    :required="cf3j_tipo.numero.obligatorio"
                />
            </CampoFormulario>

            <CampoFormulario
                v-if="cf3j_tipo.fecha_documento"
                :etiqueta="cf3j_tipo.fecha_documento.etiqueta"
                :opcional="!cf3j_tipo.fecha_documento.obligatorio"
                :error="form.errors.fecha_documento"
                ayuda="La que figura en el documento"
            >
                <input
                    v-model="form.fecha_documento"
                    type="date"
                    class="input w-full"
                    :class="{ 'input-error': form.errors.fecha_documento }"
                    :required="cf3j_tipo.fecha_documento.obligatorio"
                />
            </CampoFormulario>
        </div>

        <CampoFormulario
            v-if="cf3j_tipo.relacionado"
            :etiqueta="cf3j_tipo.relacionado.etiqueta"
            :opcional="!cf3j_tipo.relacionado.obligatorio"
            :error="form.errors.relacionado"
            ayuda="Nombre de la persona o empresa"
        >
            <input
                v-model="form.relacionado"
                type="text"
                maxlength="150"
                class="input w-full"
                :class="{ 'input-error': form.errors.relacionado }"
                :required="cf3j_tipo.relacionado.obligatorio"
            />
        </CampoFormulario>

        <CampoFormulario etiqueta="Descripción" opcional :error="form.errors.descripcion">
            <textarea v-model="form.descripcion" rows="2" maxlength="300" class="textarea w-full" :class="{ 'textarea-error': form.errors.descripcion }"></textarea>
        </CampoFormulario>

        <CampoFormulario
            etiqueta="Datos adicionales"
            opcional
            :error="form.errors.datos_adicionales"
            ayuda="También sirven para buscar el documento. Los que queden sin valor no se guardan."
        >
            <div v-for="(cf3j_fila, cf3j_indice) in form.datos_adicionales" :key="cf3j_indice" class="flex items-start gap-2 mb-2">
                <div class="w-2/5">
                    <input
                        v-model="cf3j_fila.dato"
                        type="text"
                        maxlength="40"
                        placeholder="Dato (ej.: Versión)"
                        aria-label="Nombre del dato"
                        class="input w-full"
                        :class="{ 'input-error': errorDato(cf3j_indice, 'dato') }"
                    />
                    <p v-if="errorDato(cf3j_indice, 'dato')" class="label text-error whitespace-normal">{{ errorDato(cf3j_indice, 'dato') }}</p>
                </div>
                <div class="flex-1">
                    <input
                        v-model="cf3j_fila.valor"
                        type="text"
                        maxlength="150"
                        placeholder="Valor"
                        :aria-label="`Valor de ${cf3j_fila.dato || 'este dato'}`"
                        class="input w-full"
                        :class="{ 'input-error': errorDato(cf3j_indice, 'valor') }"
                    />
                    <p v-if="errorDato(cf3j_indice, 'valor')" class="label text-error whitespace-normal">{{ errorDato(cf3j_indice, 'valor') }}</p>
                </div>
                <button type="button" class="btn btn-ghost btn-square text-error" title="Quitar" @click="quitarDato(cf3j_indice)">
                    <Trash2 class="size-4" />
                </button>
            </div>
            <button v-if="form.datos_adicionales.length < maxDatos" type="button" class="btn btn-sm w-fit" @click="agregarDato">
                <Plus class="size-4" /> Agregar dato
            </button>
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
