<?php

namespace App\Exports;

use App\Models\Comprobante;
use App\Models\DetalleComprobante;
use App\Support\Montos;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

// PDF de un comprobante para imprimir, firmar y luego subir escaneado
class ComprobantePdf
{
    // Genera el PDF y lo muestra en el navegador (no se guarda en disco)
    public function mostrar(Comprobante $cf3j_comprobante): Response
    {
        $cf3j_comprobante->loadMissing(['entidad', 'empleado', 'anuladoPor.empleado', 'detalles.cuenta']);

        $cf3j_totalDebe = 0;
        $cf3j_totalHaber = 0;

        $cf3j_lineas = $cf3j_comprobante->detalles->map(function (DetalleComprobante $cf3j_detalle) use (&$cf3j_totalDebe, &$cf3j_totalHaber) {
            $cf3j_debe = Montos::aCentavos($cf3j_detalle->debe);
            $cf3j_haber = Montos::aCentavos($cf3j_detalle->haber);
            $cf3j_totalDebe += $cf3j_debe;
            $cf3j_totalHaber += $cf3j_haber;

            return [
                'codigo' => $cf3j_detalle->cuenta->codigo_cuenta,
                'cuenta' => $cf3j_detalle->cuenta->nombre_cuenta,
                'glosa' => $cf3j_detalle->glosa_linea,
                // El monto cero queda en blanco: cada línea va al debe o al haber
                'debe' => $cf3j_debe > 0 ? Montos::mostrar($cf3j_debe) : '',
                'haber' => $cf3j_haber > 0 ? Montos::mostrar($cf3j_haber) : '',
            ];
        });

        $cf3j_pdf = Pdf::loadView('pdf.comprobante', [
            'cf3j_comprobante' => $cf3j_comprobante,
            'cf3j_titulo' => mb_strtoupper(Comprobante::TIPOS[$cf3j_comprobante->tipo_comprobante]),
            'cf3j_destinatario' => $cf3j_comprobante->destinatario(),
            'cf3j_etiquetaDocumento' => Comprobante::etiquetaDocumento($cf3j_comprobante->tipo_comprobante, $cf3j_comprobante->medio_pago),
            'cf3j_lineas' => $cf3j_lineas,
            'cf3j_totalDebe' => Montos::mostrar($cf3j_totalDebe),
            'cf3j_totalHaber' => Montos::mostrar($cf3j_totalHaber),
            'cf3j_literal' => Montos::literal($cf3j_totalDebe, $cf3j_comprobante->moneda),
            // Tipo de cambio sin ceros de sobra: 6.9600 → 6.96
            'cf3j_tipoCambio' => $cf3j_comprobante->tipo_cambio === null ? '' : preg_replace('/(\.\d{2}\d*?)0+$/', '$1', $cf3j_comprobante->tipo_cambio),
            'cf3j_simbolo' => Comprobante::SIMBOLOS_MONEDA[$cf3j_comprobante->moneda],
            'cf3j_anuladoPor' => $cf3j_comprobante->anuladoPor?->empleado?->nombre_completo ?? $cf3j_comprobante->anuladoPor?->email,
            'cf3j_empresa' => config('empresa'),
            'cf3j_logo' => $this->logoBase64(),
        ])->setPaper('letter', 'portrait');

        // Se dibuja antes de enviar para escribir "Página N" arriba a la derecha de cada hoja
        $cf3j_pdf->render();
        $cf3j_pdf->getDomPDF()->getCanvas()->page_text(540, 26, 'Página {PAGE_NUM}', null, 9, [0, 0, 0]);

        return $cf3j_pdf->stream($this->nombreArchivo($cf3j_comprobante));
    }

    // Nombre del archivo: comprobante-ingreso-2026-1-070001.pdf
    public function nombreArchivo(Comprobante $cf3j_comprobante): string
    {
        return 'comprobante-'.mb_strtolower($cf3j_comprobante->tipo_comprobante).'-'.$cf3j_comprobante->gestion.'-'.$cf3j_comprobante->numeroFormateado().'.pdf';
    }

    // Logo de la empresa incrustado en base64 (DomPDF no lee rutas externas)
    private function logoBase64(): ?string
    {
        $cf3j_ruta = public_path(config('empresa.logo'));

        return is_file($cf3j_ruta) ? 'data:image/png;base64,'.base64_encode(file_get_contents($cf3j_ruta)) : null;
    }
}
