<?php

namespace App\Http\Controllers\Ventas;

use App\Models\Pedidos\OrdenPedido;
use App\Services\Ventas\RegistrarPedidoDirecto;
use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\FrameDecorator\AbstractFrameDecorator;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TicketPedidoDirectoController
{
    public function __invoke(Request $request, int $id): Response
    {
        $usuario = $request->user();
        $puedeVer = $usuario->puede('ventas', 'sobre_pedido', 'ver');
        abort_unless($puedeVer || $usuario->puede('ventas', 'sobre_pedido', 'crear'), 403);

        $pedido = OrdenPedido::pedidosDirectosVisibles($request->user())
            // Altas sin Ver permite imprimir el comprobante propio, no consultar pedidos ajenos.
            ->when(!$puedeVer, fn ($query) => $query->where('creado_por', $usuario->getKey()))
            ->with(['clienteDirecto', 'creador', 'sucursalOrigen', 'detalles' => fn ($query) => $query->where('se_elimino', false)])
            ->findOrFail($id);

        $detalles = $pedido->detalles;
        $total = $detalles->sum('importe');
        $cumpleUmbralPublico = (int) round($total * 100) >= RegistrarPedidoDirecto::UMBRAL_PROMOCION_PUBLICO_CENTAVOS;
        $promocionVigente = RegistrarPedidoDirecto::promocionVigente();
        $html = view('ventas.pedidos-directos.ticket', [
            'pedido' => $pedido,
            'detalles' => $detalles,
            'total' => $total,
            'cumpleUmbralPublico' => $cumpleUmbralPublico,
            'promocionVigente' => $promocionVigente,
            'categoriasPublico' => (config('pedidos_directos.categorias') ?? (require config_path('pedidos_directos.php'))['categorias'])['publico'],
            'logo' => $this->logoMonocromatico(),
        ])->render();

        $puntosPorMm = 72 / 25.4;
        $papel = [0, 0, 80 * $puntosPorMm, 1000 * $puntosPorMm];
        $pdf = Pdf::loadHTML($html)->setPaper($papel);
        $finContenido = null;
        $pdf->getDomPDF()->setCallbacks([[
            'event' => 'end_frame',
            'f' => static function (AbstractFrameDecorator $frame) use (&$finContenido): void {
                if ($frame->get_node() instanceof \DOMElement && $frame->get_node()->getAttribute('id') === 'fin-ticket') {
                    $finContenido = $frame->get_position('y') + $frame->get_margin_height();
                }
            },
        ]]);
        $pdf->render();

        if ($finContenido !== null && $pdf->getDomPDF()->getCanvas()->get_page_count() === 1) {
            $papel[3] = min($papel[3], ceil($finContenido + 6 * $puntosPorMm));
            $pdf = Pdf::loadHTML($html)->setPaper($papel);
        }

        return $pdf->stream("sobre-pedido-{$pedido->folio_pedido}.pdf");
    }

    private function logoMonocromatico(): ?string
    {
        $ruta = public_path('images/logo-fp-normal.png');
        if (!is_file($ruta) || !function_exists('imagecreatefrompng')) {
            return null;
        }

        $logo = imagecreatefrompng($ruta);
        if ($logo === false) {
            return null;
        }

        imagepalettetotruecolor($logo);
        imagealphablending($logo, false);
        imagesavealpha($logo, true);
        imagefilter($logo, IMG_FILTER_COLORIZE, -255, -255, -255);

        ob_start();
        imagepng($logo);

        return 'data:image/png;base64,' . base64_encode(ob_get_clean());
    }
}
