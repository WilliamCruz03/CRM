@extends('layouts.app')

@section('title', 'Clientes - CRM')
@section('page-title', 'Gestión de Clientes')

@section('content')
<div class="container-fluid">
    <div class="page-header">
        <h3><i class="bi bi-people"></i> Gestión de Clientes</h3>
        <p class="text-muted">Gestión y alta de nuevos clientes</p>
    </div>

    @php
        $puedeVer = $permisos['ver'] ?? false;
        $puedeCrear = $permisos['crear'] ?? false;
        $puedeEditar = $permisos['editar'] ?? false;
        $puedeEliminar = $permisos['eliminar'] ?? false;
    @endphp

    <!-- Search and Actions - visible si tiene ver O crear -->
    @if($puedeVer || $puedeCrear)
    <div class="row mb-4 crm-toolbar">
        <div class="col-md-8">
            @if($puedeVer)
            <div class="search-box crm-buscador-atajo">
                <i class="bi bi-search"></i>
                <input type="text" class="form-control" id="buscarClienteGlobal" value="{{ request('q') }}"
                    placeholder="Buscar por ID, nombre, apellidos, correo o teléfono..." 
                    autocomplete="off">
                <button type="button" class="bi bi-x-circle-fill crm-buscador-limpiar" id="limpiarBuscarCliente"
                        style="position: absolute; top: 50%; transform: translateY(-50%); z-index: 10; color: #6c757d; cursor: pointer; display: none; font-size: 1.2rem; background: none; border: none; padding: 0; line-height: 1;"
                        title="Limpiar búsqueda"></button>
                <span class="crm-buscador-tecla"><kbd>/</kbd><span>Buscar</span></span>
            </div>
            @endif
        </div>
        <div class="col-md-4 text-end">
            @if($puedeCrear)
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalNuevoCliente">
                <i class="bi bi-plus-circle"></i> Nuevo Cliente
            </button>
            @endif
        </div>
    </div>
    @endif

    <!-- Contenido principal -->
    @if($puedeVer)
    <div class="card">
        <div class="card-body p-0" id="clientes-table-container">
            @include('clientes.partials.tabla', ['clientes' => $clientes, 'permisos' => ['editar' => $puedeEditar, 'eliminar' => $puedeEliminar]])
        </div>
    </div>
    @elseif($puedeCrear)
    <div class="card">
        <div class="card-body text-center py-5">
            <i class="bi bi-people" style="font-size: 3rem; color: #ccc;"></i>
            <p class="text-muted mt-3">No tienes permiso para ver el listado de clientes, pero puedes crear nuevos.</p>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalNuevoCliente">
                <i class="bi bi-plus-circle"></i> Crear nuevo cliente
            </button>
        </div>
    </div>
    @else
    <div class="alert alert-warning">
        <i class="bi bi-exclamation-triangle"></i> No tienes permiso para acceder a este módulo.
    </div>
    @endif
</div>

<!-- Modals -->
@include('clientes.partials.modal-nuevo-cliente')
@include('clientes.partials.modal-editar-cliente')
@endsection

@push('scripts')
<script>
// ============================================
// VARIABLES GLOBALES
// ============================================
let interesesSeleccionados = [];
let interesesSeleccionadosEdit = [];
let timeoutBusquedaIntereses = null;
let timeoutBusquedaInteresesEdit = null;
let clienteActualId = null;
let timeoutBusqueda;

