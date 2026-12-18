// Ícono de cada tipo de entidad (Entidad::TIPOS_ENTIDAD), compartido por el formulario, el listado y la ficha
import { Building2, Landmark, User } from 'lucide-vue-next';

export const ICONOS_TIPO = {
    PERSONA: User,
    EMPRESA: Building2,
    OTRO: Landmark,
};

// Documento fijo de cada tipo (Entidad::DOCUMENTO_POR_TIPO); OTRO deja elegir
export const DOCUMENTO_POR_TIPO = {
    PERSONA: 'CI',
    EMPRESA: 'NIT',
};
