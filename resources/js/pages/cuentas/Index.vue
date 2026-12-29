<script setup>
// Plan de cuentas en forma de árbol (CuentaController@index): filtro por estado, expandir/contraer, búsqueda y acciones por fila
import { COLORES_ACCION } from '@/utils/coloresAcciones';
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

const cf3j_props = defineProps({
    cuentas: { type: Array, required: true }, // ordenadas por código: cada padre aparece antes que sus hijas
    nivelMaximo: { type: Number, default: 6 },
});

const { can } = usePermission();
const { confirmar } = useConfirmacion();

// Índices para recorrer el árbol: cuenta por id y cuenta raíz (nivel 1) de cada una
const cf3j_porId = computed(() => new Map(cf3j_props.cuentas.map((cf3j_cuentaItem) => [cf3j_cuentaItem.id, cf3j_cuentaItem])));

const cf3j_raizDe = computed(() => {
    const cf3j_raiz = new Map();
    for (const cf3j_cuentaItem of cf3j_props.cuentas) {
        cf3j_raiz.set(cf3j_cuentaItem.id, cf3j_cuentaItem.cuenta_padre_id ? cf3j_raiz.get(cf3j_cuentaItem.cuenta_padre_id) : cf3j_cuentaItem);
    }
    return cf3j_raiz;
});

// Filtro por estado: por defecto solo las activas
const cf3j_filtro = ref('activas');
const cf3j_totales = computed(() => {
    const cf3j_activas = cf3j_props.cuentas.filter((cf3j_cuentaItem) => cf3j_cuentaItem.estado).length;
    return { activas: cf3j_activas, inactivas: cf3j_props.cuentas.length - cf3j_activas, todas: cf3j_props.cuentas.length };
});
const cf3j_opcionesFiltro = [
    { valor: 'activas', etiqueta: 'Activas' },
    { valor: 'inactivas', etiqueta: 'Inactivas' },
    { valor: 'todas', etiqueta: 'Todas' },
];

// Cuentas del filtro; con "inactivas" se suman sus cuentas padre activas como contexto de la jerarquía
const cf3j_delFiltro = computed(() => {
    if (cf3j_filtro.value === 'todas') return cf3j_props.cuentas;
    if (cf3j_filtro.value === 'activas') return cf3j_props.cuentas.filter((cf3j_cuentaItem) => cf3j_cuentaItem.estado);

    const cf3j_ids = new Set();
    for (const cf3j_cuentaItem of cf3j_props.cuentas.filter((cf3j_cuentaItem) => !cf3j_cuentaItem.estado)) {
        for (let cf3j_actual = cf3j_cuentaItem; cf3j_actual && !cf3j_ids.has(cf3j_actual.id); cf3j_actual = cf3j_porId.value.get(cf3j_actual.cuenta_padre_id)) {
            cf3j_ids.add(cf3j_actual.id);
        }
    }
    return cf3j_props.cuentas.filter((cf3j_cuentaItem) => cf3j_ids.has(cf3j_cuentaItem.id));
});

// Cuentas activas que solo se muestran para ubicar a las inactivas
const esContexto = (cf3j_cuenta) => cf3j_filtro.value === 'inactivas' && cf3j_cuenta.estado;

// Cuentas con alguna subcuenta dentro del filtro (las que muestran la flecha de expandir)
const cf3j_conHijasVisibles = computed(() => new Set(cf3j_delFiltro.value.map((cf3j_cuentaItem) => cf3j_cuentaItem.cuenta_padre_id).filter(Boolean)));

// Expandir / contraer: al inicio se ven los niveles 1 y 2
const cf3j_expandidas = ref(new Set(cf3j_props.cuentas.filter((cf3j_cuentaItem) => cf3j_cuentaItem.nivel === 1).map((cf3j_cuentaItem) => cf3j_cuentaItem.id)));

const alternar = (cf3j_cuenta) => {
    const cf3j_nuevasExpandidas = new Set(cf3j_expandidas.value);
    cf3j_nuevasExpandidas.has(cf3j_cuenta.id) ? cf3j_nuevasExpandidas.delete(cf3j_cuenta.id) : cf3j_nuevasExpandidas.add(cf3j_cuenta.id);
    cf3j_expandidas.value = cf3j_nuevasExpandidas;
};
const expandirTodo = () => (cf3j_expandidas.value = new Set(cf3j_conHijasVisibles.value));
const contraerTodo = () => (cf3j_expandidas.value = new Set());

