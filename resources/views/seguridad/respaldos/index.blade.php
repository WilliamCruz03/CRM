@extends('layouts.app')

@section('title', 'Respaldos de Base de Datos')
@section('page-title', 'Gestión de Respaldos')

@section('content')
<div class="container-fluid crm-report">
    <div class="page-header">
        <h3><i class="bi bi-database-check"></i> Gestión de Respaldos</h3>
        <p class="text-muted">Administra las copias de seguridad de las bases de datos del sistema</p>
    </div>

    @php
        // Usar el helper puede() para verificar permisos
        $puedeVer = auth()->user()->puede('seguridad', 'respaldos', 'ver');
        $puedeCrear = auth()->user()->puede('seguridad', 'respaldos', 'crear');
        $puedeDescargar = auth()->user()->puede('seguridad', 'respaldos', 'editar');
        $puedeEliminar = auth()->user()->puede('seguridad', 'respaldos', 'eliminar');
    @endphp

    @if($puedeVer)
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h3 class="card-title mb-0">
                <i class="bi bi-database"></i> Respaldos de Base de Datos
            </h3>
            @if($puedeCrear)
            <button type="button" id="btnNuevoRespaldo" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalSeleccionBD">
                <i class="bi bi-plus-circle"></i> Generar Nuevo Respaldo
            </button>
            @endif
        </div>
        <div class="card-body">
            <div class="border rounded p-3 mb-3 bg-light">
                <div class="fw-semibold mb-1"><i class="bi bi-download me-1"></i> Descarga directa al equipo</div>
                <p class="small text-muted mb-0">El progreso se muestra en las descargas del navegador. Si la conexión se interrumpe, utiliza Reanudar para continuar desde el último bloque recibido. Los archivos en generación no aparecen en este listado.</p>
            </div>

            <div id="loadingIndicator" class="crm-loading-state my-4" style="display: none;">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Generando respaldo...</span>
                </div>
                <p class="mt-2 mb-1">Generando respaldo. Este proceso puede tardar varios minutos.</p><small class="text-muted">Mantén esta página abierta. No vuelvas a iniciar la misma generación mientras esté en curso.</small>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-striped" id="backupsTable">
                    <thead>
                        <tr>
                            <th class="py-3 small fw-bold">#</th>
                            <th class="py-3 small fw-bold">Base de Datos</th>
                            <th class="py-3 small fw-bold text-center">Nombre del Archivo</th>
                            <th class="py-3 small fw-bold">Fecha</th>
                            <th class="py-3 small fw-bold">Tamaño</th>
                            <th class="py-3 small fw-bold">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($backups as $index => $backup)
                        <tr>
                            <td class="text-center">{{ $index + 1 }}</td>
                            <td><span class="badge bg-primary">{{ $backup['database'] }}</span></td>
                            <td class="small text-break">{{ $backup['filename'] }}</td>
                            <td class="text-center">{{ $backup['date'] }}</td>
                            <td class="text-end text-nowrap">{{ $backup['size'] }}</td>
                            <td class="text-center">
                                @if($puedeDescargar)
                                <a class="btn btn-outline-primary btn-sm" href="{{ route('seguridad.respaldos.download', ['filename' => $backup['filename']]) }}" download data-descargar-respaldo title="Descargar respaldo">
                                    <i class="bi bi-download"></i> Descargar
                                </a>
                                @endif
                                @if($puedeEliminar)
                                <button type="button" class="btn btn-outline-danger btn-action" 
                                        data-eliminar-respaldo data-filename="{{ $backup['filename'] }}"
                                        title="Eliminar">
                                    <i class="bi bi-trash"></i>
                                </button>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" class="crm-empty-state">Todavía no hay respaldos disponibles.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @else
    <div class="alert alert-warning">
        <i class="bi bi-exclamation-triangle"></i> No tienes permiso para acceder a este módulo.
    </div>
    @endif
</div>
@include('seguridad.respaldos.partials.seleccionar_bd')

