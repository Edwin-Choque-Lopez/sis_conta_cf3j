<!-- [EJEMPLO] Campos del formulario de cuenta, compartido por Create.vue y Edit.vue -->
<script setup>
defineProps({
    form: { type: Object, required: true },
    padres: { type: Array, default: () => [] },
});

const tipos = [
    { valor: 'activo', texto: 'Activo' },
    { valor: 'pasivo', texto: 'Pasivo' },
    { valor: 'patrimonio', texto: 'Patrimonio' },
    { valor: 'ingreso', texto: 'Ingreso' },
    { valor: 'egreso', texto: 'Egreso' },
];
</script>

<template>
    <div class="grid md:grid-cols-2 gap-x-4">
        <fieldset class="fieldset">
            <legend class="fieldset-legend">Código</legend>
            <input v-model="form.codigo" class="input w-full" :class="{ 'input-error': form.errors.codigo }" placeholder="1.1.01" />
            <p v-if="form.errors.codigo" class="label text-error">{{ form.errors.codigo }}</p>
        </fieldset>

        <fieldset class="fieldset">
            <legend class="fieldset-legend">Nombre</legend>
            <input v-model="form.nombre" class="input w-full" :class="{ 'input-error': form.errors.nombre }" />
            <p v-if="form.errors.nombre" class="label text-error">{{ form.errors.nombre }}</p>
        </fieldset>

        <fieldset class="fieldset">
            <legend class="fieldset-legend">Tipo</legend>
            <select v-model="form.tipo" class="select w-full" :class="{ 'select-error': form.errors.tipo }">
                <option disabled value="">Seleccione...</option>
                <option v-for="t in tipos" :key="t.valor" :value="t.valor">{{ t.texto }}</option>
            </select>
            <p v-if="form.errors.tipo" class="label text-error">{{ form.errors.tipo }}</p>
        </fieldset>

        <fieldset class="fieldset">
            <legend class="fieldset-legend">Nivel</legend>
            <input v-model.number="form.nivel" type="number" min="1" max="9" class="input w-full" :class="{ 'input-error': form.errors.nivel }" />
            <p v-if="form.errors.nivel" class="label text-error">{{ form.errors.nivel }}</p>
        </fieldset>

        <fieldset class="fieldset">
            <legend class="fieldset-legend">Cuenta padre</legend>
            <select v-model="form.cuenta_padre_id" class="select w-full" :class="{ 'select-error': form.errors.cuenta_padre_id }">
                <option :value="null">— Ninguna (cuenta raíz) —</option>
                <option v-for="p in padres" :key="p.id" :value="p.id">{{ p.codigo }} - {{ p.nombre }}</option>
            </select>
            <p v-if="form.errors.cuenta_padre_id" class="label text-error">{{ form.errors.cuenta_padre_id }}</p>
        </fieldset>

        <fieldset class="fieldset">
            <legend class="fieldset-legend">Opciones</legend>
            <label class="label gap-2 cursor-pointer">
                <input v-model="form.es_de_movimiento" type="checkbox" class="toggle toggle-primary" />
                Es cuenta de movimiento (recibe asientos)
            </label>
        </fieldset>
    </div>
</template>
