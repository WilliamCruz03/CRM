<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\Models\CatalogoMaestro;
use App\Models\CatalogoGeneral;
use App\Models\Cliente;
use App\Models\Reportes\HistorialVenta;
use Carbon\CarbonInterface;

final class ComprasSeguimientoComercial
{
    public const DESDE = '2025-01-01';

    private function fechaSql(): string
    {
        return (new HistorialVenta)->getConnection()->getDriverName() === 'sqlite'
            ? 'date(FECHA_DT)' : 'CAST(FECHA_DT AS date)';
    }

    private function ventas(Cliente $cliente, CarbonInterface $hasta)
    {
        // Sin tarjeta no es posible asociar ventas; nunca buscar IDCLIENTE vacío.
        $tarjeta = trim((string) $cliente->idtarjetaclientefrecuente);

        return HistorialVenta::query()->ventasValidas()
            ->where('FECHA_DT', '>=', self::DESDE)
            ->where('FECHA_DT', '<', $hasta->copy()->addDay()->startOfDay())
            ->when($tarjeta === '', fn ($q) => $q->whereRaw('1 = 0'), fn ($q) => $q->porCliente($tarjeta));
    }

    public function articulos(Cliente $cliente, CarbonInterface $hasta, int $porPagina, string $orden = 'ultima_compra', string $direccion = 'desc')
    {
        $columnas = ['codigo' => 'F_CODBAR', 'descripcion' => 'descripcion_orden', 'cantidad' => 'cantidad',
            'importe' => 'importe', 'dias_compra' => 'dias_compra', 'primera_compra' => 'primera_compra', 'ultima_compra' => 'ultima_compra'];
        $orden = array_key_exists($orden, $columnas) ? $orden : 'ultima_compra';
        $direccion = $direccion === 'asc' ? 'asc' : 'desc';
        // Agrupar en SQL y buscar descripciones solo para los EAN de esta página.
        $query = $this->ventas($cliente, $hasta)
            ->select('F_CODBAR')
            ->selectRaw('SUM(CAST(F_CANT AS DECIMAL(18, 2))) AS cantidad')
            ->selectRaw('SUM(CAST(F_MONTO AS DECIMAL(18, 2))) AS importe')
            ->selectRaw('MIN(FECHA_DT) AS primera_compra, MAX(FECHA_DT) AS ultima_compra')
            ->selectRaw('COUNT(DISTINCT '.$this->fechaSql().') AS dias_compra')
            ->groupBy('F_CODBAR');

        if ($orden === 'descripcion') {
            // Resolver la descripción por EAN sin multiplicar las líneas de venta.
            $catalogo = new CatalogoMaestro;
            $tabla = $catalogo->getConnection()->getDriverName() === 'sqlsrv'
                ? $catalogo->getConnection()->getDatabaseName().'.dbo.'.$catalogo->getTable()
                : $catalogo->getTable();
            $query->selectSub($query->getConnection()->table($tabla)
                ->selectRaw("COALESCE(MAX(descripcion), 'Sin descripción en catálogo')")
                ->whereColumn('EAN', 'historial_ventas_matriz.F_CODBAR'), 'descripcion_orden');
        }
        // Orden global antes de paginar, con desempate estable por código.
        $query->orderBy($columnas[$orden], $direccion);
        if ($orden !== 'codigo') {
            $query->orderBy('F_CODBAR');
        }
        $articulos = $query->paginate($porPagina)->withQueryString();

        $codigos = $articulos->getCollection()->pluck('F_CODBAR')->filter(fn ($ean) => $ean !== null && $ean !== '')->unique()->values();
        $descripciones = $codigos->isEmpty() ? collect() : CatalogoMaestro::query()
            ->whereIn('EAN', $codigos)->select('EAN')->selectRaw('MAX(descripcion) AS descripcion')
            ->groupBy('EAN')->pluck('descripcion', 'EAN');
        $articulos->getCollection()->each(function ($articulo) use ($descripciones) {
            $articulo->descripcion = $descripciones->get($articulo->F_CODBAR, 'Sin descripción en catálogo');
        });

        return $articulos;
    }

