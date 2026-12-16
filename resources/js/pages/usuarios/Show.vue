<script setup>
// Ficha de solo lectura de un usuario (UsuarioController@show): cuenta, empleado y permisos de su rol
import { computed, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft, IdCard, KeyRound, Pencil, Power, PowerOff, ShieldCheck, Users } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import ModalRestablecerPassword from '@/components/usuarios/ModalRestablecerPassword.vue';
import { usePermission } from '@/composables/usePermission';
import { useConfirmacion } from '@/composables/useConfirmacion';

const cf3j_props = defineProps({
    usuario: { type: Object, required: true },
    administrable: { type: Boolean, required: true }, // false: tiene más permisos que usted
    protegido: { type: Boolean, default: false }, // es la cuenta del súper administrador: no se desactiva
});

const { can } = usePermission();
const { confirmar } = useConfirmacion();
const cf3j_pagina = usePage();
const cf3j_esPropio = computed(() => cf3j_pagina.props.auth.user?.id === cf3j_props.usuario.id);

// Usuario al que se le restablece la contraseña (null: modal cerrado)
const cf3j_usuarioPassword = ref(null);

// Permisos agrupados por módulo (la parte del nombre antes del punto)
const cf3j_modulos = computed(() => {
    const cf3j_grupos = new Map();
    for (const cf3j_permiso of cf3j_props.usuario.permisos) {
        const [cf3j_modulo, cf3j_accion] = cf3j_permiso.split('.');
        if (!cf3j_grupos.has(cf3j_modulo)) cf3j_grupos.set(cf3j_modulo, []);
        cf3j_grupos.get(cf3j_modulo).push(legible(cf3j_accion));
    }

    return [...cf3j_grupos].map(([cf3j_modulo, cf3j_acciones]) => ({ modulo: cf3j_modulo, titulo: legible(cf3j_modulo), acciones: cf3j_acciones }));
});

// "plan_cuentas" → "Plan cuentas" (igual que la matriz de permisos de los roles)
const legible = (cf3j_texto) => {
    const cf3j_conEspacios = cf3j_texto.replaceAll('_', ' ');
    return cf3j_conEspacios.charAt(0).toUpperCase() + cf3j_conEspacios.slice(1);
};

// Activa o desactiva la cuenta previa confirmación
const cambiarEstado = async () => {
    const cf3j_desactivar = cf3j_props.usuario.estado;
    const cf3j_confirmado = await confirmar({
        titulo: cf3j_desactivar ? 'Desactivar usuario' : 'Activar usuario',
        mensaje: cf3j_desactivar
            ? `${cf3j_props.usuario.email} ya no podrá iniciar sesión.`
            : `${cf3j_props.usuario.email} podrá volver a iniciar sesión${cf3j_props.usuario.empleado.estado ? '' : ' cuando su empleado también esté activo'}.`,
        textoBoton: cf3j_desactivar ? 'Desactivar' : 'Activar',
        tipo: cf3j_desactivar ? 'warning' : 'success',
    });

    if (cf3j_confirmado) {
        router.patch(route('usuarios.estado', cf3j_props.usuario.id), {}, { preserveScroll: true });
    }
};
</script>

