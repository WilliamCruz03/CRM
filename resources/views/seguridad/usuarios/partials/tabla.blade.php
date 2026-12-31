    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            @include('partials.encabezado-ordenable', ['moduloOrden' => 'seguridad', 'claveOrden' => 'id', 'tituloOrden' => 'ID', 'claseOrden' => 'py-3 small fw-bold'])
                            @include('partials.encabezado-ordenable', ['moduloOrden' => 'seguridad', 'claveOrden' => 'nombre', 'tituloOrden' => 'Nombre', 'claseOrden' => 'py-3 small fw-bold'])
                            @include('partials.encabezado-ordenable', ['moduloOrden' => 'seguridad', 'claveOrden' => 'usuario', 'tituloOrden' => 'Usuario', 'claseOrden' => 'py-3 small fw-bold'])
                            @include('partials.encabezado-ordenable', ['moduloOrden' => 'seguridad', 'claveOrden' => 'estado', 'tituloOrden' => 'Estado', 'claseOrden' => 'py-3 small fw-bold'])
                            <th class="py-3 small fw-bold">Acciones</th>
                    </tr>
                    </thead>
                    <tbody id="usuariosTableBody">
                        <!-- Fila de carga (oculta por defecto) -->
                        <tr id="loadingUsuariosRow" style="display: none;">
                            <td colspan="5" class="text-center py-4 crm-empty-state">
                                <div class="spinner-border text-primary" role="status"></div>
                                    <p class="mt-2 text-muted">Cargando...</p>
                            </td>
                        </tr>
                        
                        @forelse($usuarios as $usuario)
                        <tr id="usuario-row-{{ $usuario->id_personal_empresa }}">
                            <td><span class="badge bg-secondary">{{ $usuario->id_personal_empresa }}</span></td>
                            <td><strong>{{ $usuario->nombre_completo }}</strong></td>
                            <td><span class="badge bg-info">{{ $usuario->usuario }}</span></td>
                            <td>
                                @if($usuario->Activo)
                                    <span class="badge crm-status bg-success">Activo</span>
                                @else
                                    <span class="badge crm-status bg-secondary">Inactivo</span>
                                @endif
                            </td>
                            <td>
                                <div class="d-inline-flex flex-wrap align-items-center gap-1" role="group">
                                    @if($puedeEditar)
                                    <button type="button" class="btn btn-sm btn-outline-secondary btn-action text-nowrap flex-shrink-0"
                                            data-bs-toggle="modal" data-bs-target="#modalCambiarPasswordUsuario"
                                            data-usuario-id="{{ $usuario->id_personal_empresa }}" title="Cambiar contraseña">
                                        <i class="bi bi-key"></i> Cambiar Contraseña
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-primary btn-action"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalEditarUsuario"
                                            data-usuario-id="{{ $usuario->id_personal_empresa }}"
                                            title="Editar usuario">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    @endif
                                    @if($puedeEliminar)
                                    <button type="button" class="btn btn-sm btn-outline-danger btn-action"
                                            onclick="confirmarEliminar('usuario', {{ $usuario->id_personal_empresa }}, '{{ addslashes($usuario->usuario) }}')"
                                            title="Eliminar usuario">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="text-center py-4 crm-empty-state">
                                <i class="bi bi-people crm-empty-icon"></i>
                                <p class="text-muted mt-2">No hay usuarios registrados</p>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <!-- Paginación -->
            @if(method_exists($usuarios, 'hasPages') && $usuarios->hasPages())
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 paginacion-bloque">

                {{-- Mostrando X hasta Y de Z resultados --}}
                <div class="text-muted small">
                    Mostrando <strong>{{ $usuarios->firstItem() }}</strong> hasta <strong>{{ $usuarios->lastItem() }}</strong>
                    de <strong>{{ $usuarios->total() }}</strong> resultados
                </div>

                <div class="d-flex align-items-center gap-3">
                    {{-- Selector de per_page --}}
                    <div class="d-flex align-items-center gap-2">
                        <span class="text-muted small">Mostrar</span>
                        <select id="perPageSelect" class="form-select form-select-sm" style="width: auto;">
                            @foreach([5, 10, 15, 20, 50] as $option)
                                <option value="{{ $option }}" {{ (int) request('per_page', 15) === $option ? 'selected' : '' }}>
                                    {{ $option }}
                                </option>
                            @endforeach
                        </select>
                        <span class="text-muted small">por página</span>
                    </div>

                    {{-- Links de paginación --}}
                    {{ $usuarios->appends(request()->query())->links('pagination.bootstrap-5') }}
                </div>
            </div>
            @endif
        </div>
    </div>
