// [CONFIG] Revisa roles/permisos del usuario en Vue (solo visual: la seguridad real está en Laravel)
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

export function usePermission() {
    const page = usePage();

    const roles = computed(() => page.props.auth?.user?.roles ?? []);
    const permisos = computed(() => page.props.auth?.user?.permissions ?? []);

    const hasRole = (rol) => roles.value.includes(rol);
    const can = (permiso) => hasRole('Administrador') || permisos.value.includes(permiso);

    return { roles, permisos, hasRole, can };
}
