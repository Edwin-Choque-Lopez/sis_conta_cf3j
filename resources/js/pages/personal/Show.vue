<script setup>
// Ficha de solo lectura de un personal (PersonalController@show) con los datos de su usuario, si tiene
import { Link, router } from '@inertiajs/vue3';
import { ArrowLeft, IdCard, Pencil, Power, PowerOff, UserPlus, Users } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import { usePermission } from '@/composables/usePermission';
import { useConfirmacion } from '@/composables/useConfirmacion';

const cf3j_props = defineProps({
    personal: { type: Object, required: true },
    usuario: { type: Object, default: null }, // null: todavía no tiene cuenta de acceso
    administrable: { type: Boolean, required: true }, // false: su usuario tiene más permisos que usted
    esPropio: { type: Boolean, default: false }, // es el personal del usuario actual
    protegido: { type: Boolean, default: false }, // es el personal del súper administrador: no se desactiva
});

const { can } = usePermission();
const { confirmar } = useConfirmacion();

// Activa o desactiva al personal previa confirmación
const cambiarEstado = async () => {
    const cf3j_desactivar = cf3j_props.personal.estado;
    const cf3j_confirmado = await confirmar({
        titulo: cf3j_desactivar ? 'Desactivar personal' : 'Activar personal',
        mensaje: cf3j_desactivar
            ? `${cf3j_props.personal.nombre_completo} quedará inactivo${cf3j_props.usuario ? ' y su usuario no podrá iniciar sesión' : ''}.`
            : `${cf3j_props.personal.nombre_completo} volverá a estar activo.`,
        textoBoton: cf3j_desactivar ? 'Desactivar' : 'Activar',
        tipo: cf3j_desactivar ? 'warning' : 'success',
    });

    if (cf3j_confirmado) {
        router.patch(route('personal.estado', cf3j_props.personal.id), { estado: !cf3j_desactivar }, { preserveScroll: true });
    }
};
</script>

<template>
    <AppLayout :titulo="personal.nombre_completo" :subtitulo="personal.cargo">
        <template #acciones>
            <Link :href="route('personal.index')" class="btn btn-ghost"><ArrowLeft class="size-4" /> Volver</Link>
            <Link v-if="administrable && can('personal.editar')" :href="route('personal.edit', personal.id)" class="btn btn-primary">
                <Pencil class="size-4" /> Editar
            </Link>
            <button
                v-if="administrable && can('personal.desactivar') && !((esPropio || protegido) && personal.estado)"
                type="button"
                class="btn"
                :class="personal.estado ? 'btn-warning btn-outline' : 'btn-success btn-outline'"
                @click="cambiarEstado"
            >
                <PowerOff v-if="personal.estado" class="size-4" />
                <Power v-else class="size-4" />
                {{ personal.estado ? 'Desactivar' : 'Activar' }}
            </button>
        </template>

        <div class="grid lg:grid-cols-2 gap-4">
            <div class="card bg-base-100 border border-base-300">
                <div class="card-body">
                    <div class="flex items-center gap-3">
                        <div class="rounded-box bg-primary/10 text-primary p-3">
                            <IdCard class="size-6" />
                        </div>
                        <h2 class="card-title flex-1">Datos del personal</h2>
                        <span class="badge badge-sm" :class="personal.estado ? 'badge-success badge-soft' : 'badge-ghost'">
                            {{ personal.estado ? 'Activo' : 'Inactivo' }}
                        </span>
                    </div>

                    <dl class="mt-4 space-y-3">
                        <div>
                            <dt class="text-sm text-base-content/60">CI</dt>
                            <dd class="font-mono font-medium">{{ personal.ci }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm text-base-content/60">Nombres</dt>
                            <dd class="font-medium">{{ personal.nombres }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm text-base-content/60">Apellidos</dt>
                            <dd class="font-medium">{{ personal.apellidos }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm text-base-content/60">Cargo</dt>
                            <dd>{{ personal.cargo }}</dd>
                        </div>
                    </dl>

                    <p v-if="protegido" class="mt-4 text-sm text-base-content/60">
                        Es el personal del SUPER ADMINISTRADOR: no se puede desactivar.
                    </p>
                    <p v-if="!administrable" class="mt-4 text-sm text-base-content/60">
                        Su usuario tiene más permisos que usted: puede ver sus datos, pero no modificarlos.
                    </p>
                </div>
            </div>

            <div class="card bg-base-100 border border-base-300">
                <div class="card-body">
                    <div class="flex items-center gap-3">
                        <div class="rounded-box bg-primary/10 text-primary p-3">
                            <Users class="size-6" />
                        </div>
                        <h2 class="card-title flex-1">Usuario del sistema</h2>
                        <span v-if="usuario" class="badge badge-sm" :class="usuario.estado ? 'badge-success badge-soft' : 'badge-ghost'">
                            {{ usuario.estado ? 'Activo' : 'Inactivo' }}
                        </span>
                    </div>

                    <template v-if="usuario">
                        <dl class="mt-4 space-y-3">
                            <div>
                                <dt class="text-sm text-base-content/60">Correo</dt>
                                <dd class="font-medium">{{ usuario.email }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm text-base-content/60">Rol</dt>
                                <dd>
                                    <span v-if="usuario.rol" class="badge badge-primary badge-soft">{{ usuario.rol }}</span>
                                    <span v-else class="text-base-content/50">Sin rol</span>
                                </dd>
                            </div>
                        </dl>
                        <p v-if="!personal.estado" class="mt-3 text-sm text-warning">Esta persona está inactiva: su usuario no puede iniciar sesión.</p>
                        <div v-if="can('usuarios.ver')" class="card-actions mt-4">
                            <Link :href="route('usuarios.show', usuario.id)" class="btn btn-outline btn-sm">Ver usuario</Link>
                        </div>
                    </template>

                    <template v-else>
                        <p class="mt-4 text-base-content/60">Esta persona todavía no tiene una cuenta para ingresar al sistema.</p>
                        <div v-if="personal.estado && can('usuarios.crear')" class="card-actions mt-4">
                            <Link :href="route('usuarios.create', { personal: personal.id })" class="btn btn-outline btn-sm">
                                <UserPlus class="size-4" /> Crear usuario
                            </Link>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
