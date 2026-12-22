// Qué falta corregir en las fechas "AAAA-MM-DD" de un reporte (vacío si están bien): mientras tanto no se consulta
export const errorFechas = (cf3j_desde, cf3j_hasta, cf3j_minima, cf3j_maxima) => {
    if (!cf3j_desde || !cf3j_hasta) return 'Elija las dos fechas.';
    if (cf3j_desde < cf3j_minima || cf3j_hasta > cf3j_maxima) return 'Solo se consultan la gestión en curso y la anterior.';
    if (cf3j_desde > cf3j_hasta) return 'La fecha inicial no puede ser posterior a la final.';
    if (cf3j_desde.slice(0, 4) !== cf3j_hasta.slice(0, 4)) return 'Las dos fechas deben ser de la misma gestión (año).';
    return '';
};
