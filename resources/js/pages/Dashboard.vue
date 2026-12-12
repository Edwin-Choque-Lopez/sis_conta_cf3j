<!-- [CONFIG] Página de inicio (la renderiza DashboardController); los valores se conectarán luego -->
<script setup>
import AppLayout from '@/layouts/AppLayout.vue';
</script>

<template>
    <AppLayout titulo="Dashboard">
        <div class="stats stats-vertical md:stats-horizontal shadow bg-base-100 w-full">
            <div class="stat">
                <div class="stat-title">Ingresos del mes</div>
                <div class="stat-value text-success">0.00</div>
            </div>
            <div class="stat">
                <div class="stat-title">Egresos del mes</div>
                <div class="stat-value text-error">0.00</div>
            </div>
            <div class="stat">
                <div class="stat-title">Asientos registrados</div>
                <div class="stat-value">0</div>
            </div>
        </div>
    </AppLayout>
</template>
