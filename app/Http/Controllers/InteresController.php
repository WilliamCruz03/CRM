<?php

namespace App\Http\Controllers;

use App\Support\OrdenListado;

use App\Models\Interes;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class InteresController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): View|JsonResponse
    {
        $puedeVer = auth()->user()->puede('clientes', 'intereses', 'ver');
        $puedeCrear = auth()->user()->puede('clientes', 'intereses', 'crear');

        // Si no tiene ni ver ni crear, mostrar 403
        if (!$puedeVer && !$puedeCrear) {
            abort(403, 'No tienes permiso para acceder a este módulo');
        }

        // ---------------------------------------------------
        // PER_PAGE: validar contra whitelist
        // ---------------------------------------------------
        $perPagePermitidos = [5, 10, 15, 20, 50];
        $perPage = (int) $request->input('per_page', 15);
        if (!in_array($perPage, $perPagePermitidos, true)) {
            $perPage = 15;
        }

        // Ordenar alfabéticamente por Descripcion
        $termino = trim((string) $request->input('q', ''));
        $intereses = Interes::when($termino !== '', fn ($query) => $query->where('Descripcion', 'like', '%' . $termino . '%'))
            ->orderBy('Descripcion', 'asc')->tap(fn ($query) => OrdenListado::aplicar($query, $request, 'intereses'))->paginate($perPage);

        // Preservar TODOS los parámetros actuales en los links de paginación
        $intereses->appends($request->query());

        $permisos = [
            'ver' => $puedeVer,
            'crear' => $puedeCrear,
            'editar' => auth()->user()->puede('clientes', 'intereses', 'editar'),
            'eliminar' => auth()->user()->puede('clientes', 'intereses', 'eliminar'),
        ];

        if ($request->ajax()) {
            abort_unless($puedeVer, 403);
            return response()->json(['html' => view('clientes.intereses.partials.tabla', [
                'intereses' => $intereses, 'puedeCrear' => $puedeCrear,
                'puedeEditar' => $permisos['editar'], 'puedeEliminar' => $permisos['eliminar'],
            ])->render()]);
        }

        return view('clientes.intereses.index', compact('intereses', 'permisos'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): JsonResponse
    {
        // Verificar permiso de CREAR
        if (!auth()->user()->puede('clientes', 'intereses', 'crear')) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permiso para crear intereses'
            ], 403);
        }
        
        $validated = $request->validate([
            'Descripcion' => 'required|string|max:100'
        ]);

        $descripcion = strtoupper(trim($validated['Descripcion']));

        // Verificar si ya existe un interés con esa descripción
        $existe = Interes::where('Descripcion', $descripcion)->exists();
        
        if ($existe) {
            return response()->json([
                'success' => false,
                'message' => "El interés '{$descripcion}' ya está registrado en el sistema"
            ], 422);
        }

        try {
            $interes = Interes::create([
                'Descripcion' => $descripcion,
                'fecha_creacion' => now()
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Interés creado correctamente',
                'data' => $interes
            ]);
        } catch (\Exception $e) {
            \Log::error('Error al crear interés: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al crear el interés. Intente nuevamente.'
            ], 500);
        }
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(int $id): JsonResponse
    {
        // Verificar permiso de EDITAR
        if (!auth()->user()->puede('clientes', 'intereses', 'editar')) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permiso para editar intereses'
            ], 403);
        }
        
        $interes = Interes::findOrFail($id);
        
        return response()->json([
            'success' => true,
            'data' => [
                'id_interes' => $interes->id_interes,
                'Descripcion' => $interes->Descripcion
            ]
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        // Verificar permiso de EDITAR
        if (!auth()->user()->puede('clientes', 'intereses', 'editar')) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permiso para editar intereses'
            ], 403);
        }
        
        $interes = Interes::findOrFail($id);

        $validated = $request->validate([
            'Descripcion' => 'required|string|max:100'
        ]);

        $descripcion = strtoupper(trim($validated['Descripcion']));

        // Verificar si ya existe otro interés con esa descripción (excluyendo el actual)
        $existe = Interes::where('Descripcion', $descripcion)
                        ->where('id_interes', '!=', $id)
                        ->exists();
        
        if ($existe) {
            return response()->json([
                'success' => false,
                'message' => "El interés '{$descripcion}' ya está registrado en el sistema"
            ], 422);
        }

        try {
            $interes->update([
                'Descripcion' => $descripcion
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Interés actualizado correctamente',
                'data' => $interes
            ]);
        } catch (\Exception $e) {
            \Log::error('Error al actualizar interés: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar el interés. Intente nuevamente.'
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(int $id): JsonResponse
    {
        // Verificar permiso de ELIMINAR
        if (!auth()->user()->puede('clientes', 'intereses', 'eliminar')) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permiso para eliminar intereses'
            ], 403);
        }
        
        $interes = Interes::findOrFail($id);
        $interes->delete();

        return response()->json([
            'success' => true,
            'message' => 'Interés eliminado correctamente'
        ]);
    }
}
