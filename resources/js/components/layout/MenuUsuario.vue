<script setup>
// Menú desplegable del usuario: sus datos, cambio de tema y cerrar sesión
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { Briefcase, ChevronDown, LogOut, Mail, Moon } from 'lucide-vue-next';
import { useTema } from '@/composables/useTema';

const page = usePage();
const usuario = computed(() => page.props.auth.user);
const { esOscuro, alternarTema } = useTema();

const iniciales = computed(() =>
    (usuario.value?.nombre || usuario.value?.email || '?')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((palabra) => palabra[0].toUpperCase())
        .join(''),
);
</script>

<template>
    <div class="dropdown dropdown-end">
        <div tabindex="0" role="button" class="btn btn-ghost gap-2 px-2">
            <div class="avatar avatar-placeholder">
                <div class="bg-primary text-primary-content w-8 rounded-full">
                    <span class="text-xs font-semibold">{{ iniciales }}</span>
                </div>
            </div>
            <span class="hidden sm:inline max-w-40 truncate font-medium">{{ usuario?.nombre }}</span>
            <ChevronDown class="size-4 opacity-60" />
        </div>

        <div tabindex="0" class="dropdown-content z-40 mt-2 w-72 rounded-box border border-base-300 bg-base-100 shadow-lg">
            <div class="flex items-center gap-3 p-4 border-b border-base-300">
                <div class="avatar avatar-placeholder">
                    <div class="bg-primary text-primary-content w-11 rounded-full">
                        <span class="font-semibold">{{ iniciales }}</span>
                    </div>
                </div>
                <div class="min-w-0">
                    <p class="font-semibold truncate">{{ usuario?.nombre }}</p>
                    <p v-if="usuario?.cargo" class="flex items-center gap-1 text-xs text-base-content/60 truncate">
                        <Briefcase class="size-3 shrink-0" /> {{ usuario.cargo }}
                    </p>
                    <p class="flex items-center gap-1 text-xs text-base-content/60 truncate">
                        <Mail class="size-3 shrink-0" /> {{ usuario?.email }}
                    </p>
                    <div class="mt-1 flex flex-wrap gap-1">
                        <span v-for="rol in usuario?.roles ?? []" :key="rol" class="badge badge-primary badge-soft badge-sm">
                            {{ rol }}
                        </span>
                    </div>
                </div>
            </div>

            <ul class="menu w-full p-2">
                <li>
                    <label class="flex justify-between">
                        <span class="flex items-center gap-2"><Moon class="size-4" /> Tema oscuro</span>
                        <input type="checkbox" class="toggle toggle-sm toggle-primary" :checked="esOscuro" @change="alternarTema" />
                    </label>
                </li>
                <li class="mt-1 border-t border-base-300 pt-1">
                    <Link :href="route('logout')" method="post" as="button" class="text-error">
                        <LogOut class="size-4" /> Cerrar sesión
                    </Link>
                </li>
            </ul>
        </div>
    </div>
</template>
