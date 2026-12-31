<?php

namespace App\Http\Controllers;

use App\Support\OrdenListado;

use App\Models\PersonalEmpresa;
use App\Models\DashboardPreferencia;
use App\Models\PermisoGranular;
use App\Models\Sucursal;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use Illuminate\Support\Facades\Hash;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;

class UsuarioController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): View|JsonResponse
    {
        $puedeVer = auth()->user()->puede('seguridad', 'usuarios', 'ver');
        $puedeCrear = auth()->user()->puede('seguridad', 'usuarios', 'crear');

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

        $usuarios = PersonalEmpresa::where('Activo', $request->boolean('inactivos') ? 0 : 1)
            ->when(trim((string) $request->input('q', '')) !== '', function ($query) use ($request) {
                $termino = trim((string) $request->input('q'));
                $query->where(function ($q) use ($termino) {
                    $q->whereRaw("CONCAT(Nombre, ' ', COALESCE(ApPaterno, ''), ' ', COALESCE(ApMaterno, '')) LIKE ?", ["%{$termino}%"])
                        ->orWhereRaw("CONCAT(Nombre, ' ', COALESCE(ApMaterno, '')) LIKE ?", ["%{$termino}%"])
                        ->orWhereRaw("CONCAT(COALESCE(ApPaterno, ''), ' ', COALESCE(ApMaterno, '')) LIKE ?", ["%{$termino}%"]);
                    foreach (['Nombre', 'ApPaterno', 'ApMaterno', 'usuario', 'TelefonoMovil', 'TelefonoFijo', 'contacto', 'id_personal_empresa'] as $campo) {
                        $q->orWhere($campo, 'LIKE', "%{$termino}%");
                    }
                });
            })
            ->orderBy('Nombre', 'asc')
            ->orderBy('ApPaterno', 'asc')
            ->tap(fn ($query) => OrdenListado::aplicar($query, $request, 'seguridad'))
            ->paginate($perPage);

        // Preservar TODOS los parámetros actuales en los links de paginación
        $usuarios->appends($request->query());

        $permisos = [
            'ver' => $puedeVer,
            'crear' => $puedeCrear,
            'editar' => auth()->user()->puede('seguridad', 'usuarios', 'editar'),
            'eliminar' => auth()->user()->puede('seguridad', 'usuarios', 'eliminar'),
        ];

        if ($request->ajax()) {
            abort_unless($puedeVer, 403);
            return response()->json(['html' => view('seguridad.usuarios.partials.tabla', [
                'usuarios' => $usuarios, 'permisos' => $permisos, 'puedeVer' => $puedeVer, 'puedeCrear' => $puedeCrear,
                'puedeEditar' => $permisos['editar'], 'puedeEliminar' => $permisos['eliminar'],
            ])->render()]);
        }

        return view('seguridad.usuarios.index', compact('usuarios', 'permisos'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): JsonResponse
    {
        // Verificar permiso de creación de usuarios
        if (!auth()->user()->puede('seguridad', 'usuarios', 'crear')) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permiso para crear usuarios'
            ], 403);
        }

        $validated = $request->validate([
            'Nombre' => 'required|string|max:50',
            'ApPaterno' => 'nullable|string|max:50',
            'ApMaterno' => 'nullable|string|max:50',
            'Direccion' => 'nullable|string|max:100',
            'Localidad' => 'nullable|string|max:80',
            'Municipio' => 'nullable|string|max:60',
            'TelefonoFijo' => 'nullable|string|max:50',
            'TelefonoMovil' => 'nullable|string|max:50',
            'contacto' => 'nullable|string|max:100',
            'parentescoDeContacto' => 'nullable|string|max:50',
            'TelefonoContacto' => 'nullable|string|max:50',
            'fecha_ingreso' => 'nullable|date',
            'fecha_alta_sistema' => 'nullable|date',
            'fecha_alta_seguro' => 'nullable|date',
            'Activo' => 'nullable|boolean',
            'fecha_baja' => 'nullable|date',
            'motivo_baja' => 'nullable|string|max:254',
            'sucursal_origen' => 'nullable|integer',
            'sucursal_asignada' => 'nullable|integer',
            'curp' => 'nullable|string|max:18',
            'fecha_nacimiento' => 'nullable|date',
            'usuario' => 'required|string|max:15|unique:sqlsrvM.personal_empresa,usuario',
            'password' => 'nullable|string|max:30',
            'passw' => 'required|string|min:3',
            ], [
                'passw.min' => 'La contraseña debe tener al menos 3 caracteres',
                'usuario.unique' => 'Este nombre de usuario ya está registrado',
                'Nombre.required' => 'El nombre es obligatorio',
                'ApPaterno.required' => 'El apellido paterno es obligatorio',
            ]);
        // VALORES POR DEFECTO
        $validated['sucursal_origen'] = $validated['sucursal_origen'] ?? 0;
        $validated['sucursal_asignada'] = ($validated['sucursal_asignada'] ?? 0) ?: 0;
        $validated['Activo'] = $validated['Activo'] ?? 1;

        try {
            $usuario = PersonalEmpresa::create($validated);
            
            return response()->json([
                'success' => true,
                'message' => 'Usuario creado correctamente',
                'data' => $usuario
            ]);
            
        } catch (\Exception $e) {
            \Log::error('Error al crear usuario: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al crear usuario: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Método auxiliar para guardar permisos
     */
    private function guardarPermisos($idPersonalEmpresa, $permisosModulos)
    {
        foreach ($permisosModulos as $modulo => $submodulos) {
            foreach ($submodulos as $submodulo => $acciones) {
                PermisoGranular::updateOrCreate(
                    [
                        'id_personal_empresa' => $idPersonalEmpresa,
                        'modulo' => $modulo,
                        'submodulo' => $submodulo,
                    ],
                    [
                        'mostrar' => $acciones['mostrar'] ?? false,
                        'ver' => $acciones['ver'] ?? false,
                        'crear' => $acciones['crear'] ?? false,
                        'editar' => $acciones['editar'] ?? false,
                        'eliminar' => $acciones['eliminar'] ?? false,
                    ]
                );
            }
        }

        // GUARDAR PERFILES (es_crm, es_sucursal, es_repartidor)
        $perfiles = $permisosModulos['perfiles'] ?? [];
        
        $dataPerfiles = [
            'es_crm' => $perfiles['es_crm'] ?? false,
            'es_sucursal' => $perfiles['es_sucursal'] ?? false,
            'es_repartidor' => $perfiles['es_repartidor'] ?? false,
            'updated_at' => now()
        ];

        $permisoPrincipal = PermisoGranular::where('id_personal_empresa', $idPersonalEmpresa)
            ->where('modulo', 'ventas')
            ->where('submodulo', 'pedidos_anticipo')
            ->first();

        if ($permisoPrincipal) {
            $permisoPrincipal->update($dataPerfiles);
        } else {
            $dataPerfiles['id_personal_empresa'] = $idPersonalEmpresa;
            $dataPerfiles['modulo'] = 'ventas';
            $dataPerfiles['submodulo'] = 'pedidos_anticipo';
            $dataPerfiles['mostrar'] = false;
            $dataPerfiles['ver'] = false;
            $dataPerfiles['crear'] = false;
            $dataPerfiles['editar'] = false;
            $dataPerfiles['eliminar'] = false;
            $dataPerfiles['created_at'] = now();
            PermisoGranular::create($dataPerfiles);
        }
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(int $id): JsonResponse
    {
        try {
            
            $usuario = PersonalEmpresa::findOrFail($id);
            
            // Cargar sucursales activas para el select
            $sucursales = Sucursal::where('activo', 1)->get(['id_sucursal', 'nombre']);
            
            // Intentar obtener dashboard cards
            try {
                $dashboardCards = DashboardPreferencia::where('id_personal_empresa', $id)
                    ->where('mostrar', true)
                    ->orderBy('orden')
                    ->pluck('card_key')
                    ->toArray();
            } catch (\Exception $e) {
                $dashboardCards = [];
            }
            
            $permisos = $usuario->permisos_formateados;
            
            // OBTENER ESTADO DE REPARTIDOR
            $esRepartidor = $usuario->es_repartidor;
            $tieneHorario = $usuario->tieneHorarioRepartidor();
            
            $usuario->makeHidden(['password', 'passw']);
            
            return response()->json([
                'success' => true,
                'data' => $usuario,
                'permisos' => $permisos,
                'dashboard_cards' => $dashboardCards,
                'sucursales' => $sucursales,
                'es_repartidor' => $esRepartidor,
                'tiene_horario_repartidor' => $tieneHorario,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        // Verificar permiso de edición de usuarios
        if (!auth()->user()->puede('seguridad', 'usuarios', 'editar')) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permiso para editar usuarios'
            ], 403);
        }
        
        $usuario = PersonalEmpresa::findOrFail($id);

        $validated = $request->validate([
            'Nombre' => 'required|string|max:50',
            'ApPaterno' => 'nullable|string|max:50',
            'ApMaterno' => 'nullable|string|max:50',
            'Direccion' => 'nullable|string|max:100',
            'Localidad' => 'nullable|string|max:80',
            'Municipio' => 'nullable|string|max:60',
            'TelefonoFijo' => 'nullable|string|max:50',
            'TelefonoMovil' => 'nullable|string|max:50',
            'contacto' => 'nullable|string|max:100',
            'parentescoDeContacto' => 'nullable|string|max:50',
            'TelefonoContacto' => 'nullable|string|max:50',
            'fecha_ingreso' => 'nullable|date',
            'fecha_alta_sistema' => 'nullable|date',
            'fecha_alta_seguro' => 'nullable|date',
            'Activo' => 'nullable|boolean',
            'fecha_baja' => 'nullable|date',
            'motivo_baja' => 'nullable|string|max:254',
            'sucursal_origen' => 'nullable|integer',
            'sucursal_asignada' => 'nullable|integer',
            'curp' => 'nullable|string|max:18',
            'fecha_nacimiento' => 'nullable|date',
            'usuario' => 'required|string|max:15|unique:sqlsrvM.personal_empresa,usuario,' . $id . ',id_personal_empresa',
            'password' => 'nullable|string|max:30',
            'passw' => 'nullable|string|min:3|max:30',
        ], [
            'passw.min' => 'La contraseña debe tener al menos 3 caracteres',
            'passw.max' => 'La contraseña no debe exceder los 30 caracteres',
            'usuario.unique' => 'Este nombre de usuario ya está registrado',
            'Nombre.required' => 'El nombre es obligatorio',
            'ApPaterno.required' => 'El apellido paterno es obligatorio',
        ]);

        // Preparar datos para actualizar
        $datosActualizar = [
            'Nombre' => $validated['Nombre'],
            'ApPaterno' => $validated['ApPaterno'],
            'ApMaterno' => $validated['ApMaterno'] ?? null,
            'Direccion' => $validated['Direccion'] ?? null,
            'Localidad' => $validated['Localidad'] ?? null,
            'Municipio' => $validated['Municipio'] ?? null,
            'TelefonoFijo' => $validated['TelefonoFijo'] ?? null,
            'TelefonoMovil' => $validated['TelefonoMovil'] ?? null,
            'contacto' => $validated['contacto'] ?? null,
            'parentescoDeContacto' => $validated['parentescoDeContacto'] ?? null,
            'TelefonoContacto' => $validated['TelefonoContacto'] ?? null,
            'fecha_ingreso' => $validated['fecha_ingreso'] ?? null,
            'fecha_alta_sistema' => $validated['fecha_alta_sistema'] ?? null,
            'fecha_alta_seguro' => $validated['fecha_alta_seguro'] ?? null,
            'Activo' => $validated['Activo'] ?? $usuario->Activo,
            'fecha_baja' => $validated['fecha_baja'] ?? null,
            'motivo_baja' => $validated['motivo_baja'] ?? null,
            'sucursal_origen' => $validated['sucursal_origen'] ?? $usuario->sucursal_origen,
            'sucursal_asignada' => ($validated['sucursal_asignada'] ?? 0) ?: 0,
            'curp' => $validated['curp'] ?? null,
            'fecha_nacimiento' => $validated['fecha_nacimiento'] ?? null,
            'usuario' => $validated['usuario'],
        ];

        // Si se envió nueva contraseña
        if (!empty($validated['passw'])) {
            // El mutador del modelo genera el hash de passw; ambas columnas se guardan juntas.
            $datosActualizar['passw'] = $validated['passw'];
            $datosActualizar['password'] = $validated['passw'];
        }

        try {
            // SOLO actualizar datos básicos del usuario
            $usuario->update($datosActualizar);
            
            return response()->json([
                'success' => true,
                'message' => 'Usuario actualizado correctamente',
                'data' => $usuario
            ]);
            
        } catch (\Exception $e) {
            // Una excepción SQL puede incluir la contraseña en sus parámetros.
            \Log::error('Error al actualizar usuario', ['id_usuario' => $id, 'tipo' => get_class($e)]);
            return response()->json([
                'success' => false,
                'message' => 'No se pudo actualizar el usuario. Intenta nuevamente.'
            ], 500);
        }
    }

    public function editPassword(int $id): JsonResponse
    {
        abort_unless(auth()->user()->puede('seguridad', 'usuarios', 'editar'), 403);

        $usuario = PersonalEmpresa::findOrFail($id);

        // Consulta exclusiva del modal autorizado; el listado y la edición general ocultan credenciales.
        return response()->json([
            'nombre' => $usuario->nombre_completo,
            'usuario' => $usuario->usuario,
            'password' => $usuario->getRawOriginal('password'),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function updatePassword(Request $request, int $id): JsonResponse
    {
        abort_unless(auth()->user()->puede('seguridad', 'usuarios', 'editar'), 403);

        $datos = $request->validate([
            'passw' => 'required|string|min:3|max:30|confirmed',
            'passw_confirmation' => 'required|string|max:30',
        ], [
            'passw.required' => 'Ingresa una contraseña.',
            'passw.min' => 'La contraseña debe tener al menos 3 caracteres.',
            'passw.max' => 'La contraseña no debe exceder los 30 caracteres.',
            'passw.confirmed' => 'Las contraseñas no coinciden.',
            'passw_confirmation.required' => 'Confirma la contraseña.',
            'passw_confirmation.max' => 'La confirmación no debe exceder los 30 caracteres.',
        ]);
        $usuario = PersonalEmpresa::findOrFail($id);

        try {
            // El mutador genera el hash; ambos valores se guardan en una sola actualización.
            $usuario->update(['password' => $datos['passw'], 'passw' => $datos['passw']]);

            return response()->json(['message' => 'Contraseña actualizada correctamente.']);
        } catch (\Exception $e) {
            \Log::error('Error al cambiar contraseña de usuario', ['id_usuario' => $id, 'tipo' => get_class($e)]);

            return response()->json(['message' => 'No se pudo cambiar la contraseña. Revisa el usuario antes de reintentar.'], 500);
        }
    }

    // Método auxiliar para actualizar permisos (sin eliminar)
    private function actualizarPermisos($idPersonalEmpresa, $permisosModulos)
    {
        foreach ($permisosModulos as $modulo => $submodulos) {
            foreach ($submodulos as $submodulo => $acciones) {
                // Buscar si existe el permiso
                $permisoExistente = PermisoGranular::where('id_personal_empresa', $idPersonalEmpresa)
                    ->where('modulo', $modulo)
                    ->where('submodulo', $submodulo)
                    ->first();
                
                $datosPermiso = [
                    'mostrar' => $acciones['mostrar'] ?? false,
                    'ver' => $acciones['ver'] ?? false,
                    'crear' => $acciones['crear'] ?? false,
                    'editar' => $acciones['editar'] ?? false,
                    'eliminar' => $acciones['eliminar'] ?? false,
                    'updated_at' => now(),
                ];
                
                if ($permisoExistente) {
                    // Actualizar existente
                    $permisoExistente->update($datosPermiso);
                } else {
                    // Crear nuevo
                    $datosPermiso['id_personal_empresa'] = $idPersonalEmpresa;
                    $datosPermiso['modulo'] = $modulo;
                    $datosPermiso['submodulo'] = $submodulo;
                    $datosPermiso['created_at'] = now();
                    PermisoGranular::create($datosPermiso);
                }
            }
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $usuario = PersonalEmpresa::findOrFail($id);
            
            // Evitar eliminar al propio usuario
            if (auth()->id() == $id) {
                return response()->json([
                    'success' => false,
                    'message' => 'No puedes eliminar tu propio usuario'
                ], 403);
            }
            
            // Eliminar permisos asociados primero
            //$usuario->permisosGranulares()->delete();
            
            // Eliminar usuario
            //$usuario->delete();

            // Borrado lógico: cambiar estado a inactivo
            $usuario->update(['Activo' => 0]);

            return response()->json([
                'success' => true,
                'message' => 'Usuario eliminado correctamente'
            ]);
        } catch (\Exception $e) {
            \Log::error('Error al eliminar usuario: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al eliminar el usuario'
            ], 500);
        }
    }

    /**
     * Buscar usuarios por nombre, usuario o email (para el buscador)
     */
    public function buscarUsuarios(Request $request): JsonResponse
    {
        try {
            $termino = $request->input('q', '');
            
            if (empty($termino) || strlen($termino) < 2) {
                return response()->json([
                    'success' => true,
                    'data' => []
                ]);
            }
            
            $termino = trim($termino);
            
            // Buscar usuarios usando CONCAT para nombre completo
            $usuarios = PersonalEmpresa::where('Activo', $request->boolean('inactivos') ? 0 : 1)
                ->where(function($q) use ($termino) {
                    // Búsqueda por nombre completo (Nombre + ApPaterno + ApMaterno)
                    $q->whereRaw("CONCAT(Nombre, ' ', COALESCE(apPaterno, ''), ' ', COALESCE(apMaterno, '')) LIKE ?", ["%{$termino}%"])
                    // Búsqueda por nombre + apellido paterno
                    ->orWhereRaw("CONCAT(Nombre, ' ', COALESCE(apPaterno, '')) LIKE ?", ["%{$termino}%"])
                    // Búsqueda por nombre + apellido materno
                    ->orWhereRaw("CONCAT(Nombre, ' ', COALESCE(apMaterno, '')) LIKE ?", ["%{$termino}%"])
                    // Búsqueda por apellido paterno + apellido materno
                    ->orWhereRaw("CONCAT(COALESCE(apPaterno, ''), ' ', COALESCE(apMaterno, '')) LIKE ?", ["%{$termino}%"])
                    // Búsqueda por campos individuales
                    ->orWhere('Nombre', 'LIKE', "%{$termino}%")
                    ->orWhere('apPaterno', 'LIKE', "%{$termino}%")
                    ->orWhere('apMaterno', 'LIKE', "%{$termino}%")
                    ->orWhere('usuario', 'LIKE', "%{$termino}%")
                    ->orWhere('TelefonoMovil', 'LIKE', "%{$termino}%")
                    ->orWhere('TelefonoFijo', 'LIKE', "%{$termino}%")
                    ->orWhere('contacto', 'LIKE', "%{$termino}%")
                    ->orWhere('id_personal_empresa', 'LIKE', "%{$termino}%");
                })
                ->orderBy('apPaterno', 'asc')
                ->orderBy('apMaterno', 'asc')
                ->orderBy('Nombre', 'asc')
                ->limit(20)
                ->get();
            
            return response()->json([
                'success' => true,
                'data' => $usuarios
            ]);
            
        } catch (\Exception $e) {
            \Log::error('Error en buscarUsuarios: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Retorna lista de usuarios en formato JSON (para filtros)
     */
    public function json(): JsonResponse
    {
        $usuarios = PersonalEmpresa::where('Activo', 1)
            ->orderBy('id_personal_empresa', 'asc')
            ->get();
        
        return response()->json([
            'success' => true,
            'data' => $usuarios
        ]);
    }

    /**
     * Retorna lista de repartidores en formato JSON
     * Solo usuarios que tengan horario en rh_personal_servicios_domicilio
     */
    public function repartidoresLista(): JsonResponse
    {
        $hoy = now()->format('Y-m-d');
        
        $repartidores = PersonalEmpresa::where('Activo', 1)
            ->whereIn('id_personal_empresa', function($q) use ($hoy) {
                $q->select('id_personal')
                ->from('rh_personal_servicios_domicilio')
                ->whereRaw('CAST(fecha AS DATE) = ?', [$hoy]);
            })
            ->orderBy('id_personal_empresa', 'asc')
            ->get();
        
        return response()->json([
            'success' => true,
            'data' => $repartidores
        ]);
    }
}
