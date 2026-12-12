<?php

namespace App\Exports;

use App\Support\ClienteFiltro;
use Generator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\{FromGenerator, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithHeadings, WithStyles, WithTitle};
use PhpOffice\PhpSpreadsheet\Cell\{Cell, DataType, DefaultValueBinder};
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ComprasDetalleExport extends DefaultValueBinder implements FromGenerator, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithHeadings, WithStyles, WithTitle
{
    public function __construct(
        private readonly Collection $clientes,
        private readonly array $fechas,
        private readonly mixed $indicacionId = null,
    ) {}

    public function title(): string
    {
        return 'Detalle de compras';
    }

    public function headings(): array
    {
        return ['ID Cliente', 'Cliente', 'Sucursal', 'Fecha', 'Número de ticket',
            'Grupo madre', 'Código de barras', 'Descripción', 'Cantidad', 'Precio promedio', 'Importe'];
    }

    public function generator(): Generator
    {
        $sucursales = DB::connection('sqlsrvM')->table('sucursales')->pluck('nombre', 'id_sucursal');

        // Solo clientes incluidos en el resumen. Bloques menores al límite de parámetros de SQL Server.
        foreach ($this->clientes->pluck('id_Cliente')->unique()->chunk(1000) as $ids) {
            $query = ClienteFiltro::aplicarActivos(
                DB::connection('sqlsrvV')->table('historial_ventas_matriz as h')
                    ->join('fp_central_matriz.dbo.catalogo_cliente_maestro as c', 'c.idtarjetaclientefrecuente', '=', 'h.IDCLIENTE'),
                columnaStatus: 'c.status', columnaIdCliente: 'h.IDCLIENTE'
            )->whereIn('c.id_Cliente', $ids->all())
                ->whereBetween('h.FECHA_DT', [$this->fechas['inicio'], $this->fechas['fin']])
                ->where(fn ($q) => $q->whereNull('h.F_STATUS')->orWhereNotIn('h.F_STATUS', ['C', 'D']))
                ->whereRaw('CAST(h.F_MONTO AS DECIMAL(18,2)) <> 0');

            if ($this->indicacionId) {
                $query->whereExists(function ($q) {
                    $q->selectRaw('1')->from('fp_central_matriz.dbo.catalogo_maestro as filtro')
                        ->whereColumn('filtro.EAN', 'h.F_CODBAR')
                        ->where('filtro.id_ITerapeutica', $this->indicacionId);
                });
            }

            // Igual que el detalle actual: cada registro de venta representa una unidad.
            $ventas = $query->select('c.id_Cliente', 'c.Nombre', 'c.apPaterno', 'c.apMaterno',
                    'h.id_sucursal', 'h.FECHA_DT', 'h.F_NUMTICKE', 'h.F_CODBAR')
                ->selectRaw('COUNT(*) AS cantidad, SUM(CAST(h.F_MONTO AS DECIMAL(18,2))) AS importe')
                ->groupBy('c.id_Cliente', 'c.Nombre', 'c.apPaterno', 'c.apMaterno',
                    'h.id_sucursal', 'h.FECHA_DT', 'h.F_NUMTICKE', 'h.F_CODBAR')
                ->orderBy('c.id_Cliente')->orderByDesc('h.FECHA_DT')
                ->orderBy('h.id_sucursal')->orderBy('h.F_NUMTICKE')->orderByDesc('importe')->get();

            // Resolver el catálogo después de totalizar evita multiplicar importes por coincidencias del catálogo.
            $catalogo = collect();
            foreach ($ventas->pluck('F_CODBAR')->filter()->unique()->chunk(1000) as $eans) {
                $articulos = DB::connection('sqlsrvM')->table('catalogo_maestro as cm')
                    ->leftJoin('grupos_familias as gf', 'gf.numfamilia', '=', 'cm.numFam')
                    ->whereIn('cm.EAN', $eans->all())
                    ->select('cm.EAN', 'cm.descripcion', 'gf.descripciongrupomadre')
                    ->orderBy('cm.EAN')->orderBy('gf.id_grupo_madre')->get();
                foreach ($articulos as $articulo) {
                    if (!$catalogo->has((string) $articulo->EAN)) {
                        $catalogo->put((string) $articulo->EAN, $articulo);
                    }
                }
            }

            foreach ($ventas as $venta) {
                $articulo = $catalogo->get((string) $venta->F_CODBAR);
                yield [(int) $venta->id_Cliente,
                    trim(implode(' ', array_filter([$venta->Nombre, $venta->apPaterno, $venta->apMaterno]))),
                    $sucursales->get($venta->id_sucursal, 'Sin sucursal'),
                    substr((string) $venta->FECHA_DT, 0, 10), (string) $venta->F_NUMTICKE,
                    $articulo->descripciongrupomadre ?? 'Sin grupo madre', (string) $venta->F_CODBAR,
                    $articulo->descripcion ?? 'Sin descripción en catálogo', (int) $venta->cantidad,
                    (float) $venta->importe / $venta->cantidad, (float) $venta->importe];
            }
        }
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);
            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function columnFormats(): array
    {
        return ['I' => '0.00', 'J' => '"$"#,##0.00', 'K' => '"$"#,##0.00'];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:K'.$sheet->getHighestRow());

        return [1 => ['font' => ['bold' => true], 'fill' => ['fillType' => 'solid', 'startColor' => ['argb' => 'FFD9E1F2']]]];
    }
}
