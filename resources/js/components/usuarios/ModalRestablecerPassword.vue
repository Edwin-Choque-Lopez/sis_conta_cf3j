<script setup>
// Modal para que el administrador asigne una nueva contraseña (se escribe dos veces)
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { KeyRound } from 'lucide-vue-next';
import CampoFormulario from '@/components/ui/CampoFormulario.vue';
import CampoPassword from '@/components/ui/CampoPassword.vue';

const props = defineProps({
    usuario: { type: Object, default: null }, // null: modal cerrado
});

const emit = defineEmits(['cerrar']);

const form = useForm({
    password: '',
    password_confirmation: '',
});

const noCoinciden = computed(() => form.password_confirmation !== '' && form.password !== form.password_confirmation);

// Cada vez que se abre, el formulario empieza vacío
watch(
    () => props.usuario,
    () => {
        form.reset();
        form.clearErrors();
    },
);

const guardar = () => {
    form.patch(route('usuarios.password', props.usuario.id), {
        preserveScroll: true,
        onSuccess: () => emit('cerrar'),
        onError: () => form.reset(),
    });
};
</script>

<template>
    <dialog class="modal" :class="{ 'modal-open': usuario }">
        <form v-if="usuario" class="modal-box" @submit.prevent="guardar">
            <h3 class="flex items-center gap-2 text-lg font-semibold">
                <KeyRound class="size-5" /> Restablecer contraseña
            </h3>
            <p class="text-sm text-base-content/60 mt-1">{{ usuario.email }}</p>

            <CampoFormulario etiqueta="Nueva contraseña" :error="form.errors.password" ayuda="Mínimo 8 caracteres, con letras y números">
                <CampoPassword v-model="form.password" :error="form.errors.password" requerido />
            </CampoFormulario>

            <CampoFormulario etiqueta="Repetir contraseña" :error="noCoinciden ? 'Las contraseñas no coinciden.' : ''">
                <CampoPassword v-model="form.password_confirmation" :error="noCoinciden" requerido />
            </CampoFormulario>

            <div class="modal-action">
                <button type="button" class="btn btn-ghost" @click="emit('cerrar')">Cancelar</button>
                <button class="btn btn-primary" :disabled="form.processing || noCoinciden">
                    <span v-if="form.processing" class="loading loading-spinner loading-sm"></span>
                    Guardar contraseña
                </button>
            </div>
        </form>
        <div class="modal-backdrop" @click="emit('cerrar')"></div>
    </dialog>
</template>
