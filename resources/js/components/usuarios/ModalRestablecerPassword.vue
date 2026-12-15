<script setup>
// Modal para que el administrador asigne una nueva contraseña (se escribe dos veces)
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { KeyRound } from 'lucide-vue-next';
import CampoFormulario from '@/components/ui/CampoFormulario.vue';
import CampoPassword from '@/components/ui/CampoPassword.vue';

const cf3j_props = defineProps({
    usuario: { type: Object, default: null }, // null: modal cerrado
});

const cf3j_emitir = defineEmits(['cerrar']);

const cf3j_form = useForm({
    password: '',
    password_confirmation: '',
});

const cf3j_noCoinciden = computed(() => cf3j_form.password_confirmation !== '' && cf3j_form.password !== cf3j_form.password_confirmation);

// Cada vez que se abre, el formulario empieza vacío
watch(
    () => cf3j_props.usuario,
    () => {
        cf3j_form.reset();
        cf3j_form.clearErrors();
    },
);

const guardar = () => {
    cf3j_form.patch(route('usuarios.password', cf3j_props.usuario.id), {
        preserveScroll: true,
        onSuccess: () => cf3j_emitir('cerrar'),
        onError: () => cf3j_form.reset(),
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

            <CampoFormulario etiqueta="Nueva contraseña" :error="cf3j_form.errors.password" ayuda="Mínimo 8 caracteres, con letras y números">
                <CampoPassword v-model="cf3j_form.password" :error="cf3j_form.errors.password" requerido />
            </CampoFormulario>

            <CampoFormulario etiqueta="Repetir contraseña" :error="cf3j_noCoinciden ? 'Las contraseñas no coinciden.' : ''">
                <CampoPassword v-model="cf3j_form.password_confirmation" :error="cf3j_noCoinciden" requerido />
            </CampoFormulario>

            <div class="modal-action">
                <button type="button" class="btn btn-ghost" @click="cf3j_emitir('cerrar')">Cancelar</button>
                <button class="btn btn-primary" :disabled="cf3j_form.processing || cf3j_noCoinciden">
                    <span v-if="cf3j_form.processing" class="loading loading-spinner loading-sm"></span>
                    Guardar contraseña
                </button>
            </div>
        </form>
        <div class="modal-backdrop" @click="cf3j_emitir('cerrar')"></div>
    </dialog>
</template>
