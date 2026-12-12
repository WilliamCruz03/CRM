<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class ResumenDetalleExport implements WithMultipleSheets
{
    public function __construct(
        private readonly VentasClienteExport|MontosPromedioExport $resumen,
        private readonly ComprasDetalleExport $detalle,
    ) {}

    public function sheets(): array
    {
        return [$this->resumen, $this->detalle];
    }
}
