<script setup>
// Página de inicio (la renderiza DashboardController); el contenido real se conectará luego
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import EnConstruccion from '@/components/ui/EnConstruccion.vue';

const cf3j_pagina = usePage();
const cf3j_nombreUsuario = computed(() => cf3j_pagina.props.auth.user?.nombre ?? '');
</script>

<template>
    <AppLayout titulo="Dashboard" :subtitulo="`Bienvenido(a), ${cf3j_nombreUsuario}`">
        <EnConstruccion mensaje="Aquí se mostrarán los saldos, totales y accesos rápidos del sistema contable." />
    </AppLayout>
</template>
