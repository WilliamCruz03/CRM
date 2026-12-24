<?php

declare(strict_types=1);

namespace App\Http\Controllers\Ventas;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Services\Ventas\ComprasSeguimientoComercial;
use App\Services\Ventas\GestionContactoComercial;
use App\Support\ClienteFiltro;
use Illuminate\Http\Request;

final class SeguimientoComercialController extends Controller
{
    public function index(Request $request, GestionContactoComercial $gestion)
    {
        $datos = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'per_page' => ['nullable', 'integer', 'in:5,10,15,20,50'],
            'orden' => ['nullable', 'in:id,nombre,estado,telefono'],
            'direccion' => ['nullable', 'in:asc,desc'],
        ]);
        $busqueda = trim((string) ($datos['q'] ?? ''));
        $query = ClienteFiltro::aplicarActivos(
            Cliente::query(), 'status', 'idtarjetaclientefrecuente', incluirSinTarjeta: true,
        )->select([
            'id_Cliente', 'Nombre', 'apPaterno', 'apMaterno', 'status', 'telefono1', 'telefono2',
        ]);

        // Cada palabra puede coincidir en un componente distinto del nombre.
        foreach (preg_split('/\s+/u', $busqueda, -1, PREG_SPLIT_NO_EMPTY) as $palabra) {
            $like = '%'.str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $palabra).'%';
            $query->where(function ($q) use ($like, $palabra) {
                $q->where('Nombre', 'like', $like)->orWhere('apPaterno', 'like', $like)
                    ->orWhere('apMaterno', 'like', $like)->orWhere('telefono1', 'like', $like)
                    ->orWhere('telefono2', 'like', $like);
                if (ctype_digit($palabra) && strlen($palabra) <= 10 && (float) $palabra <= 2147483647) {
                    $q->orWhere('id_Cliente', (int) $palabra);
                }
            });
        }

        $orden = $datos['orden'] ?? 'nombre';
        $direccion = $datos['direccion'] ?? 'asc';
        $columnas = ['id' => 'id_Cliente', 'nombre' => 'Nombre', 'estado' => 'status', 'telefono' => 'telefono1'];
        $query->orderBy($columnas[$orden], $direccion);
        if ($orden === 'nombre') {
            $query->orderBy('apPaterno', $direccion)->orderBy('apMaterno', $direccion);
        }
        if ($orden !== 'id') {
            $query->orderBy('id_Cliente');
        }
        $clientes = $query->paginate((int) ($datos['per_page'] ?? 15))->withQueryString();
        $estados = $gestion->estados($clientes->getCollection()->pluck('id_Cliente'));
        foreach ($clientes as $cliente) {
            $cliente->setRelation('contactoComercial', $estados->get($cliente->id_Cliente));
        }

        if ($request->ajax()) {
            return response()->json(['html' => view('ventas.seguimiento-comercial.partials.clientes', compact('clientes'))->render()]);
        }

        return view('ventas.seguimiento-comercial.index', compact('clientes'));
    }

    public function show(Request $request, int $cliente, ComprasSeguimientoComercial $compras, GestionContactoComercial $gestion)
    {
        $datos = $request->validate([
            'per_page' => ['nullable', 'integer', 'in:5,10,15,20,50'],
            'orden' => ['nullable', 'in:codigo,descripcion,cantidad,importe,dias_compra,primera_compra,ultima_compra'],
            'direccion' => ['nullable', 'in:asc,desc'],
        ]);
        $cliente = ClienteFiltro::aplicarActivos(
            Cliente::query(), 'status', 'idtarjetaclientefrecuente', incluirSinTarjeta: true,
        )->findOrFail($cliente);
        $hasta = today();
        $articulos = $compras->articulos(
            $cliente, $hasta, (int) ($datos['per_page'] ?? 15),
            $datos['orden'] ?? 'ultima_compra', $datos['direccion'] ?? 'desc',
        );

        if ($request->ajax()) {
            return response()->json(['html' => view('ventas.seguimiento-comercial.partials.compras', compact('articulos'))->render()]);
        }

        $resumen = $compras->resumen($cliente, $hasta);
        $patron = $compras->patron($cliente, $hasta, $resumen['dias_compra']);
        $contactosDisponibles = $gestion->disponible();
        $contacto = $gestion->contacto((int) $cliente->id_Cliente);
        $historialContacto = $gestion->historial($contacto);
        $anotacionesContacto = $contactosDisponibles ? $gestion->anotaciones($contacto) : null;
        $preferencias = $contactosDisponibles ? $gestion->preferencias() : collect();
        $resultadosContacto = $contactosDisponibles ? $gestion->resultados() : collect();
        $nombresResultados = $contactosDisponibles ? $gestion->nombresResultados() : collect();
        $preferenciasCliente = $contactosDisponibles ? $gestion->preferenciasCliente() : collect();
        $puedeContactar = $request->user()->puede('ventas', 'seguimiento_comercial', 'crear');
        $puedePrepararContacto = $puedeContactar && $contactosDisponibles && $gestion->puedePreparar($contacto);

        return view('ventas.seguimiento-comercial.show', compact('cliente', 'articulos', 'resumen', 'hasta',
            'patron', 'contactosDisponibles', 'contacto', 'historialContacto', 'anotacionesContacto', 'preferencias', 'resultadosContacto', 'nombresResultados', 'preferenciasCliente', 'puedePrepararContacto', 'puedeContactar'));
    }
}
