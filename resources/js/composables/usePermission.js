// Revisa roles y permisos del usuario en Vue (solo visual: Laravel valida siempre en el servidor)
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

// Mismo nombre que Usuario::ROL_SUPER_ADMINISTRADOR en Laravel
export const ROL_SUPER_ADMINISTRADOR = 'SUPER ADMINISTRADOR';

export function usePermission() {
    const cf3j_pagina = usePage();

    // Roles y permisos compartidos por HandleInertiaRequests
    const cf3j_roles = computed(() => cf3j_pagina.props.auth?.user?.roles ?? []);
    const cf3j_permisos = computed(() => cf3j_pagina.props.auth?.user?.permissions ?? []);

    // ¿Tiene el rol indicado?
    const hasRole = (cf3j_rol) => cf3j_roles.value.includes(cf3j_rol);

    // ¿Tiene el permiso? El súper administrador puede todo
    const can = (cf3j_permiso) => hasRole(ROL_SUPER_ADMINISTRADOR) || cf3j_permisos.value.includes(cf3j_permiso);

    return { roles: cf3j_roles, permisos: cf3j_permisos, hasRole, can };
}
