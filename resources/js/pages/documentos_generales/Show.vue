<script setup>
// Ficha de un documento general con todos sus datos y su PDF (DocumentoGeneralController@show)
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ArrowLeft, Download, FileText, Pencil, Trash2 } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import { usePermission } from '@/composables/usePermission';
import { useEliminarDocumento } from '@/composables/useEliminarDocumento';

const cf3j_props = defineProps({
    documento: { type: Object, required: true },
    tipos: { type: Object, required: true },
});

const { can } = usePermission();
const { eliminar } = useEliminarDocumento();

// Datos con valor, con la etiqueta que les da el tipo
const cf3j_datos = computed(() => {
    const cf3j_tipo = cf3j_props.tipos[cf3j_props.documento.tipo] ?? {};

    return [
        ['Tipo de documento', cf3j_tipo.nombre ?? cf3j_props.documento.tipo],
        [cf3j_tipo.numero?.etiqueta ?? 'Número', cf3j_props.documento.numero],
        [cf3j_tipo.fecha_documento?.etiqueta ?? 'Fecha', cf3j_props.documento.fecha_documento],
        [cf3j_tipo.relacionado?.etiqueta ?? 'Persona o empresa', cf3j_props.documento.relacionado],
        ['Descripción', cf3j_props.documento.descripcion],
        ...cf3j_props.documento.datos_adicionales.map((cf3j_fila) => [cf3j_fila.dato, cf3j_fila.valor]),
        ['Subido por', `${cf3j_props.documento.subido_por}, el ${cf3j_props.documento.subido_en}`],
    ].filter(([, cf3j_valor]) => cf3j_valor);
});
</script>

<template>
    <AppLayout :titulo="documento.titulo" :subtitulo="tipos[documento.tipo]?.nombre">
        <template #acciones>
            <Link :href="route('documentos_generales.index')" class="btn btn-ghost"><ArrowLeft class="size-4" /> Volver</Link>
            <a :href="route('documentos_generales.ver', documento.id)" target="_blank" class="btn btn-primary"><FileText class="size-4" /> Ver PDF</a>
            <a v-if="can('documentos_generales.descargar')" :href="route('documentos_generales.descargar', documento.id)" class="btn">
                <Download class="size-4" /> Descargar
            </a>
            <Link v-if="documento.administrable && can('documentos_generales.editar')" :href="route('documentos_generales.edit', documento.id)" class="btn">
                <Pencil class="size-4" /> Editar
            </Link>
            <button v-if="documento.administrable && can('documentos_generales.eliminar')" type="button" class="btn btn-error btn-outline" @click="eliminar(documento)">
                <Trash2 class="size-4" /> Eliminar
            </button>
        </template>

        <div class="card bg-base-100 border border-base-300 max-w-3xl">
            <dl class="card-body grid sm:grid-cols-2 gap-4">
                <div v-for="([cf3j_etiqueta, cf3j_valor], cf3j_indice) in cf3j_datos" :key="cf3j_indice">
                    <dt class="text-sm text-base-content/60">{{ cf3j_etiqueta }}</dt>
                    <dd class="font-medium break-words">{{ cf3j_valor }}</dd>
                </div>
            </dl>
        </div>
    </AppLayout>
</template>