let versionListadoClientes = 0;
window.refrescarListadoClientes = async function() {
    const contenedor = document.getElementById('clientes-table-container');
    if (!contenedor) return;
    const version = ++versionListadoClientes;
    const url = new URL(window.location.href);
    const termino = document.getElementById('buscarClienteGlobal').value.trim();
    if ((url.searchParams.get('q') || '') !== termino) url.searchParams.delete('page');
    if (termino) url.searchParams.set('q', termino);
    else url.searchParams.delete('q');
    contenedor.setAttribute('aria-busy', 'true');
    try {
        const respuesta = await fetch(url.href, {headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, cache: 'no-store'});
        if (!respuesta?.ok) throw new Error('Consulta fallida');
        const datos = await respuesta.json();
        if (typeof datos.html !== 'string') throw new Error('Respuesta inesperada');
        if (version !== versionListadoClientes) return;
        contenedor.innerHTML = datos.html;
        window.history.replaceState(null, '', url);
        window.inicializarSelectorPerPage?.('perPageSelect');
        window.crmGuardado.consultaCorrecta(contenedor);
        return true;
    } catch {
        if (version === versionListadoClientes) window.crmGuardado.consultaFallida(contenedor, () => window.refrescarListadoClientes());
        return false;
    } finally {
        if (version === versionListadoClientes) contenedor.removeAttribute('aria-busy');
    }
};
// ============================================
// BUSCADOR GLOBAL (consulta al servidor)
// ============================================
document.getElementById('buscarClienteGlobal')?.addEventListener('input', function() {
    clearTimeout(timeoutBusqueda);
    ++versionListadoClientes;
    document.getElementById('clientes-table-container')?.removeAttribute('aria-busy');
    if (!this.value.trim()) window.refrescarListadoClientes();
    else timeoutBusqueda = setTimeout(window.refrescarListadoClientes, 300);
});


// ============================================
// FUNCIÓN PARA EDITAR CLIENTE
// ============================================
window.editarCliente = function(id) {
    window.clienteActualId = id;  // Guardar en variable global
    
    fetch(`/clientes/${id}/edit`, {
        headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            document.getElementById('edit_id_Cliente').value = data.data.id_Cliente;
            document.getElementById('edit_Nombre').value = data.data.Nombre;
            document.getElementById('edit_apPaterno').value = data.data.apPaterno;
            document.getElementById('edit_apMaterno').value = data.data.apMaterno || '';
            document.getElementById('edit_titulo').value = data.data.titulo || '';
            document.getElementById('edit_email1').value = data.data.email1;
            document.getElementById('edit_telefono1').value = data.data.telefono1 || '';
            document.getElementById('edit_telefono2').value = data.data.telefono2 || '';
            document.getElementById('edit_Domicilio').value = data.data.Domicilio || '';
            document.getElementById('edit_Sexo').value = data.data.Sexo || '';
            document.getElementById('edit_FechaNac').value = data.data.FechaNac || '';
            document.getElementById('edit_status').value = data.data.status || 'PROSPECTO';
            document.getElementById('edit_pais_id').value = data.data.pais_id || '';
            document.getElementById('edit_estado_id').value = data.data.estado_id || '';
            document.getElementById('edit_municipio_id').value = data.data.municipio_id || '';
            document.getElementById('edit_localidad_id').value = data.data.localidad_id || '';
            
            // También guardar las patologías si vienen
            if (data.data.enfermedades && window.cargarPatologiasCliente) {
                window.cargarPatologiasCliente(data.data.enfermedades);
            }
            
            const modal = new bootstrap.Modal(document.getElementById('modalEditarCliente'));
            modal.show();
        }
    })
    .catch(error => console.error('Error al editar:', error));
};

// ============================================
// FUNCIÓN PARA ELIMINAR CLIENTE
// ============================================
window.ejecutarEliminarCliente = function(id, nombre) {
    const estadoGuardado = window.crmGuardado.iniciar(document.getElementById('btnConfirmarEliminar'));
    if (!estadoGuardado) return;
    fetch(`/clientes/${id}`, {
        method: 'DELETE',
        headers: {
            'X-CSRF-TOKEN': '{{ csrf_token() }}',
            'Accept': 'application/json'
        }
    })
    .then(window.crmGuardado.leerRespuesta)
    .then(data => {
        if (data.success) {
            estadoGuardado.confirmar('clientes-table-container');
            window.refrescarListadoClientes();
            
            if (window.mostrarToast) {
                window.mostrarToast(`Cliente "${nombre}" eliminado`, 'success');
            }
        } else {
            window.mostrarToast?.(data.message || 'No se pudo eliminar el cliente.', 'danger');
        }
    })
    .catch(error => {
        console.error('Error al eliminar:', error);
        estadoGuardado.fallo(error);
    }).finally(() => estadoGuardado.terminar());
};

