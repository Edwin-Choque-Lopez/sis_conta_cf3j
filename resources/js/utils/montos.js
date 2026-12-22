// Montos de dinero en centavos con BigInt (nunca float), igual que App\Support\Montos en PHP

// Texto "1050.5" → 105050n centavos; vacío → 0n
export const aCentavos = (cf3j_texto) => {
    const cf3j_limpio = String(cf3j_texto ?? '').trim();
    if (!/^\d+(\.\d{0,2})?$/.test(cf3j_limpio)) {
        return 0n;
    }
    const [cf3j_enteros, cf3j_decimales = ''] = cf3j_limpio.split('.');
    return BigInt(cf3j_enteros) * 100n + BigInt((cf3j_decimales + '00').slice(0, 2));
};

// Centavos → "1,050.50" (coma de miles y punto decimal)
export const mostrarMonto = (cf3j_centavos) => {
    const cf3j_negativo = cf3j_centavos < 0n;
    const cf3j_absoluto = cf3j_negativo ? -cf3j_centavos : cf3j_centavos;
    const cf3j_enteros = (cf3j_absoluto / 100n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    const cf3j_decimales = (cf3j_absoluto % 100n).toString().padStart(2, '0');
    return `${cf3j_negativo ? '-' : ''}${cf3j_enteros}.${cf3j_decimales}`;
};

// Deja solo dígitos y un punto con hasta 2 decimales (la coma de miles se descarta), máximo 13 enteros
export const filtrarMonto = (cf3j_texto) => {
    const cf3j_valor = String(cf3j_texto ?? '').replace(/[^\d.]/g, '');
    const [cf3j_enteros, ...cf3j_resto] = cf3j_valor.split('.');
    const cf3j_entero = cf3j_enteros.slice(0, 13);
    return cf3j_resto.length ? `${cf3j_entero}.${cf3j_resto.join('').slice(0, 2)}` : cf3j_entero;
};

// Deja solo dígitos y un punto con los decimales indicados, máximo 4 enteros (dólar: 4 decimales; UFV: 5)
export const filtrarCotizacion = (cf3j_texto, cf3j_decimales) => {
    const [cf3j_enteros, ...cf3j_resto] = String(cf3j_texto ?? '').replace(/,/g, '.').replace(/[^\d.]/g, '').split('.');
    const cf3j_entero = cf3j_enteros.slice(0, 4);
    return cf3j_resto.length ? `${cf3j_entero}.${cf3j_resto.join('').slice(0, cf3j_decimales)}` : cf3j_entero;
};