    public function masComprados(Cliente $cliente, CarbonInterface $hasta, int $sucursal)
    {
        if (trim((string) $cliente->idtarjetaclientefrecuente) === '') return collect();

        // Conservar todos los artículos comprados, incluso los agotados.
        // Las existencias se muestran como información, sin impedir su selección.
        $articulos = $this->ventas($cliente, $hasta)
            ->where('F_CANT', '>', 0)->where('F_MONTO', '>', 0)
            ->whereNotNull('F_CODBAR')->where('F_CODBAR', '<>', '')
            ->select('F_CODBAR AS EAN')
            ->selectRaw('SUM(CAST(F_CANT AS DECIMAL(18, 2))) AS cantidad')
            ->selectRaw('COUNT(DISTINCT '.$this->fechaSql().') AS dias_compra')
            ->groupBy('F_CODBAR')->orderByDesc('cantidad')->orderByDesc('dias_compra')
            ->orderBy('F_CODBAR')->get();
        if ($articulos->isEmpty()) return collect();

        $descripciones = collect();
        $existencias = collect();
        // Consultar solo códigos comprados y en bloques para respetar el límite
        // de parámetros de SQL Server, sin una consulta por cada artículo.
        foreach ($articulos->pluck('EAN')->chunk(500) as $codigos) {
            $descripciones = $descripciones->union(CatalogoMaestro::query()->whereIn('EAN', $codigos)
                ->select('EAN')->selectRaw('MAX(descripcion) AS descripcion')->groupBy('EAN')->pluck('descripcion', 'EAN'));
            if ($sucursal > 0) {
                $existencias = $existencias->union(CatalogoGeneral::query()->whereIn('ean', $codigos)
                    ->where('id_sucursal', $sucursal)->conInventario()
                    ->select('ean')->selectRaw('MAX(inventario) AS existencias')->groupBy('ean')->pluck('existencias', 'ean'));
            }
        }
        return $articulos->map(function ($articulo) use ($descripciones, $existencias) {
            return ['EAN' => (string) $articulo->EAN,
                'descripcion' => $descripciones->get($articulo->EAN) ?: 'Sin descripción en catálogo',
                'con_inventario' => $existencias->has($articulo->EAN),
                'inventario' => (float) $existencias->get($articulo->EAN, 0),
                'en_catalogo' => $descripciones->has($articulo->EAN),
                'disponible' => $descripciones->has($articulo->EAN),
                'cantidad' => (float) $articulo->cantidad, 'dias_compra' => (int) $articulo->dias_compra];
        })->sort(function ($a, $b) {
            // Primero existencias descendentes; entre agotados, unidades compradas.
            return ($b['con_inventario'] <=> $a['con_inventario'])
                ?: ($b['inventario'] <=> $a['inventario'])
                ?: ($b['cantidad'] <=> $a['cantidad'])
                ?: ($b['dias_compra'] <=> $a['dias_compra'])
                ?: strcmp($a['EAN'], $b['EAN']);
        })->values();
    }

    public function codigosComprados(Cliente $cliente, $codigos, CarbonInterface $hasta)
    {
        $comprados = collect();
        foreach (collect($codigos)->unique()->chunk(500) as $bloque) {
            $comprados = $comprados->merge($this->ventas($cliente, $hasta)
                ->whereIn('F_CODBAR', $bloque)->where('F_CANT', '>', 0)->where('F_MONTO', '>', 0)
                ->distinct()->pluck('F_CODBAR'));
        }
        return $comprados->unique()->values();
    }

    public function resumen(Cliente $cliente, CarbonInterface $hasta): array
    {
        $resumen = $this->ventas($cliente, $hasta)
            ->selectRaw('SUM(CAST(F_MONTO AS DECIMAL(18, 2))) AS importe, MAX(FECHA_DT) AS ultima_compra')
            ->selectRaw('COUNT(DISTINCT '.$this->fechaSql().') AS dias_compra')
            ->first();
        // El mismo folio puede existir en distintas sucursales y fechas.
        $tickets = $this->ventas($cliente, $hasta)->select('id_sucursal', 'F_NUMTICKE')
            ->selectRaw($this->fechaSql().' AS fecha')
            ->groupBy('id_sucursal', 'F_NUMTICKE')->groupByRaw($this->fechaSql());
        $totalTickets = (new HistorialVenta)->getConnection()->query()->fromSub($tickets->toBase(), 'tickets')->count();

        return ['importe' => $resumen->importe ?? 0, 'ultima_compra' => $resumen->ultima_compra,
            'tickets' => $totalTickets, 'dias_compra' => (int) $resumen->dias_compra];
    }

    public function patron(Cliente $cliente, CarbonInterface $hasta, int $diasCompra): array
    {
        if ($diasCompra < 2) {
            return ['codigo' => $diasCompra === 0 ? 'sin_compras' : 'insuficiente',
                'nombre' => $diasCompra === 0 ? 'Sin compras' : 'Información insuficiente'];
        }

        // 90 días naturales, incluyendo hoy. Una familia cuenta una vez por fecha,
        // aunque haya varios artículos, tickets o sucursales ese mismo día.
        $desde = $hasta->copy()->startOfDay()->subDays(89);
        $fechas = $this->ventas($cliente, $hasta)->where('FECHA_DT', '>=', $desde)
            ->select('F_CODBAR')->selectRaw($this->fechaSql().' AS fecha')->distinct()->get();
        $familias = collect();
        foreach ($fechas->pluck('F_CODBAR')->filter()->unique()->chunk(500) as $codigos) {
            $familias = $familias->union(CatalogoMaestro::query()->whereIn('EAN', $codigos)
                ->whereNotNull('numFam')->where('numFam', '>', 0)
                ->select('EAN')->selectRaw('MAX(numFam) AS familia')->groupBy('EAN')->pluck('familia', 'EAN'));
        }
        $diasPorFamilia = [];
        foreach ($fechas as $compra) {
            $familia = $familias->get($compra->F_CODBAR);
            if ($familia !== null) {
                $diasPorFamilia[$familia][$compra->fecha] = true;
                if (count($diasPorFamilia[$familia]) >= 3) {
                    return ['codigo' => 'consecutivo', 'nombre' => 'Consecutivo', 'familia' => $familia];
                }
            }
        }

        return ['codigo' => 'aleatorio', 'nombre' => 'Aleatorio'];
    }
}