// ============================================
// FUNCIÓN PARA BLOQUEAR/DESBLOQUEAR CLIENTE
// ============================================
window.toggleClienteBlock = function(id, nombre, accion) {
    const tipo = accion === 'bloquear' ? 'bloquear_cliente' : 'desbloquear_cliente';
    
    window.confirmarEliminar(tipo, id, nombre, function() {
        fetch(`/clientes/${id}/toggle-block`, {
            method: 'PATCH',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Content-Type': 'application/json',
                'Accept': 'application/json'
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                if (window.mostrarToast) {
                    window.mostrarToast(data.message, 'success');
                }
                
                const termino = document.getElementById('buscarClienteGlobal')?.value.trim() || '';
                if (termino.length > 0) {
                    document.getElementById('buscarClienteGlobal').dispatchEvent(new Event('input'));
                } else {
                    location.reload();
                }
            } else {
                if (window.mostrarToast) {
                    window.mostrarToast(data.message || 'Error al cambiar estado', 'danger');
                }
            }
        })
        .catch(error => {
            console.error('Error:', error);
            if (window.mostrarToast) {
                window.mostrarToast('Error de conexión', 'danger');
            }
        });
    });
};

// ============================================
// INTERESES
// ============================================

// Función para buscar intereses (Nuevo Cliente)
function buscarIntereses(term) {
    if (term.length < 2) {
        const resultados = document.getElementById('resultados-intereses');
        if (resultados) resultados.style.display = 'none';
        return;
    }

    fetch('/clientes/buscar-intereses?q=' + encodeURIComponent(term))
        .then(response => response.json())
        .then(data => {
            const resultadosDiv = document.getElementById('resultados-intereses');
            if (!resultadosDiv) return;
            
            if (data.results && data.results.length > 0) {
                let html = '';
                data.results.forEach(function(item) {
                    const yaSeleccionado = interesesSeleccionados.some(i => i.id === item.id);
                    if (!yaSeleccionado) {
                        html += `<button type="button" class="list-group-item list-group-item-action" 
                                    data-id="${item.id}" data-text="${item.text}">
                                    ${item.text}
                                </button>`;
                    }
                });
                if (html) {
                    resultadosDiv.innerHTML = html;
                    resultadosDiv.style.display = 'block';
                } else {
                    resultadosDiv.innerHTML = '<div class="list-group-item text-muted">Todos los intereses ya están seleccionados</div>';
                    resultadosDiv.style.display = 'block';
                }
            } else {
                resultadosDiv.innerHTML = '<div class="list-group-item text-muted">No se encontraron intereses</div>';
                resultadosDiv.style.display = 'block';
            }
        })
        .catch(error => {
            console.error('Error al buscar intereses:', error);
            const resultadosDiv = document.getElementById('resultados-intereses');
            if (resultadosDiv) {
                resultadosDiv.innerHTML = '<div class="list-group-item text-danger">Error al buscar intereses</div>';
                resultadosDiv.style.display = 'block';
            }
        });
}

// Función para agregar un interés (Nuevo Cliente)
function agregarInteres(id, text) {
    if (!interesesSeleccionados.some(i => i.id === id)) {
        interesesSeleccionados.push({ id, text });
        renderizarIntereses();
        const resultados = document.getElementById('resultados-intereses');
        if (resultados) resultados.style.display = 'none';
        const buscador = document.getElementById('buscador-intereses');
        if (buscador) buscador.value = '';
    }
}

// Función para quitar un interés (Nuevo Cliente)
function quitarInteres(id) {
    interesesSeleccionados = interesesSeleccionados.filter(i => i.id !== id);
    renderizarIntereses();
}

// Función para renderizar los intereses seleccionados (Nuevo Cliente)
function renderizarIntereses() {
    const container = document.getElementById('intereses-seleccionados');
    if (!container) return;
    
    let html = '';
    
    if (interesesSeleccionados.length > 0) {
        html = '<div class="d-flex flex-wrap gap-1">';
        interesesSeleccionados.forEach(function(item) {
            html += `<span class="badge bg-primary d-inline-flex align-items-center" style="font-size: 14px; padding: 8px 12px;">
                        ${item.text}
                        <i class="bi bi-x-circle ms-1" style="cursor: pointer;" 
                           onclick="quitarInteres(${item.id})"></i>
                    </span>`;
        });
        html += '</div>';
        html += `<input type="hidden" id="intereses_ids" name="intereses_ids" value="${interesesSeleccionados.map(i => i.id).join(',')}">`;
    } else {
        html = '<small class="text-muted">No hay intereses seleccionados</small>';
        html += `<input type="hidden" id="intereses_ids" name="intereses_ids" value="">`;
    }
    
    container.innerHTML = html;
}

