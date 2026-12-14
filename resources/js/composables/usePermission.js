// Revisa roles y permisos del usuario en Vue (solo visual: Laravel valida siempre en el servidor)
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

// Mismo nombre que Usuario::ROL_SUPER_ADMINISTRADOR en Laravel
export const ROL_SUPER_ADMINISTRADOR = 'SUPER ADMINISTRADOR';

export function usePermission() {
    const page = usePage();

    // Roles y permisos compartidos por HandleInertiaRequests
    const roles = computed(() => page.props.auth?.user?.roles ?? []);
    const permisos = computed(() => page.props.auth?.user?.permissions ?? []);

    // ¿Tiene el rol indicado?
    const hasRole = (rol) => roles.value.includes(rol);

    // ¿Tiene el permiso? El súper administrador puede todo
    const can = (permiso) => hasRole(ROL_SUPER_ADMINISTRADOR) || permisos.value.includes(permiso);

    return { roles, permisos, hasRole, can };
}
