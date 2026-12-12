<!-- [CONFIG] Paginación reutilizable para los resultados de ->paginate() de Laravel -->
<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    links: { type: Array, required: true },
});
</script>

<template>
    <div v-if="links.length > 3" class="join">
        <template v-for="link in links" :key="link.label">
            <Link
                v-if="link.url"
                :href="link.url"
                preserve-scroll
                class="join-item btn btn-sm"
                :class="{ 'btn-active btn-primary': link.active }"
                v-html="link.label"
            />
            <span v-else class="join-item btn btn-sm btn-disabled" v-html="link.label" />
        </template>
    </div>
</template>
