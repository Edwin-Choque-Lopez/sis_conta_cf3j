<script setup>
// Nombre del rol y casillas de permisos agrupadas por módulo, compartido por Create.vue y Edit.vue
import { computed } from 'vue';
import CampoFormulario from '@/components/ui/CampoFormulario.vue';

const props = defineProps({
    form: { type: Object, required: true }, // { name, permisos: [] }
    modulos: { type: Array, required: true }, // [{ modulo, titulo, permisos: [{ nombre, accion }] }]
});

const total = computed(() => props.modulos.reduce((suma, m) => suma + m.permisos.length, 0));

const marcadosDe = (modulo) => modulo.permisos.filter((p) => props.form.permisos.includes(p.nombre)).length;
const todosMarcados = (modulo) => marcadosDe(modulo) === modulo.permisos.length;
const algunoMarcado = (modulo) => marcadosDe(modulo) > 0 && !todosMarcados(modulo);

// Marca o desmarca todos los permisos de un módulo
const alternarModulo = (modulo) => {
    const nombres = modulo.permisos.map((p) => p.nombre);
    props.form.permisos = todosMarcados(modulo)
        ? props.form.permisos.filter((p) => !nombres.includes(p))
        : [...new Set([...props.form.permisos, ...nombres])];
};

const marcarTodo = () => (props.form.permisos = props.modulos.flatMap((m) => m.permisos.map((p) => p.nombre)));
const desmarcarTodo = () => (props.form.permisos = []);

// Solo letras y espacios, en mayúsculas
const limpiarNombre = () => {
    props.form.name = props.form.name.toUpperCase().replace(/[^\p{L}\s]/gu, '').replace(/\s{2,}/g, ' ');
};
</script>

<template>
    <CampoFormulario etiqueta="Nombre del rol" :error="form.errors.name" ayuda="Solo letras y espacios (máximo 50)">
        <input
            v-model="form.name"
            class="input w-full max-w-md"
            :class="{ 'input-error': form.errors.name }"
            maxlength="50"
            required
            autofocus
            placeholder="Ej.: AUXILIAR CONTABLE"
            @input="limpiarNombre"
        />
    </CampoFormulario>

    <div class="flex flex-wrap items-center justify-between gap-2 mt-4">
        <h3 class="font-semibold">
            Permisos
            <span class="badge badge-ghost badge-sm ms-1">{{ form.permisos.length }} de {{ total }}</span>
        </h3>
        <div class="flex gap-2">
            <button type="button" class="btn btn-ghost btn-sm" @click="marcarTodo">Marcar todos</button>
            <button type="button" class="btn btn-ghost btn-sm" @click="desmarcarTodo">Quitar todos</button>
        </div>
    </div>
    <p v-if="form.errors.permisos" class="text-error text-sm">{{ form.errors.permisos }}</p>

    <div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-3 mt-2">
        <div v-for="modulo in modulos" :key="modulo.modulo" class="rounded-box border border-base-300 p-3">
            <label class="flex items-center gap-2 font-medium cursor-pointer">
                <input
                    type="checkbox"
                    class="checkbox checkbox-sm checkbox-primary"
                    :checked="todosMarcados(modulo)"
                    :indeterminate="algunoMarcado(modulo)"
                    @change="alternarModulo(modulo)"
                />
                <span class="flex-1">{{ modulo.titulo }}</span>
                <span class="text-xs text-base-content/60">{{ marcadosDe(modulo) }}/{{ modulo.permisos.length }}</span>
            </label>

            <div class="mt-2 ms-6 flex flex-col gap-1">
                <label v-for="permiso in modulo.permisos" :key="permiso.nombre" class="flex items-center gap-2 cursor-pointer text-sm">
                    <input v-model="form.permisos" type="checkbox" class="checkbox checkbox-xs" :value="permiso.nombre" />
                    <span>{{ permiso.accion }}</span>
                </label>
            </div>
        </div>
    </div>
</template>
