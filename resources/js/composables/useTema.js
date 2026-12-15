// Tema claro / oscuro compartido por toda la app. El valor inicial lo fija el script de app.blade.php
// (tema guardado o el del sistema operativo); aquí solo se lee y se cambia.
import { computed, ref } from 'vue';

export const TEMA_CLARO = 'campoferial';
export const TEMA_OSCURO = 'campoferial-oscuro';

const cf3j_tema = ref(document.documentElement.getAttribute('data-theme') ?? TEMA_CLARO);

export function useTema() {
    const cf3j_esOscuro = computed(() => cf3j_tema.value === TEMA_OSCURO);

    const aplicarTema = (cf3j_temaNuevo) => {
        cf3j_tema.value = cf3j_temaNuevo;
        document.documentElement.setAttribute('data-theme', cf3j_temaNuevo);
        try {
            localStorage.setItem('tema', cf3j_temaNuevo);
        } catch {
            // Navegación privada sin almacenamiento: el tema dura solo esta visita
        }
    };

    const alternarTema = () => aplicarTema(cf3j_esOscuro.value ? TEMA_CLARO : TEMA_OSCURO);

    return { tema: cf3j_tema, esOscuro: cf3j_esOscuro, aplicarTema, alternarTema };
}
