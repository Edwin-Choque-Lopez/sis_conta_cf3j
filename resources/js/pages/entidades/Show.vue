<script setup>
// Ficha de una entidad (EntidadController@show); la sección de documentos llegará con su módulo
import { Link, router } from '@inertiajs/vue3';
import { ArrowLeft, Building2, Pencil, Power, PowerOff, User } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import EnConstruccion from '@/components/ui/EnConstruccion.vue';
import { usePermission } from '@/composables/usePermission';
import { useConfirmacion } from '@/composables/useConfirmacion';

const cf3j_props = defineProps({
    entidad: { type: Object, required: true },
    tiposEntidad: { type: Object, required: true },
    tiposPersona: { type: Object, required: true },
});

const { can } = usePermission();
const { confirmar } = useConfirmacion();

const cambiarEstado = async () => {
    const cf3j_desactivar = cf3j_props.entidad.estado;
    const cf3j_confirmado = await confirmar({
        titulo: cf3j_desactivar ? 'Desactivar entidad' : 'Activar entidad',
        mensaje: cf3j_desactivar
            ? `${cf3j_props.entidad.razon_social} quedará inactiva, pero seguirá visible en la lista con todos sus datos.`
            : `${cf3j_props.entidad.razon_social} volverá a estar activa.`,
        textoBoton: cf3j_desactivar ? 'Desactivar' : 'Activar',
        tipo: cf3j_desactivar ? 'warning' : 'success',
    });

    if (cf3j_confirmado) {
        router.patch(route('entidades.estado', cf3j_props.entidad.id), {}, { preserveScroll: true });
    }
};
</script>

<template>
    <AppLayout :titulo="entidad.razon_social" :subtitulo="tiposPersona[entidad.tipo_persona]">
        <template #acciones>
            <Link :href="route('entidades.index')" class="btn btn-ghost"><ArrowLeft class="size-4" /> Volver</Link>
            <Link v-if="can('entidades.editar')" :href="route('entidades.edit', entidad.id)" class="btn btn-primary">
                <Pencil class="size-4" /> Editar
            </Link>
            <button
                v-if="can('entidades.desactivar')"
                type="button"
                class="btn"
                :class="entidad.estado ? 'btn-warning btn-outline' : 'btn-success btn-outline'"
                @click="cambiarEstado"
            >
                <PowerOff v-if="entidad.estado" class="size-4" />
                <Power v-else class="size-4" />
                {{ entidad.estado ? 'Desactivar' : 'Activar' }}
            </button>
        </template>

        <div class="grid lg:grid-cols-3 gap-4">
            <div class="card bg-base-100 border border-base-300">
                <div class="card-body">
                    <div class="flex items-center gap-3">
                        <div class="rounded-box bg-primary/10 text-primary p-3">
                            <Building2 v-if="entidad.tipo_persona === 'JURIDICA'" class="size-6" />
                            <User v-else class="size-6" />
                        </div>
                        <span class="badge badge-sm" :class="entidad.estado ? 'badge-success badge-soft' : 'badge-ghost'">
                            {{ entidad.estado ? 'Activa' : 'Inactiva' }}
                        </span>
                    </div>

                    <dl class="mt-4 space-y-3">
                        <div>
                            <dt class="text-sm text-base-content/60">{{ entidad.tipo_persona === 'JURIDICA' ? 'Razón social' : 'Nombre completo' }}</dt>
                            <dd class="font-medium">{{ entidad.razon_social }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm text-base-content/60">{{ entidad.tipo_persona === 'JURIDICA' ? 'NIT' : 'CI / NIT' }}</dt>
                            <dd class="font-mono font-medium">{{ entidad.nit_ci }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm text-base-content/60">Tipo de persona</dt>
                            <dd>{{ tiposPersona[entidad.tipo_persona] }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm text-base-content/60">Tipo de entidad</dt>
                            <dd><span class="badge badge-primary badge-soft">{{ tiposEntidad[entidad.tipo_entidad] }}</span></dd>
                        </div>
                    </dl>
                </div>
            </div>

            <div class="lg:col-span-2">
                <EnConstruccion
                    titulo="Documentos de la entidad"
                    mensaje="Próximamente: aquí se guardarán el CI del dueño, el NIT, licencias y otros documentos de esta entidad."
                />
            </div>
        </div>
    </AppLayout>
</template>
