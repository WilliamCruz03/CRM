@extends('layouts.app')

@section('title', 'Detalle del Cliente - CRM')
@section('page-title', 'Datos del Cliente')

@section('content')
<style>
    .cliente-detalle > .card { border: 1px solid #e2e8f0; border-radius: 12px; box-shadow: none; margin-bottom: 24px; }
    .cliente-detalle > .card > .card-header { padding: 18px 24px; gap: 12px; flex-wrap: wrap; border-bottom: 1px solid #e2e8f0; border-radius: 12px 12px 0 0; font-weight: 600; }
    .cliente-detalle .card-header > span > .bi { color: #005b9f; margin-right: 8px; }
    .cliente-detalle .cliente-ficha { padding: 24px; }
    .cliente-detalle .cliente-ficha > .row { --bs-gutter-y: 20px; }
    .cliente-detalle .cliente-ficha > .row + .row { margin-top: 24px !important; }
    .cliente-detalle .cliente-contacto, .cliente-detalle .cliente-ubicacion { border-top: 1px solid #e2e8f0; padding-top: 4px; }
    .cliente-detalle .info-label { color: #596579; font-size: .8125rem; margin-bottom: 6px; }
    .cliente-detalle .info-value { color: #243449; overflow-wrap: anywhere; }
    .cliente-detalle .cliente-nombre { font-size: 1.35rem; line-height: 1.4; font-weight: 600; margin-bottom: 0; }
    .cliente-detalle .table > :not(caption) > * > * { padding: 15px 24px; vertical-align: middle; }
    .cliente-detalle .table thead th { background: #f7f9fc; color: #596579; font-size: .8125rem; font-weight: 600; white-space: nowrap; }
    @media (max-width: 575.98px) {
        .cliente-detalle .cliente-ficha, .cliente-detalle > .card > .card-header { padding: 18px; }
        .cliente-detalle .table > :not(caption) > * > * { padding: 12px 16px; }
        .cliente-detalle .cliente-nombre { font-size: 1.15rem; }
    }
</style>
<div class="container-fluid cliente-detalle">
    <!-- Botones de navegación -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div class="page-header mb-0">
            <h3><i class="bi bi-person-vcard"></i> Datos del Cliente</h3>
            <p class="text-muted mb-0">Gestiona el historial médico y datos del cliente</p>
        </div>
        <a href="{{ route('clientes.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Volver al listado
        </a>
    </div>
    

    @php
        $puedeEditar = auth()->user()->puede('clientes', 'directorio', 'editar');
        $puedeEliminarPatologia = auth()->user()->puede('clientes', 'directorio', 'editar'); // Misma lógica que editar
    @endphp

    <!-- Información básica del cliente -->
    <div class="card mb-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <span><i class="bi bi-info-circle"></i> Información del Cliente</span>
            @if($puedeEditar)
            <button type="button" class="btn btn-primary" id="btnEditarCliente"
                    data-bs-toggle="modal"
                    data-bs-target="#modalEditarCliente"
                    data-cliente-id="{{ $cliente->id_Cliente }}"
                    title="Editar cliente">
                <i class="bi bi-pencil"></i> Editar datos generales
            </button>
            @endif
        </div>
        <div class="card-body cliente-ficha">
            <div class="row">
                <div class="col-md-3 order-md-2">
                    <div class="info-label">Título</div>
                    <div class="info-value">{{ $cliente->titulo ?? 'No especificado' }}</div>
                </div>
                <div class="col-md-6 order-first">
                    <div class="info-label">Nombre completo</div>
                    <div class="info-value cliente-nombre">{{ $cliente->nombre_completo }}</div>
                </div>
                <div class="col-md-3 order-md-3">
                    <div class="info-label">Status</div>
                    <div class="info-value">
                        @php
                            $statusLimpio = trim($cliente->status);
                            $statusClass = match($statusLimpio) {
                                'CLIENTE' => 'bg-success',
                                'PROSPECTO' => 'bg-warning',
                                'BLOQUEADO' => 'bg-danger',
                                default => 'bg-secondary'
                            };
                        @endphp
                        <span class="badge {{ $statusClass }}">{{ $cliente->status }}</span>
                    </div>
                </div>
            </div>
            
            <div class="row mt-3 cliente-contacto">
                <div class="col-md-4">
                    <div class="info-label">Teléfono principal</div>
                    <div class="info-value">
                        <i class="bi bi-telephone text-primary"></i> {{ $cliente->telefono1 ?? 'No especificado' }}
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="info-label">Teléfono secundario</div>
                    <div class="info-value">
                        <i class="bi bi-telephone text-secondary"></i> {{ $cliente->telefono2 ?? 'No especificado' }}
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="info-label">Correo principal</div>
                    <div class="info-value">
                        <i class="bi bi-envelope text-primary"></i> {{ $cliente->email1 }}
                    </div>
                </div>
            </div>
            
            <div class="row mt-3">
                <div class="col-md-4">
                    <div class="info-label">Sexo</div>
                    <div class="info-value">
                        @switch($cliente->Sexo)
                            @case('M') Masculino @break
                            @case('F') Femenino @break
                            @case('OTRO') Otro @break
                            @default No especificado
                        @endswitch
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="info-label">Fecha de nacimiento</div>
                    <div class="info-value">
                        {{ $cliente->FechaNac ? $cliente->FechaNac->format('d/m/Y') : 'No especificada' }}
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="info-label">Sucursal origen</div>
                    <div class="info-value">{{ $cliente->nombre_sucursal_origen }}</div>
                </div>
            </div>

            <div class="row mt-3 cliente-ubicacion">
                <div class="col-md-3">
                    <div class="info-label">País</div>
                    <div class="info-value">{{ $cliente->pais->pais ?? '-' }}</div>
                </div>
                <div class="col-md-3">
                    <div class="info-label">Estado</div>
                    <div class="info-value">{{ $cliente->estado->nombre ?? '-' }}</div>
                </div>
                <div class="col-md-3">
                    <div class="info-label">Municipio</div>
                    <div class="info-value">{{ $cliente->municipio->nombre ?? '-' }}</div>
                </div>
                <div class="col-md-3">
                    <div class="info-label">Localidad</div>
                    <div class="info-value">{{ $cliente->localidad->nombre ?? '-' }}</div>
                </div>
            </div>

            <div class="row mt-3">
                <div class="col-12">
                    <div class="info-label">Domicilio</div>
                    <div class="info-value">
                        <i class="bi bi-geo-alt text-primary"></i> {{ $cliente->Domicilio ?? 'No especificado' }}
                    </div>
                </div>
            </div>
            
            <div class="row mt-2">
                <div class="col-12">
                    <div class="info-label">Fecha de registro</div>
                    <div class="info-value text-muted small">
                        {{ $cliente->fecha_creacion ? $cliente->fecha_creacion->format('d/m/Y H:i') : 'No especificada' }}
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Tabla de Intereses -->
    <div class="card">
        <div class="card-header bg-white">
            <span><i class="bi bi-tags"></i> Intereses Asociados</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0" id="tablaInteresesShow">
                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Interés</th>
                            <th>Status</th>
                            <th>Fecha de asignación</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php
                            // Obtener intereses del cliente desde la tabla CRM
                            $interesesIds = DB::connection('sqlsrv')
                                ->table('crm_cliente_intereses')
                                ->where('id_cliente', $cliente->id_Cliente)
                                ->where('activo', 1)
                                ->pluck('id_interes')
                                ->toArray();
                            
                            $interesesList = [];
                            if (!empty($interesesIds)) {
                                $interesesList = DB::connection('sqlsrvM')
                                    ->table('crm_cat_intereses')
                                    ->whereIn('id_interes', $interesesIds)
                                    ->get(['id_interes', 'Descripcion']);
                            }
                        @endphp
                        
                        @forelse($interesesList as $index => $interes)
                        <tr id="interes-row-{{ $interes->id_interes }}">
                            <td>{{ $index + 1 }}</td>
                            <td>{{ trim($interes->Descripcion) }}</td>
                            <td>
                                <span class="badge bg-success">ACTIVO</span>
                            </td>
                            <td>
                                @php
                                    $fechaAsignacion = DB::connection('sqlsrv')
                                        ->table('crm_cliente_intereses')
                                        ->where('id_cliente', $cliente->id_Cliente)
                                        ->where('id_interes', $interes->id_interes)
                                        ->where('activo', 1)
                                        ->value('fecha_asignacion');
                                @endphp
                                {{ $fechaAsignacion ? \Carbon\Carbon::parse($fechaAsignacion)->format('d/m/Y H:i') : '-' }}
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="4" class="text-center py-4">
                                <i class="bi bi-tags text-muted" style="font-size: 2rem;"></i>
                                <p class="text-muted mt-2">No hay intereses asociados a este cliente</p>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Tabla de patologías -->
    <div class="card">
        <div class="card-header bg-white">
            <span><i class="bi bi-heart-pulse"></i> Patologías Asociadas</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0" id="tablaPatologiasShow">
                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Patología</th>
                            <th>Status</th>
                            <th>Fecha de asociación</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($cliente->patologiasAsociadas as $index => $asociada)
                        <tr id="patologia-row-{{ $asociada->id_patologia_asociada }}">
                            <td>{{ $index + 1 }}</td>
                            <td>{{ trim($asociada->patologia) }}</td>
                            <td>
                                <span class="badge {{ $asociada->status ? 'bg-success' : 'bg-secondary' }}">
                                    {{ $asociada->status ? 'ACTIVO' : 'INACTIVO' }}
                                </span>
                            </td>
                            <td>
                                {{ $asociada->fecha_creacion ? \Carbon\Carbon::parse($asociada->fecha_creacion)->format('d/m/Y H:i') : '-' }}
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="text-center py-4">
                                <i class="bi bi-heart-pulse text-muted" style="font-size: 2rem;"></i>
                                <p class="text-muted mt-2">No hay patologías asociadas a este cliente</p>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const modalEditar = document.getElementById('modalEditarCliente');
    if (modalEditar) {
        modalEditar.addEventListener('shown.bs.modal', function(e) {
            const idCliente = e.relatedTarget ? parseInt(e.relatedTarget.dataset.clienteId) : null;
            const clienteId = idCliente || {{ $cliente->id_Cliente }};
            
            if (clienteId && typeof window.cargarInteresesCliente === 'function') {
                window.cargarInteresesCliente(clienteId);
            }
            
            // ============================================
            // INICIALIZAR BUSCADOR DE INTERESES EN SHOW
            // ============================================
            const buscadorEdit = document.getElementById('buscador-intereses-edit');
            if (buscadorEdit) {
                // Remover eventos previos para evitar duplicados
                const nuevoBuscador = buscadorEdit.cloneNode(true);
                buscadorEdit.parentNode.replaceChild(nuevoBuscador, buscadorEdit);
                
                nuevoBuscador.addEventListener('keyup', function() {
                    clearTimeout(window.timeoutBusquedaInteresesEdit);
                    const term = this.value;
                    window.timeoutBusquedaInteresesEdit = setTimeout(() => {
                        if (typeof window.buscarInteresesEdit === 'function') {
                            window.buscarInteresesEdit(term);
                        }
                    }, 300);
                });
            }
        });
    }
});
</script>

<script>
// ============================================
// FUNCIONES PARA LA VISTA SHOW
// ============================================

window.eliminarPatologiaCliente = function(clienteId, patologiaDescripcion) {
    const modalConfirmar = document.getElementById('modalConfirmarEliminar');
    if (!modalConfirmar) {
        console.error('Modal de confirmación no encontrado');
        return;
    }
    
    window.patologiaAEliminar = patologiaDescripcion;
    
    document.getElementById('detalleConfirmacion').textContent = 
        `¿Eliminar la patología "${patologiaDescripcion}" de este cliente?`;
    
    const btnConfirmar = document.getElementById('btnConfirmarEliminar');
    const originalOnClick = btnConfirmar.onclick;
    
    btnConfirmar.onclick = function() {
        fetch(`/clientes/${clienteId}/patologias`, {
            method: 'DELETE',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                patologia: patologiaDescripcion
            })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                location.reload();
            } else {
                if (window.mostrarToast) {
                    window.mostrarToast(data.message || 'Error al eliminar la patología', 'danger');
                }
            }
        })
        .catch(error => {
            console.error('Error:', error);
            if (window.mostrarToast) {
                window.mostrarToast('Error de conexión', 'danger');
            }
        });
        
        btnConfirmar.onclick = originalOnClick;
        bootstrap.Modal.getInstance(modalConfirmar).hide();
    };
    
    new bootstrap.Modal(modalConfirmar).show();
};

window.eliminarPreferencia = function(id) {
    const modalConfirmar = document.getElementById('modalConfirmarEliminar');
    if (!modalConfirmar) return;
    
    document.getElementById('detalleConfirmacion').textContent = '¿Eliminar esta preferencia?';
    
    const btnConfirmar = document.getElementById('btnConfirmarEliminar');
    const originalOnClick = btnConfirmar.onclick;
    
    btnConfirmar.onclick = function() {
        fetch(`/preferencias/${id}`, {
            method: 'DELETE',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json'
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                location.reload();
            }
        });
        
        btnConfirmar.onclick = originalOnClick;
        bootstrap.Modal.getInstance(modalConfirmar).hide();
    };
    
    new bootstrap.Modal(modalConfirmar).show();
};
</script>
@endpush
