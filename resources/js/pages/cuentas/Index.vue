<script setup>
// Plan de cuentas en forma de árbol (CuentaController@index): filtro por estado, expandir/contraer, búsqueda y acciones por fila
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import {
    ChevronRight, ChevronDown, Lock, Plus, Pencil, Trash2, Search, Eye,
    Power, PowerOff, ChevronsDownUp, ChevronsUpDown,
} from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import BotonExportar from '@/components/ui/BotonExportar.vue';
import { usePermission } from '@/composables/usePermission';
import { useConfirmacion } from '@/composables/useConfirmacion';

const props = defineProps({
    cuentas: { type: Array, required: true }, // ordenadas por código: cada padre aparece antes que sus hijas
    nivelMaximo: { type: Number, default: 7 },
});

const { can } = usePermission();
const { confirmar } = useConfirmacion();

// Índices para recorrer el árbol: cuenta por id y cuenta raíz (nivel 1) de cada una
const porId = computed(() => new Map(props.cuentas.map((c) => [c.id, c])));

const raizDe = computed(() => {
    const raiz = new Map();
    for (const c of props.cuentas) {
        raiz.set(c.id, c.cuenta_padre_id ? raiz.get(c.cuenta_padre_id) : c);
    }
    return raiz;
});

// Filtro por estado: por defecto solo las activas
const filtro = ref('activas');
const totales = computed(() => {
    const activas = props.cuentas.filter((c) => c.estado).length;
    return { activas, inactivas: props.cuentas.length - activas, todas: props.cuentas.length };
});
const filtros = [
    { valor: 'activas', etiqueta: 'Activas' },
    { valor: 'inactivas', etiqueta: 'Inactivas' },
    { valor: 'todas', etiqueta: 'Todas' },
];

// Cuentas del filtro; con "inactivas" se suman sus cuentas padre activas como contexto de la jerarquía
const delFiltro = computed(() => {
    if (filtro.value === 'todas') return props.cuentas;
    if (filtro.value === 'activas') return props.cuentas.filter((c) => c.estado);

    const ids = new Set();
    for (const c of props.cuentas.filter((c) => !c.estado)) {
        for (let actual = c; actual && !ids.has(actual.id); actual = porId.value.get(actual.cuenta_padre_id)) {
            ids.add(actual.id);
        }
    }
    return props.cuentas.filter((c) => ids.has(c.id));
});

// Cuentas activas que solo se muestran para ubicar a las inactivas
const esContexto = (cuenta) => filtro.value === 'inactivas' && cuenta.estado;

// Cuentas con alguna subcuenta dentro del filtro (las que muestran la flecha de expandir)
const conHijasVisibles = computed(() => new Set(delFiltro.value.map((c) => c.cuenta_padre_id).filter(Boolean)));

// Expandir / contraer: al inicio se ven los niveles 1 y 2
const expandidas = ref(new Set(props.cuentas.filter((c) => c.nivel === 1).map((c) => c.id)));

const alternar = (cuenta) => {
    const nuevas = new Set(expandidas.value);
    nuevas.has(cuenta.id) ? nuevas.delete(cuenta.id) : nuevas.add(cuenta.id);
    expandidas.value = nuevas;
};
const expandirTodo = () => (expandidas.value = new Set(conHijasVisibles.value));
const contraerTodo = () => (expandidas.value = new Set());

