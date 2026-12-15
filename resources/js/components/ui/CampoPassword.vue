<script setup>
// Input de contraseña con botón para mostrarla u ocultarla; uso: <CampoPassword v-model="form.password" :error="form.errors.password" />
import { ref } from 'vue';
import { Eye, EyeOff, Lock } from 'lucide-vue-next';

const cf3j_modelo = defineModel({ type: String, default: '' });

defineProps({
    error: { type: [String, Boolean], default: '' },
    autocomplete: { type: String, default: 'new-password' },
    placeholder: { type: String, default: '' },
    requerido: { type: Boolean, default: false },
    maxlength: { type: [Number, String], default: 72 },
});

// true: se ve el texto escrito
const cf3j_visible = ref(false);
</script>

<template>
    <label class="input w-full" :class="{ 'input-error': error }">
        <Lock class="size-4 opacity-60" />
        <input
            v-model="cf3j_modelo"
            :type="cf3j_visible ? 'text' : 'password'"
            :autocomplete="autocomplete"
            :placeholder="placeholder"
            :required="requerido"
            :maxlength="maxlength"
        />
        <button
            type="button"
            class="btn btn-ghost btn-xs btn-circle -me-1"
            :title="cf3j_visible ? 'Ocultar contraseña' : 'Mostrar contraseña'"
            :aria-label="cf3j_visible ? 'Ocultar contraseña' : 'Mostrar contraseña'"
            @click="cf3j_visible = !cf3j_visible"
        >
            <EyeOff v-if="cf3j_visible" class="size-4 opacity-70" />
            <Eye v-else class="size-4 opacity-70" />
        </button>
    </label>
</template>
