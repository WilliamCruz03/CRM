<?php

declare(strict_types=1);

namespace App\Http\Controllers\Ventas;

use App\Http\Controllers\Controller;
use App\Models\CatalogoMaestro;
use App\Models\Cliente;
use App\Services\Ventas\GestionContactoComercial;
use App\Services\Ventas\ComprasSeguimientoComercial;
use App\Services\Ventas\InventarioContactoComercial;
use App\Services\Ventas\PieMensajeContacto;
use App\Support\ClienteFiltro;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ContactoComercialController extends Controller
{
    private function cliente(int $id): Cliente
    {
        return ClienteFiltro::aplicarActivos(Cliente::query(), 'status', 'idtarjetaclientefrecuente', incluirSinTarjeta: true)->findOrFail($id);
    }

    public function create(int $cliente, GestionContactoComercial $gestion, PieMensajeContacto $pies, ComprasSeguimientoComercial $compras)
    {
        $cliente = $this->cliente($cliente);
        if (!$gestion->disponible()) {
            return redirect()->route('ventas.seguimiento-comercial.show', ['cliente' => $cliente->id_Cliente]);
        }
        $contacto = $gestion->contacto((int) $cliente->id_Cliente);
        if (!$gestion->puedePreparar($contacto)) {
            return redirect()->route('ventas.seguimiento-comercial.show', ['cliente' => $cliente->id_Cliente]);
        }

        $nuevoContacto = $contacto && $contacto->estado === 'confirmado';
        $articulosSeleccionados = $nuevoContacto ? collect() : $gestion->articulos($contacto);
        if ($nuevoContacto) {
            $contacto = clone $contacto;
            foreach (['mensaje', 'mensaje_base', 'tipo', 'id_plantilla', 'preparado_por'] as $campo) $contacto->{$campo} = null;
        }

        $sucursalMensajeId = (int) auth()->user()->sucursal_asignada !== 0
            ? (int) auth()->user()->sucursal_asignada : ($nuevoContacto ? null : $pies->sucursalAnterior($contacto));

        return view('ventas.seguimiento-comercial.contacto', [
            'cliente' => $cliente, 'contacto' => $contacto,
            'articulosSeleccionados' => $articulosSeleccionados, 'telefonos' => $gestion->telefonos($cliente),
            'nuevoContacto' => $nuevoContacto,
            'masComprados' => $compras->masComprados($cliente, now(), (int) $sucursalMensajeId),
            'configPie' => $pies->configuracion(), 'colaboradorMensaje' => $pies->nombreColaborador(auth()->user()),
            'sucursalesMensaje' => $pies->sucursales(),
            'sucursalMensajeId' => $sucursalMensajeId,
            'plantillas' => $gestion->plantillas(), 'preferencias' => $gestion->preferencias(),
        ]);
    }

    public function masComprados(Request $request, int $cliente, ComprasSeguimientoComercial $compras, InventarioContactoComercial $inventario)
    {
        $datos = $request->validate(['id_sucursal_mensaje' => ['nullable', 'integer', 'min:1']]);
        $cliente = $this->cliente($cliente); // Mantener ClienteFiltro también en la consulta AJAX.
        $sucursal = $inventario->sucursal($request->user(), isset($datos['id_sucursal_mensaje']) ? (int) $datos['id_sucursal_mensaje'] : null);
        return response()->json(['articulos' => $compras->masComprados($cliente, now(), $sucursal)]);
    }

    public function articulos(Request $request, InventarioContactoComercial $inventario)
    {
        $datos = $request->validate(['q' => ['required', 'string', 'min:3', 'max:150'],
            'id_sucursal_mensaje' => ['nullable', 'integer', 'min:1']], [
            'q.required' => 'Escribe un código o descripción.', 'q.min' => 'Escribe al menos 3 caracteres.',
            'q.max' => 'La búsqueda no puede superar los 150 caracteres.',
        ]);
        $termino = trim($datos['q']);
        if (mb_strlen($termino) < 3) {
            return response()->json(['articulos' => []]);
        }
        $sucursal = $inventario->sucursal($request->user(), isset($datos['id_sucursal_mensaje']) ? (int) $datos['id_sucursal_mensaje'] : null);
        $query = InventarioContactoComercial::aplicar(CatalogoMaestro::query(), 'catalogo_maestro.EAN', $sucursal)
            ->whereNotNull('EAN')->where('EAN', '<>', '');
        if (ctype_digit($termino)) {
            // Un código completo se resuelve por igualdad; evitar búsqueda por
            // prefijo y ordenamiento de descripciones sobre otros artículos.
            if (strlen($termino) >= 13) {
                return response()->json(['articulos' => $query->where('EAN', $termino)
                    ->select('EAN')->selectRaw('MAX(descripcion) AS descripcion')->groupBy('EAN')->limit(1)->get()]);
            }
            $query->where(function ($q) use ($termino) {
                $q->where('EAN', str_pad($termino, 13, '0', STR_PAD_LEFT))->orWhere('EAN', 'like', $termino.'%');
            });
        } else {
            foreach (preg_split('/\s+/u', $termino, -1, PREG_SPLIT_NO_EMPTY) as $palabra) {
                $query->where('descripcion', 'like', '%'.str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $palabra).'%');
            }
        }
        $articulos = $query->select('EAN')->selectRaw('MAX(descripcion) AS descripcion')
            ->groupBy('EAN')->orderBy('descripcion')->orderBy('EAN')->limit(20)->get();
        return response()->json(['articulos' => $articulos]);
    }

    public function store(Request $request, int $cliente, GestionContactoComercial $gestion)
    {
        $gestion->requerirTablas();
        $datos = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(GestionContactoComercial::TIPOS))],
            'telefono_campo' => ['required', Rule::in(['telefono1', 'telefono2'])],
            'mensaje_base' => ['required', 'string', 'max:3000'],
            'anotacion' => ['prohibited'],
            'articulos' => ['present', 'array'],
            'articulos.*' => ['required', 'string', 'max:50', 'distinct'],
            'id_plantilla' => ['nullable', 'integer', 'min:1'],
            'id_preferencia' => ['nullable', 'integer', 'min:1'],
            'version' => ['required', 'integer', 'min:0'],
            'id_sucursal_mensaje' => ['nullable', 'integer', 'min:1'],
            'pie_version' => ['nullable', 'string', 'size:64'],
        ], [
            'tipo.required' => 'Selecciona el tipo de contacto.', 'tipo.in' => 'Selecciona un tipo de contacto válido.',
            'telefono_campo.required' => 'Selecciona un teléfono para WhatsApp.', 'telefono_campo.in' => 'Selecciona un teléfono del cliente.',
            'mensaje_base.required' => 'Escribe el mensaje para el cliente.', 'mensaje_base.max' => 'El mensaje no puede superar los 3000 caracteres.',
            'anotacion.prohibited' => 'Guarda las notas desde Agregar anotación en la ficha del cliente. Recarga la página si todavía ves el campo anterior.',
            'articulos.*.distinct' => 'No repitas artículos en la selección.',
        ]);
        $contacto = $gestion->preparar($this->cliente($cliente), $request->user(), $datos);
        return response()->json(['message' => 'Mensaje preparado. Confirma el envío después de enviarlo en WhatsApp.',
            'version' => $contacto->version, 'telefono' => $contacto->telefono_destino, 'mensaje' => $contacto->mensaje,
            'mensaje_base' => $contacto->mensaje_base, 'pie_mensaje' => $contacto->pie_mensaje]);
    }

    public function confirmar(Request $request, int $cliente, GestionContactoComercial $gestion)
    {
        $datos = $request->validate(['version' => ['required', 'integer', 'min:1']]);
        $gestion->confirmar($this->cliente($cliente), $request->user(), (int) $datos['version']);
        return response()->json(['message' => 'Envío confirmado. El cliente queda marcado como contactado.',
            'url' => route('ventas.seguimiento-comercial.show', ['cliente' => $cliente])]);
    }

    public function resultado(Request $request, int $cliente, GestionContactoComercial $gestion)
    {
        $datos = $request->validate([
            'resultado' => ['required', Rule::in(array_keys(GestionContactoComercial::RESULTADOS))],
            'preferencia_contacto' => ['nullable', Rule::in(array_keys(GestionContactoComercial::PREFERENCIAS_CLIENTE))],
            'anotacion' => ['prohibited'],
            'id_preferencia' => ['nullable', 'integer', 'min:1'],
            'version' => ['required', 'integer', 'min:0'],
        ], [
            'resultado.required' => 'Selecciona un resultado.', 'resultado.in' => 'Selecciona un resultado válido.',
            'preferencia_contacto.in' => 'Selecciona una preferencia válida del listado.',
            'anotacion.prohibited' => 'Guarda las notas desde Agregar anotación en la ficha del cliente. Recarga la página si todavía ves el campo anterior.',
        ]);
        $gestion->resultado($this->cliente($cliente), $request->user(), $datos);
        return response()->json(['message' => 'Resultado y preferencia guardados.',
            'url' => route('ventas.seguimiento-comercial.show', ['cliente' => $cliente])]);
    }
    public function anotaciones(Request $request, int $cliente, GestionContactoComercial $gestion)
    {
        $gestion->requerirTablas();
        $request->validate(['anotaciones_page' => ['nullable', 'integer', 'min:1']]);
        $cliente = $this->cliente($cliente);
        $anotacionesContacto = $gestion->anotaciones($gestion->contacto((int) $cliente->id_Cliente));
        return response()->json(['html' => view('ventas.seguimiento-comercial.partials.anotaciones-listado', compact('anotacionesContacto'))->render()]);
    }

    public function guardarAnotacion(Request $request, int $cliente, GestionContactoComercial $gestion)
    {
        $gestion->requerirTablas();
        $datos = $request->validate(['anotacion' => ['required', 'string', 'min:3', 'max:2000']], [
            'anotacion.required' => 'Escribe una anotación.', 'anotacion.min' => 'La anotación debe tener al menos 3 caracteres.',
            'anotacion.max' => 'La anotación no puede superar los 2000 caracteres.',
        ]);
        $cliente = $this->cliente($cliente);
        $gestion->anotar($cliente, $request->user(), $datos['anotacion']);
        $request->query->set('anotaciones_page', 1);
        $anotacionesContacto = $gestion->anotaciones($gestion->contacto((int) $cliente->id_Cliente));
        return response()->json(['message' => 'Anotación guardada.',
            'html' => view('ventas.seguimiento-comercial.partials.anotaciones-listado', compact('anotacionesContacto'))->render()]);
    }

    public function configurarPie(Request $request, PieMensajeContacto $pies)
    {
        abort_unless(in_array($request->user()->sucursal_asignada, [0, '0'], true), 403);
        $datos = $request->validate(['activo' => ['required', 'boolean']]);
        return response()->json(['message' => 'Configuración del pie actualizada para todas las sucursales.',
            'configuracion' => $pies->activar($request->user(), (bool) $datos['activo'])]);
    }

}