@push('scripts')
<script>
    document.addEventListener('click', function(event) {
        if (event.target.closest('[data-descargar-respaldo]')) {
            window.mostrarToast?.('Descarga solicitada. Consulta el progreso en las descargas del navegador.', 'info');
        }
        const eliminar = event.target.closest('[data-eliminar-respaldo]');
        if (eliminar) {
            confirmarEliminar('respaldo', eliminar.dataset.filename, eliminar.dataset.filename);
        }
    });

    // Función para eliminar respaldo
    window.ejecutarEliminarRespaldo = function(filename, nombreArchivo) {
        fetch(`/seguridad/respaldos/${encodeURIComponent(filename)}`, {
            method: 'DELETE',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content'),
                'Accept': 'application/json'
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Eliminar fila de la tabla
                const fila = document.getElementById(`respaldo-row-${filename.replace(/\./g, '-')}`);
                if (fila) fila.remove();
                if (window.mostrarToast) window.mostrarToast(`Respaldo "${nombreArchivo}" eliminado correctamente`, 'success');
                setTimeout(() => location.reload(), 1000);
            } else {
                const errorMsg = data.message || 'Error al eliminar el respaldo';
                if (window.mostrarToast) window.mostrarToast(errorMsg, 'danger');
            }
        })
        .catch(error => {
            console.error('Error al eliminar:', error);
            if (window.mostrarToast) window.mostrarToast('Error de conexión al eliminar el respaldo', 'danger');
        });
    };

    // Función para limpiar el estado del modal y loading
    function limpiarEstadoRespaldo() {
        // Ocultar loading
        const loadingIndicator = document.getElementById('loadingIndicator');
        if (loadingIndicator) loadingIndicator.style.display = 'none';
        
        // Rehabilitar botón
        const btnConfirmar = document.getElementById('btnConfirmarRespaldo');
        if (btnConfirmar) btnConfirmar.disabled = false;
        const btnNuevo = document.getElementById('btnNuevoRespaldo');
        if (btnNuevo) btnNuevo.disabled = false;
        
        // ============================================
        // LIMPIAR MODAL - SIN ELIMINAR DEL DOM
        // ============================================
        
        // 1. Obtener el modal
        const modalElement = document.getElementById('modalSeleccionBD');
        if (modalElement) {
            // Obtener la instancia de Bootstrap
            let modal = null;
            try {
                modal = bootstrap.Modal.getInstance(modalElement);
            } catch (e) {
                // Ignorar
            }
            
            if (modal) {
                // Si existe instancia, ocultar correctamente (sin destruir)
                modal.hide();
            } else {
                // Si no hay instancia, ocultar manualmente
                modalElement.classList.remove('show');
                modalElement.style.display = 'none';
            }
        }
        
        // 2. Eliminar SOLO los backdrops (no el modal)
        const backdrops = document.querySelectorAll('.modal-backdrop');
        backdrops.forEach(backdrop => backdrop.remove());
        
        // 3. Limpiar el body
        document.body.classList.remove('modal-open');
        document.body.style.overflow = '';
        document.body.style.paddingRight = '';
        document.body.style.position = '';
    }
    
    // Evento para confirmar respaldo
    document.addEventListener('DOMContentLoaded', function() {
        const btnConfirmar = document.getElementById('btnConfirmarRespaldo');
        if (btnConfirmar) {
            btnConfirmar.addEventListener('click', function() {
                if (btnConfirmar.disabled) return;
                const selectedDatabases = [];
                document.querySelectorAll('#listaBasesDatos input[type="checkbox"]:checked').forEach(checkbox => {
                    selectedDatabases.push(checkbox.value);
                });
                
                if (selectedDatabases.length === 0) {
                    if (window.mostrarToast) window.mostrarToast('Debe seleccionar al menos una base de datos', 'warning');
                    return;
                }
                
                // Cerrar modal (solo ocultar, no destruir)
                const modalElement = document.getElementById('modalSeleccionBD');
                const modal = bootstrap.Modal.getInstance(modalElement);
                if (modal) {
                    modal.hide();
                } else {
                    modalElement.classList.remove('show');
                    modalElement.style.display = 'none';
                    document.querySelectorAll('.modal-backdrop').forEach(el => el.remove());
                    document.body.classList.remove('modal-open');
                }
                
                // Mostrar loading
                const loadingIndicator = document.getElementById('loadingIndicator');
                if (loadingIndicator) loadingIndicator.style.display = 'block';
                
                // Deshabilitar el botón
                btnConfirmar.disabled = true;
                document.getElementById('btnNuevoRespaldo').disabled = true;
                
                // Enviar petición
                fetch('{{ route("seguridad.respaldos.store") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ databases: selectedDatabases })
                })
                .then(async response => {
                    const tipo = response.headers.get('content-type') || '';
                    if (!tipo.includes('application/json')) throw new Error('No se recibió confirmación del servidor. Revisa el listado antes de volver a generar el respaldo.');
                    const data = await response.json();
                    if (!response.ok) throw new Error(data.message || 'No se pudo completar el respaldo. Revisa el listado antes de reintentar.');
                    return data;
                })
                .then(data => {
                    if (loadingIndicator) loadingIndicator.style.display = 'none';
                    
                    if (data.success) {
                        if (window.mostrarToast) window.mostrarToast(data.message, 'success');
                        setTimeout(() => location.reload(), 2000);
                    } else {
                        if (window.mostrarToast) window.mostrarToast(data.message || 'Error al generar respaldos', 'danger');
                        btnConfirmar.disabled = false;
                        limpiarEstadoRespaldo();
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    limpiarEstadoRespaldo();
                    if (window.mostrarToast) {
                        window.mostrarToast(error.message || 'No se recibió confirmación. Revisa el listado antes de volver a generar el respaldo.', 'warning');
                    }
                });
            });
        }
    });
</script>
@endpush
@endsection
