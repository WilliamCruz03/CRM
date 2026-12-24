<?php

declare(strict_types=1);

namespace App\Services\Reportes;

use App\Models\Cliente;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

final class ClientesPorArticulo
{
    public function ventas(Builder $query, string $inicio, string $fin): Builder
    {
        return $query->ventasValidas()->entreDiasCompletos($inicio, $fin)
            ->where('F_MONTO', '>', 0)->where('F_CANT', '>', 0);
    }

    public function tickets(Builder $ventas): QueryBuilder
    {
        $fecha = $ventas->getConnection()->getDriverName() === 'sqlite'
            ? 'date(FECHA_DT)' : 'CAST(FECHA_DT AS date)';
        return $ventas->toBase()->select('id_sucursal', 'F_NUMCAJA', 'F_NUMTICKE')
            ->selectRaw($fecha.' AS fecha')
            ->groupBy('id_sucursal', 'F_NUMCAJA', 'F_NUMTICKE')
            ->groupByRaw($fecha);
    }

    public function lineasDeTickets(Builder $ventas, QueryBuilder $tickets): Builder
    {
        $finDia = $ventas->getConnection()->getDriverName() === 'sqlite'
            ? "datetime(tk.fecha, '+1 day')" : 'DATEADD(day, 1, tk.fecha)';
        return $ventas->joinSub($tickets, 'tk', function ($join) use ($finDia) {
            $join->on('historial_ventas_matriz.id_sucursal', '=', 'tk.id_sucursal')
                ->on('historial_ventas_matriz.F_NUMTICKE', '=', 'tk.F_NUMTICKE')
                ->whereRaw('(historial_ventas_matriz.F_NUMCAJA = tk.F_NUMCAJA OR (historial_ventas_matriz.F_NUMCAJA IS NULL AND tk.F_NUMCAJA IS NULL))')
                ->whereRaw('historial_ventas_matriz.FECHA_DT >= tk.fecha')
                ->whereRaw('historial_ventas_matriz.FECHA_DT < '.$finDia);
        });
    }

    public function resumen(Builder $ventas): QueryBuilder
    {
        // Reducir primero las líneas a tickets del artículo, antes de unir los catálogos.
        $tickets = $this->tickets($ventas)
            ->selectRaw("NULLIF(LTRIM(RTRIM(IDCLIENTE)), '') AS tarjeta")
            ->selectRaw('SUM(CAST(F_MONTO AS DECIMAL(18,2))) AS monto')
            ->groupByRaw("NULLIF(LTRIM(RTRIM(IDCLIENTE)), '')");
        $conexion = $ventas->getConnection();
        $resumen = $conexion->query()->fromSub($tickets, 't')
            ->select('tarjeta', 'id_sucursal')
            ->selectRaw('COUNT(*) AS compras, COUNT(DISTINCT fecha) AS dias_unicos')
            ->selectRaw('SUM(monto) AS monto_total, MIN(fecha) AS primera_compra, MAX(fecha) AS ultima_compra')
            ->groupBy('tarjeta', 'id_sucursal');
        $matriz = $conexion->getDriverName() === 'sqlsrv' ? 'fp_central_matriz.dbo.' : '';
        return $conexion->query()->fromSub($resumen, 'r')
            ->leftJoin($matriz.'catalogo_cliente_maestro as c', function ($join) {
                $join->on('r.tarjeta', '=', 'c.idtarjetaclientefrecuente')
                    ->where('r.tarjeta', '<>', '0000000007295');
            })
            ->leftJoin($matriz.'sucursales as s', 'r.id_sucursal', '=', 's.id_sucursal')
            ->where(fn ($q) => $q->whereNull('c.id_Cliente')->orWhereIn('c.status', Cliente::getActiveStatuses()))
            ->select('r.*', 'c.id_Cliente')
            ->selectRaw('r.tarjeta AS idtarjetaclientefrecuente')
            ->selectRaw("CASE WHEN r.tarjeta IS NULL OR r.tarjeta = '0000000007295' THEN 1 ELSE 0 END AS no_identificado")
            ->selectRaw("CASE WHEN r.tarjeta IS NULL OR r.tarjeta = '0000000007295' THEN 'CLIENTE NO IDENTIFICADO'
                WHEN c.id_Cliente IS NULL THEN 'CLIENTE SIN CATÁLOGO'
                ELSE LTRIM(RTRIM(CONCAT(c.Nombre, ' ', c.apPaterno, ' ', c.apMaterno))) END AS nombre_cliente")
            ->selectRaw("COALESCE(NULLIF(c.telefono1, ''), c.telefono2) AS telefono")
            ->selectRaw("COALESCE(s.nombre, '—') AS sucursal");
    }

    public static function claveTicket($ticket): string
    {
        return json_encode([(string) $ticket->id_sucursal, substr((string) $ticket->FECHA_DT, 0, 10),
            (string) $ticket->F_NUMCAJA, (string) $ticket->F_NUMTICKE]);
    }
}