// Búsqueda por código (inicio) o nombre (sin distinguir mayúsculas ni tildes)
const cf3j_buscar = ref('');
const normalizar = (cf3j_texto) => (cf3j_texto ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

const cf3j_visibles = computed(() => {
    const cf3j_termino = normalizar(cf3j_buscar.value.trim());

    // Las inactivas se muestran con todo el árbol abierto, para no tener que buscarlas nivel por nivel
    if (!cf3j_termino && cf3j_filtro.value === 'inactivas') return cf3j_delFiltro.value;

    if (cf3j_termino) {
        // Coincidencias más todos sus ancestros, para no perder el contexto del árbol
        const cf3j_ids = new Set();
        for (const cf3j_cuentaItem of cf3j_delFiltro.value) {
            if (cf3j_cuentaItem.codigo_cuenta.startsWith(cf3j_termino) || normalizar(cf3j_cuentaItem.nombre_cuenta).includes(cf3j_termino)) {
                for (let cf3j_actual = cf3j_cuentaItem; cf3j_actual && !cf3j_ids.has(cf3j_actual.id); cf3j_actual = cf3j_porId.value.get(cf3j_actual.cuenta_padre_id)) {
                    cf3j_ids.add(cf3j_actual.id);
                }
            }
        }
        return cf3j_delFiltro.value.filter((cf3j_cuentaItem) => cf3j_ids.has(cf3j_cuentaItem.id));
    }

    // Sin búsqueda: una cuenta se ve si todos sus ancestros están expandidos
    const cf3j_visiblesIds = new Set();
    return cf3j_delFiltro.value.filter((cf3j_cuentaItem) => {
        const cf3j_ver = !cf3j_cuentaItem.cuenta_padre_id || (cf3j_visiblesIds.has(cf3j_cuentaItem.cuenta_padre_id) && cf3j_expandidas.value.has(cf3j_cuentaItem.cuenta_padre_id));
        if (cf3j_ver) cf3j_visiblesIds.add(cf3j_cuentaItem.id);
        return cf3j_ver;
    });
});

const cf3j_arbolAbierto = computed(() => cf3j_buscar.value.trim() !== '' || cf3j_filtro.value === 'inactivas');
const estaExpandida = (cf3j_cuenta) => cf3j_arbolAbierto.value || cf3j_expandidas.value.has(cf3j_cuenta.id);
const padreActivo = (cf3j_cuenta) => cf3j_porId.value.get(cf3j_cuenta.cuenta_padre_id)?.estado ?? true;

const cf3j_coloresTipo = ['badge-info', 'badge-warning', 'badge-secondary', 'badge-success', 'badge-error'];
const colorTipo = (cf3j_cuenta) => cf3j_coloresTipo[(Number(cf3j_raizDe.value.get(cf3j_cuenta.id)?.codigo_cuenta) - 1) % cf3j_coloresTipo.length] ?? '';

// Acciones
const cf3j_opcionesVisita = { preserveScroll: true, preserveState: true };

// Desactivar alcanza a toda la rama; al activar una cuenta con subcuentas se elige si también se activan
const cambiarEstado = async (cf3j_cuenta) => {
    if (cf3j_cuenta.estado || cf3j_cuenta.hijas_count === 0) {
        const cf3j_accion = cf3j_cuenta.estado ? 'Desactivar' : 'Activar';
        const cf3j_confirmado = await confirmar({
            titulo: `${cf3j_accion} cuenta`,
            mensaje: cf3j_cuenta.estado
                ? `¿Desactivar la cuenta ${cf3j_cuenta.codigo_cuenta} - ${cf3j_cuenta.nombre_cuenta}${cf3j_cuenta.hijas_count > 0 ? ' y todas sus subcuentas' : ''}?`
                : `¿Activar la cuenta ${cf3j_cuenta.codigo_cuenta} - ${cf3j_cuenta.nombre_cuenta}?`,
            textoBoton: cf3j_accion,
            tipo: cf3j_cuenta.estado ? 'warning' : 'success',
        });

        if (cf3j_confirmado) {
            router.patch(route('plan_cuentas.estado', cf3j_cuenta.id), { estado: !cf3j_cuenta.estado }, cf3j_opcionesVisita);
        }
        return;
    }

    const cf3j_respuesta = await confirmar({
        titulo: 'Activar cuenta',
        mensaje: `¿Activar la cuenta ${cf3j_cuenta.codigo_cuenta} - ${cf3j_cuenta.nombre_cuenta}?\nPuede activar solo esta cuenta (sus subcuentas siguen desactivadas) o activarla junto con todas sus subcuentas.`,
        tipo: 'success',
        botones: [
            { texto: 'Solo esta cuenta', valor: 'sola' },
            { texto: 'Con sus subcuentas', valor: 'rama', tipo: 'success' },
        ],
    });

    if (cf3j_respuesta) {
        router.patch(route('plan_cuentas.estado', cf3j_cuenta.id), { estado: true, subcuentas: cf3j_respuesta === 'rama' }, cf3j_opcionesVisita);
    }
};

// Opciones de la ventana de exportación (PlanCuentasExportador::ALCANCES)
const cf3j_alcancesExportar = [
    { valor: 'activas', etiqueta: 'Cuentas activas', descripcion: 'El plan vigente, el que se usa en los comprobantes.' },
    { valor: 'inactivas', etiqueta: 'Cuentas desactivadas', descripcion: 'Incluye sus cuentas padre (en cursiva) para ver la jerarquía.' },
    { valor: 'todas', etiqueta: 'Todas las cuentas', descripcion: 'El plan completo con la columna Estado.' },
];

const eliminar = async (cf3j_cuenta) => {
    const cf3j_confirmado = await confirmar({
        titulo: 'Eliminar cuenta',
        mensaje: `¿Eliminar la cuenta ${cf3j_cuenta.codigo_cuenta} - ${cf3j_cuenta.nombre_cuenta}?\nEsta acción no se puede deshacer y su código podrá asignarse a una nueva subcuenta.`,
        textoBoton: 'Eliminar',
        tipo: 'error',
    });

    if (cf3j_confirmado) {
        router.delete(route('plan_cuentas.destroy', cf3j_cuenta.id), cf3j_opcionesVisita);
    }
};
</script>

<template>
    <AppLayout
        titulo="Plan de cuentas"
        :subtitulo="`${cf3j_totales.activas} cuentas activas · ${cf3j_totales.inactivas} inactivas · hasta ${nivelMaximo} niveles`"
    >
        <!-- Descarga de las cuentas activas, desactivadas o todas, solo con permiso -->
        <template v-if="can('plan_cuentas.exportar')" #acciones>
            <BotonExportar ruta="plan_cuentas.exportar" :alcances="cf3j_alcancesExportar" />
        </template>

        <div class="card bg-base-100 border border-base-300">
            <div class="card-body">
                <div class="flex flex-wrap gap-2 justify-between items-center">
                    <div class="flex flex-wrap gap-2 items-center">
                        <label class="input">
                            <Search class="size-4 opacity-60" />
                            <input v-model="cf3j_buscar" type="search" placeholder="Buscar por código o nombre" />
                        </label>
                        <div class="join" role="group" aria-label="Filtrar por estado">
                            <button
                                v-for="cf3j_opcionFiltro in cf3j_opcionesFiltro"
                                :key="cf3j_opcionFiltro.valor"
                                type="button"
                                class="btn btn-sm join-item"
                                :class="{ 'btn-primary': cf3j_filtro === cf3j_opcionFiltro.valor }"
                                @click="cf3j_filtro = cf3j_opcionFiltro.valor"
                            >
                                {{ cf3j_opcionFiltro.etiqueta }}
                                <span class="badge badge-sm">{{ cf3j_totales[cf3j_opcionFiltro.valor] }}</span>
                            </button>
                        </div>
                    </div>
                    <div class="flex gap-2">
                        <button type="button" class="btn btn-ghost btn-sm" :disabled="cf3j_arbolAbierto" @click="expandirTodo">
                            <ChevronsUpDown class="size-4" /> Expandir todo
                        </button>
                        <button type="button" class="btn btn-ghost btn-sm" :disabled="cf3j_arbolAbierto" @click="contraerTodo">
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
                                v-for="cf3j_cuenta in cf3j_visibles"
                                :key="cf3j_cuenta.id"
                                class="hover:bg-base-200"
                                :class="{
                                    'opacity-50': cf3j_filtro === 'todas' && !cf3j_cuenta.estado,
                                    'opacity-60 italic': esContexto(cf3j_cuenta),
                                    'font-semibold': cf3j_cuenta.nivel === 1,
                                }"
                                :title="esContexto(cf3j_cuenta) ? 'Cuenta activa: se muestra para ubicar a sus subcuentas inactivas' : undefined"
                            >
                                <td class="font-mono whitespace-nowrap">{{ cf3j_cuenta.codigo_cuenta }}</td>
                                <td>
                                    <div class="flex items-center gap-1" :style="{ paddingLeft: `${(cf3j_cuenta.nivel - 1) * 1.25}rem` }">
                                        <button
                                            v-if="cf3j_conHijasVisibles.has(cf3j_cuenta.id)"
                                            type="button"
                                            class="btn btn-ghost btn-xs btn-square"
                                            :disabled="cf3j_arbolAbierto"
                                            :title="cf3j_arbolAbierto ? 'Con búsqueda o con el filtro Inactivas el árbol se muestra completo' : estaExpandida(cf3j_cuenta) ? 'Contraer' : 'Expandir'"
                                            @click="alternar(cf3j_cuenta)"
                                        >
                                            <ChevronDown v-if="estaExpandida(cf3j_cuenta)" class="size-4" />
                                            <ChevronRight v-else class="size-4" />
                                        </button>
                                        <span v-else class="inline-block w-6"></span>
                                        <Lock v-if="cf3j_cuenta.nivel === 1" class="size-3.5 opacity-60" title="Cuenta fija" />
                                        <span :title="cf3j_cuenta.descripcion_uso ?? ''">{{ cf3j_cuenta.nombre_cuenta }}</span>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge badge-soft badge-sm whitespace-nowrap" :class="colorTipo(cf3j_cuenta)">
                                        {{ cf3j_raizDe.get(cf3j_cuenta.id)?.nombre_cuenta }}
                                    </span>
                                </td>
                                <td class="text-center">{{ cf3j_cuenta.nivel }}</td>
                                <td class="text-center">
                                    <span v-if="cf3j_cuenta.acepta_movimiento" class="badge badge-success badge-sm">Sí</span>
                                    <span v-else class="badge badge-ghost badge-sm">No</span>
                                </td>
                                <td class="text-center">
                                    <span v-if="cf3j_cuenta.estado" class="badge badge-outline badge-sm">Activa</span>
                                    <span v-else class="badge badge-error badge-sm">Inactiva</span>
                                </td>
                                <td class="text-right whitespace-nowrap">
                                    <Link :href="route('plan_cuentas.show', cf3j_cuenta.id)" class="btn btn-ghost btn-xs btn-square" :class="COLORES_ACCION.ver" title="Ver cuenta">
                                        <Eye class="size-4" />
                                    </Link>
                                    <Link
                                        v-if="can('plan_cuentas.crear') && cf3j_cuenta.puede_tener_hijas"
                                        :href="route('plan_cuentas.create', { padre: cf3j_cuenta.id })"
                                        class="btn btn-ghost btn-xs btn-square"
                                        :class="COLORES_ACCION.agregar"
                                        title="Agregar subcuenta"
                                    >
                                        <Plus class="size-4" />
                                    </Link>
                                    <template v-if="cf3j_cuenta.nivel > 1">
                                        <Link
                                            v-if="can('plan_cuentas.editar')"
                                            :href="route('plan_cuentas.edit', cf3j_cuenta.id)"
                                            class="btn btn-ghost btn-xs btn-square"
                                            :class="COLORES_ACCION.editar"
                                            title="Editar"
                                        >
                                            <Pencil class="size-4" />
                                        </Link>
                                        <button
                                            v-if="can('plan_cuentas.desactivar')"
                                            type="button"
                                            class="btn btn-ghost btn-xs btn-square"
                                            :class="cf3j_cuenta.estado ? COLORES_ACCION.desactivar : COLORES_ACCION.activar"
                                            :disabled="!cf3j_cuenta.estado && !padreActivo(cf3j_cuenta)"
                                            :title="cf3j_cuenta.estado ? 'Desactivar' : padreActivo(cf3j_cuenta) ? 'Activar' : 'La cuenta padre está desactivada'"
                                            @click="cambiarEstado(cf3j_cuenta)"
                                        >
                                            <PowerOff v-if="cf3j_cuenta.estado" class="size-4" />
                                            <Power v-else class="size-4" />
                                        </button>
                                        <button
                                            v-if="can('plan_cuentas.eliminar') && cf3j_cuenta.hijas_count === 0"
                                            type="button"
                                            class="btn btn-ghost btn-xs btn-square" :class="COLORES_ACCION.eliminar"
                                            title="Eliminar"
                                            @click="eliminar(cf3j_cuenta)"
                                        >
                                            <Trash2 class="size-4" />
                                        </button>
                                    </template>
                                </td>
                            </tr>
                            <tr v-if="cf3j_visibles.length === 0">
                                <td colspan="7" class="text-center text-base-content/60">
                                    {{
                                        cf3j_buscar
                                            ? 'Ninguna cuenta coincide con la búsqueda.'
                                            : cf3j_filtro === 'inactivas'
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
