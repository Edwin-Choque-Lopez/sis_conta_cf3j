<script setup>
// Nombre del rol y casillas de permisos agrupadas por módulo, compartido por Create.vue y Edit.vue
import { computed } from 'vue';
import CampoFormulario from '@/components/ui/CampoFormulario.vue';

const cf3j_props = defineProps({
    form: { type: Object, required: true }, // { name, permisos: [] }
    modulos: { type: Array, required: true }, // [{ modulo, titulo, descripcion, permisos: [{ nombre, accion }] }]
});

const cf3j_totalPermisos = computed(() => cf3j_props.modulos.reduce((cf3j_suma, cf3j_moduloPermisos) => cf3j_suma + cf3j_moduloPermisos.permisos.length, 0));

const marcadosDe = (cf3j_modulo) => cf3j_modulo.permisos.filter((cf3j_permisoItem) => cf3j_props.form.permisos.includes(cf3j_permisoItem.nombre)).length;
const todosMarcados = (cf3j_modulo) => marcadosDe(cf3j_modulo) === cf3j_modulo.permisos.length;
const algunoMarcado = (cf3j_modulo) => marcadosDe(cf3j_modulo) > 0 && !todosMarcados(cf3j_modulo);

// Marca o desmarca todos los permisos de un módulo
const alternarModulo = (cf3j_modulo) => {
    const cf3j_nombresPermisos = cf3j_modulo.permisos.map((cf3j_permisoItem) => cf3j_permisoItem.nombre);
    cf3j_props.form.permisos = todosMarcados(cf3j_modulo)
        ? cf3j_props.form.permisos.filter((cf3j_permisoItem) => !cf3j_nombresPermisos.includes(cf3j_permisoItem))
        : [...new Set([...cf3j_props.form.permisos, ...cf3j_nombresPermisos])];
};

const marcarTodo = () => (cf3j_props.form.permisos = cf3j_props.modulos.flatMap((cf3j_moduloPermisos) => cf3j_moduloPermisos.permisos.map((cf3j_permisoItem) => cf3j_permisoItem.nombre)));
const desmarcarTodo = () => (cf3j_props.form.permisos = []);

// Solo letras y espacios, en mayúsculas
const limpiarNombre = () => {
    cf3j_props.form.name = cf3j_props.form.name.toUpperCase().replace(/[^\p{L}\s]/gu, '').replace(/\s{2,}/g, ' ');
};
</script>

<template>
    <CampoFormulario etiqueta="Nombre del rol" :error="form.errors.name" ayuda="Solo letras y espacios (máximo 50)">
        <!-- Con teclas muertas (´ + a) se filtra al terminar de componer la letra, no a mitad -->
        <input
            v-model="form.name"
            class="input w-full max-w-md"
            :class="{ 'input-error': form.errors.name }"
            maxlength="50"
            required
            autofocus
            placeholder="Ej.: AUXILIAR CONTABLE"
            @input="!$event.isComposing && limpiarNombre()"
        />
    </CampoFormulario>

    <div class="flex flex-wrap items-center justify-between gap-2 mt-4">
        <h3 class="font-semibold">
            Permisos
            <span class="badge badge-ghost badge-sm ms-1">{{ form.permisos.length }} de {{ cf3j_totalPermisos }}</span>
        </h3>
        <div class="flex gap-2">
            <button type="button" class="btn btn-ghost btn-sm" @click="marcarTodo">Marcar todos</button>
            <button type="button" class="btn btn-ghost btn-sm" @click="desmarcarTodo">Quitar todos</button>
        </div>
    </div>
    <p v-if="form.errors.permisos" class="text-error text-sm">{{ form.errors.permisos }}</p>

    <div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-3 mt-2">
        <div v-for="cf3j_modulo in modulos" :key="cf3j_modulo.modulo" class="rounded-box border border-base-300 p-3">
            <label class="flex items-center gap-2 font-medium cursor-pointer">
                <input
                    type="checkbox"
                    class="checkbox checkbox-sm checkbox-primary"
                    :checked="todosMarcados(cf3j_modulo)"
                    :indeterminate="algunoMarcado(cf3j_modulo)"
                    @change="alternarModulo(cf3j_modulo)"
                />
                <span class="flex-1">
                    {{ cf3j_modulo.titulo }}
                    <span v-if="cf3j_modulo.descripcion" class="block text-xs font-normal text-base-content/60">{{ cf3j_modulo.descripcion }}</span>
                </span>
                <span class="text-xs text-base-content/60">{{ marcadosDe(cf3j_modulo) }}/{{ cf3j_modulo.permisos.length }}</span>
            </label>

            <div class="mt-2 ms-6 flex flex-col gap-1">
                <label v-for="cf3j_permiso in cf3j_modulo.permisos" :key="cf3j_permiso.nombre" class="flex items-center gap-2 cursor-pointer text-sm">
                    <input v-model="form.permisos" type="checkbox" class="checkbox checkbox-xs" :value="cf3j_permiso.nombre" />
                    <span>{{ cf3j_permiso.accion }}</span>
                </label>
            </div>
        </div>
    </div>
</template>
