<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\{WithTitle, WithStyles, WithColumnFormatting};
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class MontosPromedioExport implements FromCollection, WithHeadings, WithMapping, ShouldAutoSize, WithChunkReading, WithTitle, WithStyles, WithColumnFormatting
{
    protected $clientes;
    protected $fechas;
    protected $sortBy;

    public function __construct($clientes, $fechas, $sortBy = 'monto_promedio')
    {
        $this->clientes = $clientes;
        $this->fechas = $fechas;
        $this->sortBy = $sortBy;
    }

    public function collection()
    {
        return $this->clientes;
    }

    public function chunkSize(): int
    {
        return 500;
    }

    public function title(): string
    {
        return 'Resumen de clientes';
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:K'.$sheet->getHighestRow());

        return [1 => ['font' => ['bold' => true], 'fill' => ['fillType' => 'solid', 'startColor' => ['argb' => 'FFD9E1F2']]]];
    }

    public function columnFormats(): array
    {
        return ['F' => '"$"#,##0.00', 'G' => '"$"#,##0.00', 'I' => '"$"#,##0.00', 'K' => '"$"#,##0.00'];
    }

    public function headings(): array
    {
        return [
            'ID Cliente',
            'Nombre',
            'Apellido Paterno',
            'Apellido Materno',
            'Total Compras',
            'Monto Total',
            'Monto Promedio',
            'Fecha Primera Compra',
            'Monto Primera Compra',
            'Fecha Última Compra',
            'Monto Última Compra'
        ];
    }

    public function map($cliente): array
    {
        $cliente = (object) $cliente;
        
        return [
            $cliente->id_Cliente ?? '',
            $cliente->Nombre ?? '',
            $cliente->apPaterno ?? '',
            $cliente->apMaterno ?? '',
            $cliente->total_compras ?? 0,
            (float) ($cliente->monto_total ?? 0),
            (float) ($cliente->monto_promedio ?? 0),
            $cliente->fecha_primera_compra ?? '-',
            (float) ($cliente->monto_primera_compra ?? 0),
            $cliente->fecha_ultima_compra ?? '-',
            (float) ($cliente->monto_ultima_compra ?? 0)
        ];
    }
}
