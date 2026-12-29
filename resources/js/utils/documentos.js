// Cédula de identidad: filtro y ayuda de los formularios de personal y entidades (el servidor valida con NormalizaTextos::CI)

// Largo del CI más largo: E-1234567890-1B
export const MAX_CI = 15;

export const AYUDA_CI = 'De 5 a 10 dígitos; complemento opcional (ej.: 1234567-1B). Extranjeros: E- al inicio (ej.: E-1234567)';

// Mayúsculas, sin otros signos y con el guion después de la E; se agrega al escribir un dígito para poder borrarlo
export const limpiarCi = (ci) =>
    String(ci ?? '')
        .toUpperCase()
        .replace(/[^0-9A-Z-]/g, '')
        .replace(/^E(?=\d)/, 'E-')
        .slice(0, MAX_CI);