// ============================================
// FUNCIONES PARA EDITAR CLIENTE
// ============================================

// Función para buscar intereses (Editar Cliente)
function buscarInteresesEdit(term) {
    if (term.length < 2) {
        const resultados = document.getElementById('resultados-intereses-edit');
        if (resultados) resultados.style.display = 'none';
        return;
    }

    fetch('/clientes/buscar-intereses?q=' + encodeURIComponent(term))
        .then(response => response.json())
        .then(data => {
            const resultadosDiv = document.getElementById('resultados-intereses-edit');
            if (!resultadosDiv) return;
            
            if (data.results && data.results.length > 0) {
                let html = '';
                data.results.forEach(function(item) {
                    const yaSeleccionado = interesesSeleccionadosEdit.some(i => i.id === item.id);
                    if (!yaSeleccionado) {
                        html += `<button type="button" class="list-group-item list-group-item-action" 
                                    data-id="${item.id}" data-text="${item.text}">
                                    ${item.text}
                                </button>`;
                    }
                });
                if (html) {
                    resultadosDiv.innerHTML = html;
                    resultadosDiv.style.display = 'block';
                } else {
                    resultadosDiv.innerHTML = '<div class="list-group-item text-muted">Interes ya seleccionado</div>';
                    resultadosDiv.style.display = 'block';
                }
            } else {
                resultadosDiv.innerHTML = '<div class="list-group-item text-muted">No se encontraron intereses</div>';
                resultadosDiv.style.display = 'block';
            }
        })
        .catch(error => {
            console.error('Error al buscar intereses:', error);
            const resultadosDiv = document.getElementById('resultados-intereses-edit');
            if (resultadosDiv) {
                resultadosDiv.innerHTML = '<div class="list-group-item text-danger">Error al buscar intereses</div>';
                resultadosDiv.style.display = 'block';
            }
        });
}

// Función para agregar un interés (Editar Cliente)
function agregarInteresEdit(id, text) {
    if (!interesesSeleccionadosEdit.some(i => i.id === id)) {
        interesesSeleccionadosEdit.push({ id, text });
        renderizarInteresesEdit();
        const resultados = document.getElementById('resultados-intereses-edit');
        if (resultados) resultados.style.display = 'none';
        const buscador = document.getElementById('buscador-intereses-edit');
        if (buscador) buscador.value = '';
    }
}

// Función para quitar un interés (Editar Cliente)
function quitarInteresEdit(id) {    
    interesesSeleccionadosEdit = interesesSeleccionadosEdit.filter(i => i.id != id);

    renderizarInteresesEdit();
}

// Función para renderizar los intereses seleccionados (Editar Cliente)
function renderizarInteresesEdit() {
    const container = document.getElementById('intereses-seleccionados-edit');
    if (!container) return;
    
    let html = '';
    
    if (interesesSeleccionadosEdit.length > 0) {
        html = '<div class="d-flex flex-wrap gap-1">';
        interesesSeleccionadosEdit.forEach(function(item) {
            html += `<span class="badge bg-primary d-inline-flex align-items-center" style="font-size: 14px; padding: 8px 12px;">
                        ${item.text}
                        <i class="bi bi-x-circle ms-1" style="cursor: pointer;" 
                           onclick="quitarInteresEdit(${item.id})"></i>
                    </span>`;
        });
        html += '</div>';
        html += `<input type="hidden" id="intereses_ids_edit" name="intereses_ids_edit" value="${interesesSeleccionadosEdit.map(i => i.id).join(',')}">`;
    } else {
        html = '<small class="text-muted">No hay intereses seleccionados</small>';
        html += `<input type="hidden" id="intereses_ids_edit" name="intereses_ids_edit" value="">`;
    }
    
    container.innerHTML = html;
}

