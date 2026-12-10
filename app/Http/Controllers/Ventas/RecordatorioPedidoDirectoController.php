<?php

namespace App\Http\Controllers\Ventas;

use App\Http\Controllers\Controller;
use App\Models\PersonalEmpresa;
use App\Models\Pedidos\OrdenPedido;
use App\Models\Pedidos\OrdenPedidoDetalle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class RecordatorioPedidoDirectoController extends Controller
{
    private const RESUMEN_VACIO = ['pendientes' => 0, 'por_entregar' => 0, 'parciales' => 0, 'sin_inventario' => 0, 'folios' => []];

    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->user()->puede('ventas', 'pedidos_anticipo', 'ver'), 403);
        $sucursal = (int) $request->user()->sucursal_asignada;
        if ($sucursal <= 0) {
            return response()->json(self::RESUMEN_VACIO)->header('Cache-Control', 'no-store');
        }

        $cache = Cache::store('file');
        $clave = 'crm_pedidos_inventario_v3_sucursal_'.$sucursal;
        $datos = $cache->get($clave);
        if ($datos === null) {
            $datos = $cache->lock($clave.'_consulta', 60)->get(function () use ($cache, $clave, $request) {
                return $cache->remember($clave, 240, fn () => $this->consultar($request->user()));
            });
        }

        if ($datos === false) {
            return response()->json(['message' => 'La consulta de inventario está en curso.'], 503)
                ->header('Retry-After', '1800')->header('Cache-Control', 'no-store');
        }

        return response()->json($datos)->header('Cache-Control', 'no-store');
    }

    private function consultar(PersonalEmpresa $usuario): array
    {
        // Sobre pedidos activos y visibles para la sucursal del usuario, solo en proceso (status 2).
        $pedidos = OrdenPedido::pedidosDirectosVisibles($usuario)
            ->where('status', 2)->select('id_pedido', 'id_sucursal_origen', 'folio_pedido');

        // Parte de los pedidos filtrados y obtiene sus detalles vigentes.
        $conexion = (new OrdenPedidoDetalle)->getConnection();
        $detalles = $conexion->query()->fromSub($pedidos->toBase(), 'pedido')
            ->join('orden_pedido_detalle as detalle', 'detalle.id_pedido', '=', 'pedido.id_pedido')
            ->where('detalle.se_elimino', false)
            ->select('pedido.id_pedido', 'pedido.folio_pedido', 'pedido.id_sucursal_origen', 'detalle.id_detalle_pedido')
            // El código real capturado tiene prioridad sobre el EAN asociado al detalle.
            ->selectRaw("COALESCE(NULLIF(LTRIM(RTRIM(detalle.ean_consultado)), ''), LTRIM(RTRIM(detalle.ean))) AS codigo");
        // Solo obtiene el nombre configurado de la base; no ejecuta una consulta al catálogo.
        $tablaInventario = DB::connection('sqlsrvM')->getDatabaseName().'.dbo.catalogo_general';

        $disponibilidad = $conexion->query()->fromSub($detalles, 'pendiente')
            // Coincidencia exacta por código y sucursal; no se consulta tmp_catalogo ni descripciones.
            ->leftJoin($tablaInventario.' as inventario', function ($join) {
                $join->on('inventario.id_sucursal', '=', 'pendiente.id_sucursal_origen')
                    // Normaliza solo el código del pedido, dejando intacta la columna del catálogo.
                    ->whereRaw("inventario.ean = RIGHT('0000000000000' + pendiente.codigo, 13)")
                    ->whereRaw('LEN(pendiente.codigo) BETWEEN 1 AND 13')
                    ->whereRaw("pendiente.codigo NOT LIKE '%[^0-9]%'")
                    ->where('inventario.inventario', '>', 0);
            })
            // LEFT JOIN conserva los artículos sin inventario y los temporales como no comprobados.
            // MAX evita duplicar un detalle si hay varias coincidencias en el catálogo.
            ->groupBy('pendiente.id_pedido', 'pendiente.folio_pedido', 'pendiente.id_detalle_pedido')
            ->select('pendiente.id_pedido', 'pendiente.folio_pedido')
            ->selectRaw('MAX(CASE WHEN inventario.ean IS NOT NULL THEN 1 ELSE 0 END) AS disponible');

        $porPedido = $conexion->query()->fromSub($disponibilidad, 'articulo')
            ->groupBy('articulo.id_pedido', 'articulo.folio_pedido')
            ->select('articulo.id_pedido', 'articulo.folio_pedido')
            ->selectRaw('COUNT(*) AS total, SUM(articulo.disponible) AS disponibles');

        $etiqueta = "pedido.folio_pedido + ' - ' + CASE WHEN pedido.disponibles = pedido.total THEN 'PEDIDO POR ENTREGAR' ELSE 'PEDIDO POR ENTREGAR PARCIALMENTE' END";
        // Una sola fila de resumen; solo se incluyen folios cuando hay uno o dos pedidos disponibles.
        $resumen = $conexion->query()->fromSub($porPedido, 'pedido')
            ->selectRaw('SUM(CASE WHEN disponibles > 0 THEN 1 ELSE 0 END) AS pendientes')
            ->selectRaw('SUM(CASE WHEN disponibles = total THEN 1 ELSE 0 END) AS por_entregar')
            ->selectRaw('SUM(CASE WHEN disponibles > 0 AND disponibles < total THEN 1 ELSE 0 END) AS parciales')
            ->selectRaw('SUM(CASE WHEN disponibles = 0 THEN 1 ELSE 0 END) AS sin_inventario')
            ->selectRaw("MIN(CASE WHEN disponibles > 0 THEN $etiqueta END) AS primero, MAX(CASE WHEN disponibles > 0 THEN $etiqueta END) AS ultimo")
            ->first();

        return [
            'pendientes' => (int) $resumen->pendientes,
            'por_entregar' => (int) $resumen->por_entregar,
            'parciales' => (int) $resumen->parciales,
            'sin_inventario' => (int) $resumen->sin_inventario,
            'folios' => $resumen->pendientes > 0 && $resumen->pendientes <= 2
                ? array_values(array_unique(array_filter([$resumen->primero, $resumen->ultimo]))) : [],
        ];
    }

}