<template>
    <AppLayout :titulo="usuario.email" :subtitulo="usuario.empleado.nombre">
        <template #acciones>
            <Link :href="route('usuarios.index')" class="btn btn-ghost"><ArrowLeft class="size-4" /> Volver</Link>
            <Link v-if="administrable && can('usuarios.editar')" :href="route('usuarios.edit', usuario.id)" class="btn btn-primary">
                <Pencil class="size-4" /> Editar
            </Link>
            <button
                v-if="administrable && can('usuarios.restablecer_password')"
                type="button"
                class="btn btn-outline"
                @click="cf3j_usuarioPassword = usuario"
            >
                <KeyRound class="size-4" /> Restablecer contraseña
            </button>
            <button
                v-if="administrable && can('usuarios.desactivar') && !cf3j_esPropio && !(protegido && usuario.estado)"
                type="button"
                class="btn"
                :class="usuario.estado ? 'btn-warning btn-outline' : 'btn-success btn-outline'"
                @click="cambiarEstado"
            >
                <PowerOff v-if="usuario.estado" class="size-4" />
                <Power v-else class="size-4" />
                {{ usuario.estado ? 'Desactivar' : 'Activar' }}
            </button>
        </template>

        <div class="grid lg:grid-cols-3 gap-4">
            <div class="flex flex-col gap-4">
                <div class="card bg-base-100 border border-base-300">
                    <div class="card-body">
                        <div class="flex items-center gap-3">
                            <div class="rounded-box bg-primary/10 text-primary p-3">
                                <Users class="size-6" />
                            </div>
                            <h2 class="card-title flex-1">Cuenta de acceso</h2>
                            <span class="badge badge-sm" :class="usuario.estado ? 'badge-success badge-soft' : 'badge-ghost'">
                                {{ usuario.estado ? 'Activo' : 'Inactivo' }}
                            </span>
                        </div>

                        <dl class="mt-4 space-y-3">
                            <div>
                                <dt class="text-sm text-base-content/60">Correo</dt>
                                <dd class="font-medium break-all">{{ usuario.email }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm text-base-content/60">Rol</dt>
                                <dd>
                                    <span v-if="usuario.rol" class="badge badge-primary badge-soft">{{ usuario.rol }}</span>
                                    <span v-else class="text-base-content/50">Sin rol</span>
                                </dd>
                            </div>
                        </dl>

                        <p v-if="usuario.estado && !usuario.empleado.estado" class="mt-3 text-sm text-warning">
                            Su empleado está inactivo: no puede iniciar sesión.
                        </p>
                        <p v-if="protegido" class="mt-3 text-sm text-base-content/60">
                            Es la cuenta del SUPER ADMINISTRADOR: no se puede desactivar.
                        </p>
                        <p v-if="!administrable" class="mt-3 text-sm text-base-content/60">
                            Tiene más permisos que usted: puede ver sus datos, pero no modificarlos.
                        </p>
                    </div>
                </div>

                <div class="card bg-base-100 border border-base-300">
                    <div class="card-body">
                        <div class="flex items-center gap-3">
                            <div class="rounded-box bg-primary/10 text-primary p-3">
                                <IdCard class="size-6" />
                            </div>
                            <h2 class="card-title flex-1">Empleado</h2>
                            <span class="badge badge-sm" :class="usuario.empleado.estado ? 'badge-success badge-soft' : 'badge-ghost'">
                                {{ usuario.empleado.estado ? 'Activo' : 'Inactivo' }}
                            </span>
                        </div>

                        <dl class="mt-4 space-y-3">
                            <div>
                                <dt class="text-sm text-base-content/60">Nombre completo</dt>
                                <dd class="font-medium">{{ usuario.empleado.nombre }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm text-base-content/60">CI</dt>
                                <dd class="font-mono font-medium">{{ usuario.empleado.ci }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm text-base-content/60">Cargo</dt>
                                <dd>{{ usuario.empleado.cargo }}</dd>
                            </div>
                        </dl>

                        <div v-if="can('empleados.ver')" class="card-actions mt-4">
                            <Link :href="route('empleados.show', usuario.empleado.id)" class="btn btn-outline btn-sm">Ver empleado</Link>
                        </div>
                    </div>
                </div>
            </div>

            <div class="lg:col-span-2 card bg-base-100 border border-base-300">
                <div class="card-body">
                    <div class="flex items-center gap-3">
                        <div class="rounded-box bg-primary/10 text-primary p-3">
                            <ShieldCheck class="size-6" />
                        </div>
                        <h2 class="card-title flex-1">Permisos</h2>
                        <span v-if="!usuario.esSuperAdministrador" class="badge badge-ghost badge-sm">{{ usuario.permisos.length }}</span>
                    </div>

                    <p v-if="usuario.esSuperAdministrador" class="mt-4 text-base-content/70">
                        Acceso total: el rol SUPER ADMINISTRADOR puede realizar todas las acciones del sistema, incluida la administración de roles.
                    </p>
                    <p v-else-if="cf3j_modulos.length === 0" class="mt-4 text-base-content/60">Este usuario no tiene permisos.</p>
                    <div v-else class="grid sm:grid-cols-2 gap-3 mt-4">
                        <div v-for="cf3j_grupo in cf3j_modulos" :key="cf3j_grupo.modulo" class="rounded-box border border-base-300 p-3">
                            <p class="font-medium">{{ cf3j_grupo.titulo }}</p>
                            <div class="mt-2 flex flex-wrap gap-1">
                                <span v-for="cf3j_accion in cf3j_grupo.acciones" :key="cf3j_accion" class="badge badge-outline badge-sm">{{ cf3j_accion }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <ModalRestablecerPassword :usuario="cf3j_usuarioPassword" @cerrar="cf3j_usuarioPassword = null" />
    </AppLayout>
</template>