// Búsqueda por código (inicio) o nombre (sin distinguir mayúsculas ni tildes)
const buscar = ref('');
const normalizar = (texto) => (texto ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

const visibles = computed(() => {
    const termino = normalizar(buscar.value.trim());

    // Las inactivas se muestran con todo el árbol abierto, para no tener que buscarlas nivel por nivel
    if (!termino && filtro.value === 'inactivas') return delFiltro.value;

    if (termino) {
        // Coincidencias más todos sus ancestros, para no perder el contexto del árbol
        const ids = new Set();
        for (const c of delFiltro.value) {
            if (c.codigo_cuenta.startsWith(termino) || normalizar(c.nombre_cuenta).includes(termino)) {
                for (let actual = c; actual && !ids.has(actual.id); actual = porId.value.get(actual.cuenta_padre_id)) {
                    ids.add(actual.id);
                }
            }
        }
        return delFiltro.value.filter((c) => ids.has(c.id));
    }

    // Sin búsqueda: una cuenta se ve si todos sus ancestros están expandidos
    const visiblesIds = new Set();
    return delFiltro.value.filter((c) => {
        const ver = !c.cuenta_padre_id || (visiblesIds.has(c.cuenta_padre_id) && expandidas.value.has(c.cuenta_padre_id));
        if (ver) visiblesIds.add(c.id);
        return ver;
    });
});

const arbolAbierto = computed(() => buscar.value.trim() !== '' || filtro.value === 'inactivas');
const estaExpandida = (cuenta) => arbolAbierto.value || expandidas.value.has(cuenta.id);
const padreActivo = (cuenta) => porId.value.get(cuenta.cuenta_padre_id)?.estado ?? true;

const coloresTipo = ['badge-info', 'badge-warning', 'badge-secondary', 'badge-success', 'badge-error'];
const colorTipo = (cuenta) => coloresTipo[(Number(raizDe.value.get(cuenta.id)?.codigo_cuenta) - 1) % coloresTipo.length] ?? '';

// Acciones
const opciones = { preserveScroll: true, preserveState: true };

const cambiarEstado = async (cuenta) => {
    const accion = cuenta.estado ? 'Desactivar' : 'Activar';
    const confirmado = await confirmar({
        titulo: `${accion} cuenta`,
        mensaje: `¿${accion} la cuenta ${cuenta.codigo_cuenta} - ${cuenta.nombre_cuenta} y todas sus subcuentas?`,
        textoBoton: accion,
        tipo: cuenta.estado ? 'warning' : 'success',
    });

    if (confirmado) {
        router.patch(route('plan_cuentas.estado', cuenta.id), {}, opciones);
    }
};

// Opciones de la ventana de exportación (PlanCuentasExportador::ALCANCES)
const alcancesExportar = [
    { valor: 'activas', etiqueta: 'Cuentas activas', descripcion: 'El plan vigente, el que se usa en los comprobantes.' },
    { valor: 'inactivas', etiqueta: 'Cuentas desactivadas', descripcion: 'Incluye sus cuentas padre (en cursiva) para ver la jerarquía.' },
    { valor: 'todas', etiqueta: 'Todas las cuentas', descripcion: 'El plan completo con la columna Estado.' },
];

const eliminar = async (cuenta) => {
    const confirmado = await confirmar({
        titulo: 'Eliminar cuenta',
        mensaje: `¿Eliminar la cuenta ${cuenta.codigo_cuenta} - ${cuenta.nombre_cuenta}?\nEsta acción no se puede deshacer y su código podrá asignarse a una nueva subcuenta.`,
        textoBoton: 'Eliminar',
        tipo: 'error',
    });

    if (confirmado) {
        router.delete(route('plan_cuentas.destroy', cuenta.id), opciones);
    }
};
</script>

<template>
    <AppLayout
        titulo="Plan de cuentas"
        :subtitulo="`${totales.activas} cuentas activas · ${totales.inactivas} inactivas · hasta ${nivelMaximo} niveles`"
    >
        <!-- Descarga de las cuentas activas, desactivadas o todas, solo con permiso -->
        <template v-if="can('plan_cuentas.exportar')" #acciones>
            <BotonExportar ruta="plan_cuentas.exportar" :alcances="alcancesExportar" />
        </template>

        <div class="card bg-base-100 border border-base-300">
            <div class="card-body">
                <div class="flex flex-wrap gap-2 justify-between items-center">
                    <div class="flex flex-wrap gap-2 items-center">
                        <label class="input">
                            <Search class="size-4 opacity-60" />
                            <input v-model="buscar" type="search" placeholder="Buscar por código o nombre" />
                        </label>
                        <div class="join" role="group" aria-label="Filtrar por estado">
                            <button
                                v-for="opcion in filtros"
                                :key="opcion.valor"
                                type="button"
                                class="btn btn-sm join-item"
                                :class="{ 'btn-primary': filtro === opcion.valor }"
                                @click="filtro = opcion.valor"
                            >
                                {{ opcion.etiqueta }}
                                <span class="badge badge-sm">{{ totales[opcion.valor] }}</span>
                            </button>
                        </div>
                    </div>
                    <div class="flex gap-2">
                        <button type="button" class="btn btn-ghost btn-sm" :disabled="arbolAbierto" @click="expandirTodo">
                            <ChevronsUpDown class="size-4" /> Expandir todo
                        </button>
                        <button type="button" class="btn btn-ghost btn-sm" :disabled="arbolAbierto" @click="contraerTodo">
                            <ChevronsDownUp class="size-4" /> Contraer todo
                        </button>
                    </div>
                </div>

                <div class="overflow-x-auto mt-4">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>Código</th>
                                <th>Nombre</th>
                                <th>Tipo</th>
                                <th class="text-center">Nivel</th>
                                <th class="text-center">Movimiento</th>
                                <th class="text-center">Estado</th>
                                <th class="text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="cuenta in visibles"
                                :key="cuenta.id"
                                class="hover:bg-base-200"
                                :class="{
                                    'opacity-50': filtro === 'todas' && !cuenta.estado,
                                    'opacity-60 italic': esContexto(cuenta),
                                    'font-semibold': cuenta.nivel === 1,
                                }"
                                :title="esContexto(cuenta) ? 'Cuenta activa: se muestra para ubicar a sus subcuentas inactivas' : undefined"
                            >
                                <td class="font-mono whitespace-nowrap">{{ cuenta.codigo_cuenta }}</td>
                                <td>
                                    <div class="flex items-center gap-1" :style="{ paddingLeft: `${(cuenta.nivel - 1) * 1.25}rem` }">
                                        <button
                                            v-if="conHijasVisibles.has(cuenta.id)"
                                            type="button"
                                            class="btn btn-ghost btn-xs btn-square"
                                            :title="estaExpandida(cuenta) ? 'Contraer' : 'Expandir'"
                                            @click="alternar(cuenta)"
                                        >
                                            <ChevronDown v-if="estaExpandida(cuenta)" class="size-4" />
                                            <ChevronRight v-else class="size-4" />
                                        </button>
                                        <span v-else class="inline-block w-6"></span>
                                        <Lock v-if="cuenta.nivel === 1" class="size-3.5 opacity-60" title="Cuenta fija" />
                                        <span :title="cuenta.descripcion_uso ?? ''">{{ cuenta.nombre_cuenta }}</span>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge badge-soft badge-sm whitespace-nowrap" :class="colorTipo(cuenta)">
                                        {{ raizDe.get(cuenta.id)?.nombre_cuenta }}
                                    </span>
                                </td>
                                <td class="text-center">{{ cuenta.nivel }}</td>
                                <td class="text-center">
                                    <span v-if="cuenta.acepta_movimiento" class="badge badge-success badge-sm">Sí</span>
                                    <span v-else class="badge badge-ghost badge-sm">No</span>
                                </td>
                                <td class="text-center">
                                    <span v-if="cuenta.estado" class="badge badge-outline badge-sm">Activa</span>
                                    <span v-else class="badge badge-error badge-sm">Inactiva</span>
                                </td>
                                <td class="text-right whitespace-nowrap">
                                    <Link :href="route('plan_cuentas.show', cuenta.id)" class="btn btn-ghost btn-xs btn-square" title="Ver cuenta">
                                        <Eye class="size-4" />
                                    </Link>
                                    <Link
                                        v-if="can('plan_cuentas.crear') && cuenta.estado && cuenta.nivel < nivelMaximo"
                                        :href="route('plan_cuentas.create', { padre: cuenta.id })"
                                        class="btn btn-ghost btn-xs btn-square"
                                        title="Agregar subcuenta"
                                    >
                                        <Plus class="size-4" />
                                    </Link>
                                    <template v-if="cuenta.nivel > 1">
                                        <Link
                                            v-if="can('plan_cuentas.editar')"
                                            :href="route('plan_cuentas.edit', cuenta.id)"
                                            class="btn btn-ghost btn-xs btn-square"
                                            title="Editar"
                                        >
                                            <Pencil class="size-4" />
                                        </Link>
                                        <button
                                            v-if="can('plan_cuentas.desactivar')"
                                            type="button"
                                            class="btn btn-ghost btn-xs btn-square"
                                            :class="cuenta.estado ? 'text-warning' : 'text-success'"
                                            :disabled="!cuenta.estado && !padreActivo(cuenta)"
                                            :title="cuenta.estado ? 'Desactivar' : padreActivo(cuenta) ? 'Activar' : 'La cuenta padre está desactivada'"
                                            @click="cambiarEstado(cuenta)"
                                        >
                                            <PowerOff v-if="cuenta.estado" class="size-4" />
                                            <Power v-else class="size-4" />
                                        </button>
                                        <button
                                            v-if="can('plan_cuentas.eliminar') && cuenta.hijas_count === 0"
                                            type="button"
                                            class="btn btn-ghost btn-xs btn-square text-error"
                                            title="Eliminar"
                                            @click="eliminar(cuenta)"
                                        >
                                            <Trash2 class="size-4" />
                                        </button>
                                    </template>
                                </td>
                            </tr>
                            <tr v-if="visibles.length === 0">
                                <td colspan="7" class="text-center text-base-content/60">
                                    {{
                                        buscar
                                            ? 'Ninguna cuenta coincide con la búsqueda.'
                                            : filtro === 'inactivas'
                                              ? 'No hay cuentas desactivadas.'
                                              : 'No hay cuentas registradas.'
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <p class="text-sm text-base-content/60 mt-4">
                    Las cuentas de nivel 1 son fijas; solo las cuentas sin subcuentas aceptan movimientos. Una cuenta sin
                    subcuentas ni movimientos puede eliminarse (su código queda libre); si ya se usó, solo se desactiva.
                </p>
            </div>
        </div>
    </AppLayout>
</template>
