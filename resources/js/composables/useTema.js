// Tema claro / oscuro compartido por toda la app. El valor inicial lo fija el script de app.blade.php
// (tema guardado o el del sistema operativo); aquí solo se lee y se cambia.
import { computed, ref } from 'vue';

export const TEMA_CLARO = 'campoferial';
export const TEMA_OSCURO = 'campoferial-oscuro';

const tema = ref(document.documentElement.getAttribute('data-theme') ?? TEMA_CLARO);

export function useTema() {
    const esOscuro = computed(() => tema.value === TEMA_OSCURO);

    const aplicarTema = (nuevo) => {
        tema.value = nuevo;
        document.documentElement.setAttribute('data-theme', nuevo);
        try {
            localStorage.setItem('tema', nuevo);
        } catch {
            // Navegación privada sin almacenamiento: el tema dura solo esta visita
        }
    };

    const alternarTema = () => aplicarTema(esOscuro.value ? TEMA_CLARO : TEMA_OSCURO);

    return { tema, esOscuro, aplicarTema, alternarTema };
}
