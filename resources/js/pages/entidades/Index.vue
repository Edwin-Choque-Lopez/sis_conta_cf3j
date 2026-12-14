<script setup>
// Listado de entidades (EntidadController@index): búsqueda, filtros, paginación y acciones; las inactivas también se listan
import { reactive } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Building2, Eye, Pencil, Plus, Power, PowerOff, User } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import CampoBusqueda from '@/components/ui/CampoBusqueda.vue';
import Paginacion from '@/components/ui/Paginacion.vue';
import { usePermission } from '@/composables/usePermission';
import { useConfirmacion } from '@/composables/useConfirmacion';

const props = defineProps({
    entidades: { type: Object, required: true }, // paginate() de Laravel
    filtros: { type: Object, default: () => ({}) },
    tiposEntidad: { type: Object, required: true },
    tiposPersona: { type: Object, required: true },
});

const { can } = usePermission();
const { confirmar } = useConfirmacion();

const filtros = reactive({
    buscar: props.filtros.buscar ?? '',
    tipo_entidad: props.filtros.tipo_entidad ?? '',
    tipo_persona: props.filtros.tipo_persona ?? '',
    estado: props.filtros.estado ?? '',
});

// Envía solo los filtros con valor
const filtrar = () => {
    const parametros = Object.fromEntries(Object.entries(filtros).filter(([, valor]) => valor));
    router.get(route('entidades.index'), parametros, { preserveState: true, preserveScroll: true, replace: true });
};

const cambiarEstado = async (entidad) => {
    const desactivar = entidad.estado;
    const ok = await confirmar({
        titulo: desactivar ? 'Desactivar entidad' : 'Activar entidad',
        mensaje: desactivar
            ? `${entidad.razon_social} quedará inactiva, pero seguirá visible en la lista.`
            : `${entidad.razon_social} volverá a estar activa.`,
        textoBoton: desactivar ? 'Desactivar' : 'Activar',
        tipo: desactivar ? 'warning' : 'success',
    });

    if (ok) {
        router.patch(route('entidades.estado', entidad.id), {}, { preserveScroll: true });
    }
};
</script>

<template>
    <AppLayout titulo="Entidades" subtitulo="Clientes, proveedores, personal e instituciones">
        <template #acciones>
            <Link v-if="can('entidades.crear')" :href="route('entidades.create')" class="btn btn-primary">
                <Plus class="size-4" /> Nueva entidad
            </Link>
        </template>

        <div class="card bg-base-100 border border-base-300">
            <div class="card-body">
                <div class="flex flex-col lg:flex-row gap-3 lg:items-center">
                    <CampoBusqueda v-model="filtros.buscar" placeholder="Buscar por NIT/CI o nombre" @buscar="filtrar" />

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 lg:ms-auto">
                        <select v-model="filtros.tipo_entidad" class="select" @change="filtrar">
                            <option value="">Todos los tipos</option>
                            <option v-for="(etiqueta, valor) in tiposEntidad" :key="valor" :value="valor">{{ etiqueta }}</option>
                        </select>
                        <select v-model="filtros.tipo_persona" class="select" @change="filtrar">
                            <option value="">Personas y empresas</option>
                            <option v-for="(etiqueta, valor) in tiposPersona" :key="valor" :value="valor">{{ etiqueta }}</option>
                        </select>
                        <select v-model="filtros.estado" class="select" @change="filtrar">
                            <option value="">Activas e inactivas</option>
                            <option value="activas">Solo activas</option>
                            <option value="inactivas">Solo inactivas</option>
                        </select>
                    </div>
                </div>

                <div class="overflow-x-auto mt-2">
                    <table class="table table-zebra">
                        <thead>
                            <tr>
                                <th>NIT / CI</th>
                                <th>Razón social / nombre</th>
                                <th>Tipo</th>
                                <th class="text-center">Estado</th>
                                <th class="text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="entidad in entidades.data" :key="entidad.id" :class="{ 'opacity-60': !entidad.estado }">
                                <td class="font-mono">{{ entidad.nit_ci }}</td>
                                <td>
                                    <Link :href="route('entidades.show', entidad.id)" class="font-medium link link-hover flex items-center gap-2">
                                        <Building2 v-if="entidad.tipo_persona === 'JURIDICA'" class="size-4 shrink-0 opacity-60" title="Empresa" />
                                        <User v-else class="size-4 shrink-0 opacity-60" title="Persona natural" />
                                        {{ entidad.razon_social }}
                                    </Link>
                                </td>
                                <td><span class="badge badge-primary badge-soft badge-sm">{{ tiposEntidad[entidad.tipo_entidad] }}</span></td>
                                <td class="text-center">
                                    <span class="badge badge-sm" :class="entidad.estado ? 'badge-success badge-soft' : 'badge-ghost'">
                                        {{ entidad.estado ? 'Activa' : 'Inactiva' }}
                                    </span>
                                </td>
                                <td>
                                    <div class="flex justify-end gap-1">
                                        <Link :href="route('entidades.show', entidad.id)" class="btn btn-ghost btn-sm btn-square" title="Ver">
                                            <Eye class="size-4" />
                                        </Link>
                                        <Link
                                            v-if="can('entidades.editar')"
                                            :href="route('entidades.edit', entidad.id)"
                                            class="btn btn-ghost btn-sm btn-square"
                                            title="Editar"
                                        >
                                            <Pencil class="size-4" />
                                        </Link>
                                        <button
                                            v-if="can('entidades.desactivar')"
                                            type="button"
                                            class="btn btn-ghost btn-sm btn-square"
                                            :class="entidad.estado ? 'text-warning' : 'text-success'"
                                            :title="entidad.estado ? 'Desactivar' : 'Activar'"
                                            @click="cambiarEstado(entidad)"
                                        >
                                            <PowerOff v-if="entidad.estado" class="size-4" />
                                            <Power v-else class="size-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="entidades.data.length === 0">
                                <td colspan="5" class="text-center text-base-content/60 py-8">No se encontraron entidades.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <Paginacion :datos="entidades" />
            </div>
        </div>
    </AppLayout>
</template>
