<?php

namespace App\Services\Ventas;

use App\Models\Pedidos\OrdenPedido;
use App\Models\PersonalEmpresa;
use App\Models\TmpCatalogo;
use App\Models\CatalogoMaestro;
use App\Models\Cotizaciones\MensajeTicketSobrePedido;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegistrarPedidoDirecto
{
    public const UMBRAL_PROMOCION_PUBLICO_CENTAVOS = 30000;

    public static function promocionVigente(): bool
    {
        return MensajeTicketSobrePedido::query()->vigentes(today()->toDateString())->exists();
    }

    public function guardar(array $datos, PersonalEmpresa $operador): OrdenPedido
    {
        $sucursal = (int) $operador->sucursal_asignada;
        if ($sucursal === 0) {
            $sucursal = (int) ($datos['id_sucursal_origen'] ?? 0);
        }
        if ($sucursal <= 0) {
            throw ValidationException::withMessages([
                'sucursal' => 'Tu cuenta necesita una sucursal asignada para guardar el pedido.',
            ]);
        }

        $totalCentavos = collect($datos['articulos'])->sum(
            static fn (array $articulo): int => (int) round($articulo['precio_unitario'] * 100) * $articulo['cantidad']
        );
        if ($totalCentavos > 999999999999) {
            throw ValidationException::withMessages(['articulos' => 'El total excede el importe permitido.']);
        }

        $minimoCentavos = intdiv($totalCentavos + 1, 2);
        if ((int) round($datos['anticipo_cliente'] * 100) < $minimoCentavos) {
            throw ValidationException::withMessages([
                'anticipo_cliente' => 'El anticipo mínimo es $' . number_format($minimoCentavos / 100, 2) . '.',
            ]);
        }

        $articulos = collect($datos['articulos'])->map(function (array $articulo): array {
            $articulo['ean_consultado'] = isset($articulo['ean_consultado']) && $articulo['ean_consultado'] !== ''
                ? str_pad($articulo['ean_consultado'], 13, '0', STR_PAD_LEFT) : null;

            return $articulo;
        });
        $codigos = $articulos->pluck('ean_consultado')->filter()->unique()->values();
        $enCatalogo = $codigos->isEmpty() ? collect() : CatalogoMaestro::query()
            ->whereIn('EAN', $codigos->all())->pluck('EAN')
            ->map(fn ($ean) => trim((string) $ean))->flip();
        $requiereTemporal = $articulos->contains(fn (array $articulo) =>
            $articulo['ean_consultado'] === null || !$enCatalogo->has($articulo['ean_consultado'])
        );

        return DB::transaction(function () use ($datos, $operador, $sucursal, $articulos, $enCatalogo, $requiereTemporal): OrdenPedido {
            // Reserva la secuencia T solo cuando hay artículos sin código real encontrado en catálogo.
            if ($requiereTemporal) {
                DB::select('SELECT TOP (1) id_tmp FROM dbo.tmp_catalogo WITH (TABLOCKX, HOLDLOCK)');
            }
            $fecha = now();
            $pedido = OrdenPedido::create([
                'folio_pedido' => GenerarFolioPedido::siguiente($fecha),
                'sobre_pedido' => true,
                'id_cliente' => $datos['id_cliente'],
                'id_sucursal_origen' => $sucursal,
                'anticipo_cliente' => $datos['anticipo_cliente'],
                'status' => 2,
                'fecha_pedido' => $fecha,
                'fecha_encargo' => $datos['fecha_encargo'],
                'creado_por' => $operador->getKey(),
                'activo' => true,
            ]);

            foreach ($articulos as $articulo) {
                $descripcion = mb_strtoupper($articulo['descripcion'], 'UTF-8');
                $ean = $articulo['ean_consultado'];
                if ($ean === null || !$enCatalogo->has($ean)) {
                    $temporal = TmpCatalogo::create([
                        'ean' => TmpCatalogo::generarEan(),
                        'descripcion' => $descripcion,
                        'precio' => $articulo['precio_unitario'],
                        'creado_por' => $operador->getKey(),
                        'fecha_creacion' => $fecha,
                        'activo' => true,
                    ]);
                    $ean = $temporal->ean;
                }
                $centavos = (int) round($articulo['precio_unitario'] * 100) * $articulo['cantidad'];
                $pedido->detalles()->create([
                    'ean' => $ean,
                    'ean_consultado' => $articulo['ean_consultado'],
                    'descripcion_sobre_pedido' => $descripcion,
                    'id_convenio' => $datos['id_convenio'] ?? null,
                    'categoria_promocion' => 'otros',
                    'porcentaje_promocion' => 0,
                    'cantidad' => $articulo['cantidad'],
                    'precio_unitario' => $articulo['precio_unitario'],
                    'importe' => $centavos / 100,
                    'created_at' => $fecha,
                ]);
            }

            return $pedido;
        }, 3);
    }
}