// Función para cargar intereses al editar cliente
function cargarInteresesCliente(idCliente) {
    
    fetch('/clientes/' + idCliente + '/intereses')
        .then(response => {
            return response.json();
        })
        .then(data => {
            if (data.success && data.data) {
                interesesSeleccionadosEdit = data.data.map(item => ({
                    id: item.id_interes,
                    text: item.Descripcion
                }));
                renderizarInteresesEdit();
            } else {
                console.warn('No se encontraron intereses o error:', data);
            }
        })
        .catch(error => {
            console.error('Error al cargar intereses:', error);
        });
}

// ============================================
// INICIALIZAR EVENTOS DE INTERESES
// ============================================
document.addEventListener('DOMContentLoaded', function() {
    // ============================================
    // EVENTOS PARA NUEVO CLIENTE
    // ============================================
    const buscador = document.getElementById('buscador-intereses');
    if (buscador) {
        buscador.addEventListener('keyup', function() {
            clearTimeout(timeoutBusquedaIntereses);
            const term = this.value;
            timeoutBusquedaIntereses = setTimeout(() => buscarIntereses(term), 300);
        });
    }

    // Delegación de eventos para resultados (nuevo)
    document.addEventListener('click', function(e) {
        const target = e.target.closest('#resultados-intereses .list-group-item-action');
        if (target) {
            const id = parseInt(target.dataset.id);
            const text = target.dataset.text;
            agregarInteres(id, text);
        }
    });

    // Cerrar resultados al hacer clic fuera (nuevo)
    document.addEventListener('click', function(e) {
        const resultados = document.getElementById('resultados-intereses');
        const buscador = document.getElementById('buscador-intereses');
        if (resultados && buscador) {
            if (!e.target.closest('#buscador-intereses') && !e.target.closest('#resultados-intereses')) {
                resultados.style.display = 'none';
            }
        }
    });

    // ============================================
    // EVENTOS PARA EDITAR CLIENTE
    // ============================================
    const buscadorEdit = document.getElementById('buscador-intereses-edit');
    if (buscadorEdit) {
        buscadorEdit.addEventListener('keyup', function() {
            clearTimeout(timeoutBusquedaInteresesEdit);
            const term = this.value;
            timeoutBusquedaInteresesEdit = setTimeout(() => buscarInteresesEdit(term), 300);
        });
    }

    // Delegación de eventos para resultados (editar)
    document.addEventListener('click', function(e) {
        const target = e.target.closest('#resultados-intereses-edit .list-group-item-action');
        if (target) {
            const id = parseInt(target.dataset.id);
            const text = target.dataset.text;
            agregarInteresEdit(id, text);
        }
    });

    // Cerrar resultados al hacer clic fuera (editar)
    document.addEventListener('click', function(e) {
        const resultados = document.getElementById('resultados-intereses-edit');
        const buscador = document.getElementById('buscador-intereses-edit');
        if (resultados && buscador) {
            if (!e.target.closest('#buscador-intereses-edit') && !e.target.closest('#resultados-intereses-edit')) {
                resultados.style.display = 'none';
            }
        }
    });

    // ============================================
    // MODALES
    // ============================================
    // Modal nuevo cliente - limpiar intereses
    const modalNuevo = document.getElementById('modalNuevoCliente');
    if (modalNuevo) {
        const limpiarInteresesNuevoCliente = function() {
            interesesSeleccionados = [];
            renderizarIntereses();
            const buscador = document.getElementById('buscador-intereses');
            if (buscador) buscador.value = '';
            const resultados = document.getElementById('resultados-intereses');
            if (resultados) resultados.style.display = 'none';
        };
        modalNuevo.addEventListener('shown.bs.modal', limpiarInteresesNuevoCliente);
        modalNuevo.addEventListener('hidden.bs.modal', limpiarInteresesNuevoCliente);
    }

    // ============================================
    // SELECTOR DE RESULTADOS POR PÁGINA
    // ============================================
    window.inicializarSelectorPerPage('perPageSelect');
});
</script>
@endpush

@push('scripts')
<script>
window.crmOrdenListado.registrar('clientes-table-container', () => window.refrescarListadoClientes());
</script>
@endpush
