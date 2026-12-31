<?php

namespace App\Http\Controllers;

use App\Support\OrdenListado;

use App\Models\Patologia;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class EnfermedadController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): View|JsonResponse
    {
        $puedeVer = auth()->user()->puede('clientes', 'enfermedades', 'ver');
        $puedeCrear = auth()->user()->puede('clientes', 'enfermedades', 'crear');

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

        $termino = trim((string) $request->input('q', ''));
        $patologias = Patologia::when($termino !== '', fn ($query) => $query->where('descripcion', 'like', '%' . $termino . '%'))
            ->orderBy('descripcion', 'asc')->tap(fn ($query) => OrdenListado::aplicar($query, $request, 'patologias'))->paginate($perPage);

        // Preservar TODOS los parámetros actuales en los links de paginación
        $patologias->appends($request->query());

        $permisos = [
            'ver' => $puedeVer,
            'crear' => $puedeCrear,
            'editar' => auth()->user()->puede('clientes', 'enfermedades', 'editar'),
            'eliminar' => auth()->user()->puede('clientes', 'enfermedades', 'eliminar'),
        ];

        if ($request->ajax()) {
            abort_unless($puedeVer, 403);
            return response()->json(['html' => view('clientes.enfermedades.partials.tabla', [
                'patologias' => $patologias, 'puedeCrear' => $puedeCrear,
                'puedeEditar' => $permisos['editar'], 'puedeEliminar' => $permisos['eliminar'],
            ])->render()]);
        }

        return view('clientes.enfermedades.index', compact('patologias', 'permisos'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): JsonResponse
    {
        // Verificar permiso de CREAR
        if (!auth()->user()->puede('clientes', 'enfermedades', 'crear')) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permiso para crear enfermedades'
            ], 403);
        }
        
        $validated = $request->validate([
            'descripcion' => 'required|string|max:255'
        ]);

        $descripcion = strtoupper(trim($validated['descripcion']));

        // Verificar si ya existe una patología con esa descripción
        $existe = Patologia::where('descripcion', $descripcion)->exists();
        
        if ($existe) {
            return response()->json([
                'success' => false,
                'message' => "La patología '{$descripcion}' ya está registrada en el sistema"
            ], 422);
        }

        try {
            $patologia = Patologia::create([
                'descripcion' => $descripcion,
                'fecha_creacion' => now()
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Patología creada correctamente',
                'data' => $patologia
            ]);
        } catch (\Exception $e) {
            \Log::error('Error al crear patología: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al crear la patología. Intente nuevamente.'
            ], 500);
        }
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(int $id): JsonResponse
    {
        // Verificar permiso de EDITAR
        if (!auth()->user()->puede('clientes', 'enfermedades', 'editar')) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permiso para editar enfermedades'
            ], 403);
        }
        
        try {
            $patologia = Patologia::findOrFail($id);
            
            return response()->json([
                'success' => true,
                'data' => [
                    'id_patologia' => $patologia->id_patologia,
                    'descripcion' => $patologia->descripcion
                ]
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'La patología que intentas editar no existe'
            ], 404);
        } catch (\Exception $e) {
            \Log::error('Error al cargar patología para editar: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al cargar los datos de la patología'
            ], 500);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        if (!auth()->user()->puede('clientes', 'enfermedades', 'editar')) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permiso para editar enfermedades'
            ], 403);
        }
        
        $patologia = Patologia::findOrFail($id);

        $validated = $request->validate([
            'descripcion' => 'required|string|max:255'
        ]);

        $descripcion = strtoupper(trim($validated['descripcion']));

        // Verificar si ya existe otra patología con esa descripción (excluyendo la actual)
        $existe = Patologia::where('descripcion', $descripcion)
                        ->where('id_patologia', '!=', $id)
                        ->exists();
        
        if ($existe) {
            return response()->json([
                'success' => false,
                'message' => "La patología '{$descripcion}' ya está registrada en el sistema"
            ], 422);
        }

        try {
            $patologia->update([
                'descripcion' => $descripcion
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Patología actualizada correctamente',
                'data' => $patologia
            ]);
        } catch (\Exception $e) {
            \Log::error('Error al actualizar patología: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar la patología. Intente nuevamente.'
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(int $id): JsonResponse
    {
        // Verificar permiso de ELIMINAR
        if (!auth()->user()->puede('clientes', 'enfermedades', 'eliminar')) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permiso para eliminar enfermedades'
            ], 403);
        }
        
        $patologia = Patologia::findOrFail($id);
        
        $usos = \DB::table('crm_patologia_asociada')
                  ->where('patologia', $patologia->descripcion)
                  ->count();
        
        if ($usos > 0) {
            return response()->json([
                'success' => false,
                'message' => 'No se puede eliminar porque está asociada a ' . $usos . ' cliente(s)'
            ], 422);
        }

        $patologia->delete();

        return response()->json([
            'success' => true,
            'message' => 'Patología eliminada correctamente'
        ]);
    }

    /**
     * Get all diseases for select (AJAX)
     */
    public function getTodas(): JsonResponse
    {
        $patologias = Patologia::orderBy('id_patologia', 'asc')->get(['id_patologia', 'descripcion']);
        
        return response()->json([
            'success' => true,
            'data' => $patologias
        ]);
    }
}
