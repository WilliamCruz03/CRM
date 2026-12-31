@extends('layouts.app')

@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator $contactos */
@endphp

@section('title', 'Agenda de Próximos Contactos')
@section('page-title', 'Agenda de Próximos Contactos')

@section('content')
<div class="container-fluid">
    <div class="page-header">
        <h3><i class="bi bi-calendar-week"></i> Gestión de Agendas</h3>
        <p class="text-muted">Gestiona los recordatorios de contacto con clientes</p>
    </div>
    <div class="row mb-4 crm-toolbar">
        <div class="col-md-6">
            <div class="search-box crm-buscador-atajo">
                <i class="bi bi-search"></i>
                <input type="text" class="form-control" id="buscarContacto" placeholder="Buscar por cliente o asunto..." autocomplete="off">
                <button type="button" class="bi bi-x-circle-fill crm-buscador-limpiar" id="limpiarBuscarContacto"
                style="position: absolute; top: 50%; transform: translateY(-50%); z-index: 10; color: #6c757d; cursor: pointer; display: none; font-size: 1.2rem; background: none; border: none; padding: 0; line-height: 1;"
                title="Limpiar búsqueda"></button>
                <span class="crm-buscador-tecla"><kbd>/</kbd><span>Buscar</span></span>
            </div>
        </div>
        <div class="col-md-6 text-end">
            @if($permisos['crear'])
                <button type="button" class="btn btn-primary" id="btnNuevoContacto">
                    <i class="bi bi-plus-circle"></i> Nueva Agenda
                </button>
            @endif
        </div>
    </div>

    <div class="row mb-4">
        <div class="col-md-12">
            <div class="d-flex justify-content-end align-items-center gap-2">
                <span class="text-muted"><i class="bi bi-funnel"></i> Filtrar por:</span>
                <select id="filtroEstado" class="form-select w-auto" style="width: auto;">
                    <option value="todos">Todos</option>
                    <option value="1">Pendiente</option>
                    <option value="2">Realizado</option>
                </select>
                <span class="text-muted ms-2"><i class="bi bi-calendar-week"></i> Período:</span>
                <select id="filtroPeriodo" class="form-select w-auto" style="width: auto;">
                    <option value="todos">Todos</option>
                    <option value="hoy">Hoy</option>
                    <option value="semana">Esta semana</option>
                    <option value="mes">Este mes</option>
                </select>
            </div>
        </div>
    </div>

        <!-- Modal Motivo Reagenda -->
    <div class="modal fade" id="modalMotivoReagenda" tabindex="-1" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title">
                        <i class="bi bi-arrow-repeat"></i> Reagendar contacto
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info">
                        <strong>Contacto a reagendar:</strong> <span id="reagenda_contacto_nombre"></span>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Motivo de reagenda <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="motivo_reagenda" rows="3" 
                                placeholder="Ingrese el motivo por el cual se reagenda este contacto..." required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-warning" id="btnConfirmarReagenda">
                        <i class="bi bi-arrow-repeat"></i> Continuar con reagenda
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div id="agenda-table-container">@include('ventas.agenda_contactos.partials.tabla')</div>
</div>

@include('ventas.agenda_contactos.partials.modal-nuevo-contacto')
@include('ventas.agenda_contactos.partials.modal-editar-contacto')

<style>
    .search-box {
        position: relative;
    }
    .search-box i {
        position: absolute;
        left: 10px;
        top: 50%;
        transform: translateY(-50%);
        color: #6c757d;
    }
    .search-box input {
        padding-left: 35px;
    }
    .btn-action {
        margin: 0 2px;
    }
    .highlight-row {
    background-color: #fff3cd !important;
    transition: background-color 0.5s ease;
    }
</style>
@endsection

@push('scripts')
<script>
const permisos = {
    crear: {{ $permisos['crear'] ? 'true' : 'false' }},
    editar: {{ $permisos['editar'] ? 'true' : 'false' }},
    eliminar: {{ $permisos['eliminar'] ? 'true' : 'false' }}
};

// ============================================
// FILTROS
// ============================================
window.crmOrdenListado.registrar('agenda-table-container', () => window.refrescarListadoAgenda());

window.refrescarListadoAgenda = async function() {
    const contenedor = document.getElementById('agenda-table-container');
    if (!contenedor) return;
    contenedor.setAttribute('aria-busy', 'true');
    try {
        const respuesta = await fetch(window.location.href, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            cache: 'no-store'
        });
        if (!respuesta?.ok) throw new Error('Consulta fallida');
        const datos = await respuesta.json();
        if (typeof datos.html !== 'string') throw new Error('Respuesta inesperada');
        contenedor.innerHTML = datos.html;
        window._contactosFilasOriginales = null;
        filtrarContactos();
        window.inicializarSelectorPerPage?.('perPageSelect');
        window.crmGuardado.consultaCorrecta(contenedor);
    } catch {
        window.crmGuardado.consultaFallida(contenedor, () => window.refrescarListadoAgenda());
    } finally {
        contenedor.removeAttribute('aria-busy');
    }
};

function filtrarContactos() {
    const tbody = document.getElementById('contactosTableBody');
    const searchTerm = document.getElementById('buscarContacto')?.value.toLowerCase().trim() || '';
    const estadoFiltro = document.getElementById('filtroEstado')?.value || 'todos';
    const periodoFiltro = document.getElementById('filtroPeriodo')?.value || 'todos';

    // ============================================
    // Spinner + fade: solo si hay búsqueda activa (>= 3)
    // ============================================
    const hayBusquedaActiva = searchTerm.length >= 3;

    if (hayBusquedaActiva) {
        // 1) Guardar las filas originales en memoria (por si el spinner las reemplaza)
        if (!window._contactosFilasOriginales || window._contactosFilasOriginales.length === 0) {
            window._contactosFilasOriginales = Array.from(tbody.querySelectorAll('tr')).map(tr => tr.cloneNode(true));
        }

        // 2) Mostrar spinner reemplazando el contenido del tbody
        tbody.innerHTML = `
            <tr>
                <td colspan="6" class="text-center py-5">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Buscando contactos...</span>
                    </div>
                    <p class="mt-2 text-muted">Buscando contactos...</p>
                </td>
            </tr>
        `;

        // 3) Después de un instante, restaurar filas y filtrar
        setTimeout(() => {
            // Restaurar filas originales
            tbody.innerHTML = '';
            window._contactosFilasOriginales.forEach(tr => tbody.appendChild(tr.cloneNode(true)));

            // Filtrar
            ejecutarFiltradoContactos(tbody, searchTerm, estadoFiltro, periodoFiltro);
        }, 120);

        return;
    }

    // Sin búsqueda activa: asegurar que las filas originales estén en el DOM
    if (window._contactosFilasOriginales && window._contactosFilasOriginales.length > 0) {
        const filasActuales = tbody.querySelectorAll('tr').length;
        // Si el tbody está vacío o solo tiene el mensaje de "no results", restaurar
        if (filasActuales === 0 || (filasActuales === 1 && tbody.querySelector('#no-results-row'))) {
            tbody.innerHTML = '';
            window._contactosFilasOriginales.forEach(tr => tbody.appendChild(tr.cloneNode(true)));
        }
    }

    // Filtrar directo con fade breve
    tbody.classList.add('filtrando');
    ejecutarFiltradoContactos(tbody, searchTerm, estadoFiltro, periodoFiltro);
    setTimeout(() => tbody.classList.remove('filtrando'), 80);
}

function ejecutarFiltradoContactos(tbody, searchTerm, estadoFiltro, periodoFiltro) {
    const hoy = new Date();
    const inicioSemana = new Date(hoy);
    inicioSemana.setDate(hoy.getDate() - hoy.getDay());
    const finSemana = new Date(inicioSemana);
    finSemana.setDate(inicioSemana.getDate() + 6);

    const rows = tbody.querySelectorAll('tr');
    let visibleCount = 0;

    const estadoFiltroStr = String(estadoFiltro).trim();
    const periodoFiltroStr = String(periodoFiltro).trim();

    rows.forEach(row => {
        // Saltar la fila de "sin resultados" si existe
        if (row.id === 'no-results-row') return;
        if (row.querySelector('td[colspan]')) return;

        const texto = row.textContent.toLowerCase();
        const estado = String(row.dataset.estado || '').trim();
        const fechaStr = row.dataset.fecha || '';
        const fecha = new Date(fechaStr);

        let coincideTexto = !searchTerm || texto.includes(searchTerm);
        let coincideEstado = estadoFiltroStr === 'todos' || estado === estadoFiltroStr;
        let coincidePeriodo = true;

        if (periodoFiltroStr === 'hoy') {
            coincidePeriodo = fecha.toDateString() === hoy.toDateString();
        } else if (periodoFiltroStr === 'semana') {
            coincidePeriodo = fecha >= inicioSemana && fecha <= finSemana;
        } else if (periodoFiltroStr === 'mes') {
            coincidePeriodo = fecha.getMonth() === hoy.getMonth() && fecha.getFullYear() === hoy.getFullYear();
        }

        const coincide = coincideTexto && coincideEstado && coincidePeriodo;
        row.style.display = coincide ? '' : 'none';
        if (coincide) visibleCount++;
    });

    // Eliminar mensaje anterior
    let noResultsRow = document.getElementById('no-results-row');
    if (noResultsRow) noResultsRow.remove();

    // Mostrar mensaje si no hay resultados y hay filtros activos
    const hayFiltrosActivos = searchTerm.length > 0 || estadoFiltroStr !== 'todos' || periodoFiltroStr !== 'todos';

    if (visibleCount === 0 && hayFiltrosActivos) {
        noResultsRow = document.createElement('tr');
        noResultsRow.id = 'no-results-row';

        let mensaje = 'No se encontraron contactos';
        if (searchTerm) {
            mensaje += ` para "<strong>${escapeHtml(searchTerm)}</strong>"`;
        }
        if (estadoFiltroStr !== 'todos') {
            const estadoTexto = estadoFiltroStr === '1' ? 'pendientes' : (estadoFiltroStr === '2' ? 'realizados' : estadoFiltroStr);
            mensaje += ` con estado <strong>${estadoTexto}</strong>`;
        }
        if (periodoFiltroStr !== 'todos') {
            const periodos = { hoy: 'hoy', semana: 'esta semana', mes: 'este mes' };
            mensaje += ` en <strong>${periodos[periodoFiltroStr] || periodoFiltroStr}</strong>`;
        }

        const colspan = tbody.querySelector('tr:not([id="no-results-row"])')?.querySelectorAll('td').length || 6;

        noResultsRow.innerHTML = `
            <td colspan="${colspan}" class="text-center py-4">
                <i class="bi bi-search" style="font-size: 2rem; color: #ccc;"></i>
                <p class="text-muted mt-2">${mensaje}</p>
                <button class="btn btn-sm btn-outline-primary" onclick="limpiarFiltrosContactos()">
                    <i class="bi bi-arrow-left"></i> Ver todos los contactos
                </button>
            </td>
        `;
        tbody.appendChild(noResultsRow);
    }

    // Quitar clase de filtrado
    tbody.classList.remove('filtrando');
}

// ============================================
// LIMPIAR FILTROS
// ============================================
function limpiarFiltrosContactos() {
    const buscar = document.getElementById('buscarContacto');
    const estado = document.getElementById('filtroEstado');
    const periodo = document.getElementById('filtroPeriodo');
    
    if (buscar) buscar.value = '';
    if (estado) estado.value = 'todos';
    if (periodo) periodo.value = 'todos';
    
    // Actualizar el botón de limpiar búsqueda
    const btnLimpiar = document.getElementById('limpiarBuscarContacto');
    if (btnLimpiar) btnLimpiar.style.display = 'none';
    
    filtrarContactos();
}

document.getElementById('filtroEstado')?.addEventListener('change', filtrarContactos);
document.getElementById('filtroPeriodo')?.addEventListener('change', filtrarContactos);
document.getElementById('buscarContacto')?.addEventListener('input', filtrarContactos);

// ============================================
// NUEVO CONTACTO
// ============================================
document.getElementById('btnNuevoContacto')?.addEventListener('click', function() {
    // Limpiar campos manualmente en lugar de reset()
    const clienteIdInput = document.getElementById('cliente_id_nuevo');
    const buscarInput = document.getElementById('buscarClienteNuevo');
    const clienteSeleccionado = document.getElementById('clienteSeleccionadoNuevo');
    const resultadosDiv = document.getElementById('resultadosClientesNuevo');
    const asunto = document.getElementById('asunto_nuevo');
    const fecha = document.getElementById('fecha_nuevo');
    const hora = document.getElementById('hora_nuevo');
    const tipo = document.getElementById('tipo_nuevo');
    const recordatorio = document.getElementById('recordatorio_minutos_nuevo');
    const comentario = document.getElementById('comentario_nuevo');
    
    // Limpiar cliente
    if (clienteIdInput) clienteIdInput.value = '';
    if (buscarInput) buscarInput.value = '';
    if (clienteSeleccionado) clienteSeleccionado.style.display = 'none';
    if (resultadosDiv) resultadosDiv.style.display = 'none';
    
    // Limpiar campos del formulario
    if (asunto) asunto.value = '';
    if (tipo) tipo.value = '';
    if (recordatorio) recordatorio.value = '';
    if (comentario) comentario.value = '';
    
    // Establecer fecha y hora por defecto
    const hoy = new Date().toISOString().split('T')[0];
    const horaActual = new Date().toLocaleTimeString('es-MX', { hour12: false }).substring(0, 5);
    if (fecha) fecha.value = hoy;
    if (hora) hora.value = horaActual;
    
    new bootstrap.Modal(document.getElementById('modalNuevoContacto')).show();
});

// ============================================
// EDITAR CONTACTO
// ============================================
window.editarContacto = function(id) {
    fetch(`/ventas/agenda-contactos/${id}/edit`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Datos básicos
                document.getElementById('contacto_id_edit').value = data.data.id_agenda_contacto;
                document.getElementById('cliente_id_edit').value = data.data.id_cliente;
                document.getElementById('asunto_edit').value = data.data.asunto;
                document.getElementById('fecha_edit').value = data.data.fecha;
                document.getElementById('hora_edit').value = data.data.hora.substring(0, 5);
                document.getElementById('tipo_edit').value = data.data.tipo;
                document.getElementById('recordatorio_minutos_edit').value = data.data.recordatorio_minutos || '';
                document.getElementById('comentario_edit').value = data.data.comentario || '';
                
                // Datos del cliente (solo lectura)
                document.getElementById('cliente_nombre_edit').innerHTML = data.data.nombre_cliente || 'N/A';
                
                let contactoHtml = '';
                if (data.data.telefono1) {
                    contactoHtml += `<i class="bi bi-telephone"></i> ${data.data.telefono1} `;
                }
                if (data.data.email1) {
                    contactoHtml += ` | <i class="bi bi-envelope"></i> ${data.data.email1}`;
                }
                document.getElementById('cliente_contacto_edit').innerHTML = contactoHtml || 'Sin contacto';
                
                if (data.data.domicilio) {
                    document.getElementById('cliente_direccion_edit').innerHTML = `<i class="bi bi-geo-alt"></i> ${data.data.domicilio}`;
                } else {
                    document.getElementById('cliente_direccion_edit').innerHTML = '';
                }
                
                new bootstrap.Modal(document.getElementById('modalEditarContacto')).show();
            }
        })
        .catch(error => console.error('Error:', error));
};

// ============================================
// MARCAR REALIZADO
// ============================================
window.marcarRealizado = function(id, nombre) {
    window.confirmarEliminar('contacto_realizado', id, nombre, function() {
        const estadoGuardado = window.crmGuardado.iniciar(document.getElementById('btnConfirmarEliminar'));
        if (!estadoGuardado) return;
        fetch(`/ventas/agenda-contactos/${id}/estado`, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({ estado: 2 })
        })
        .then(window.crmGuardado.leerRespuesta)
        .then(data => {
            if (data.success) {
                estadoGuardado.confirmar('agenda-table-container');
                if (window.mostrarToast) window.mostrarToast(data.message, 'success');
                window.refrescarListadoAgenda();
            } else {
                if (window.mostrarToast) window.mostrarToast(data.message, 'danger');
            }
        })
        .catch(error => {
            estadoGuardado.fallo(error);
        }).finally(() => estadoGuardado.terminar());
    });
};

// ============================================
// ELIMINAR CONTACTO
// ============================================
window.confirmarEliminarContacto = function(id, nombre) {
    window.confirmarEliminar('agenda_contacto', id, nombre, function() {
        const estadoGuardado = window.crmGuardado.iniciar(document.getElementById('btnConfirmarEliminar'));
        if (!estadoGuardado) return;
        fetch(`/ventas/agenda-contactos/${id}`, {
            method: 'DELETE',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            }
        })
        .then(window.crmGuardado.leerRespuesta)
        .then(data => {
            if (data.success) {
                estadoGuardado.confirmar('agenda-table-container');
                if (window.mostrarToast) window.mostrarToast(data.message, 'success');
                window.refrescarListadoAgenda();
            } else {
                if (window.mostrarToast) window.mostrarToast(data.message, 'danger');
            }
        })
        .catch(error => {
            estadoGuardado.fallo(error);
        }).finally(() => estadoGuardado.terminar());
    });
};

// ============================================
// REAGENDAR CONTACTO
// ============================================
// Variables para reagenda
let reagendaIdOriginal = null;
let reagendaMotivo = null;

window.reagendarContacto = function(id, nombre) {
    reagendaIdOriginal = id;
    reagendaMotivo = null;
    document.getElementById('reagenda_contacto_nombre').textContent = nombre;
    document.getElementById('motivo_reagenda').value = '';
    new bootstrap.Modal(document.getElementById('modalMotivoReagenda')).show();
};

document.getElementById('btnConfirmarReagenda')?.addEventListener('click', function() {
    const motivo = document.getElementById('motivo_reagenda').value.trim();
    
    if (!motivo) {
        if (window.mostrarToast) window.mostrarToast('Ingrese el motivo de la reagenda', 'warning');
        return;
    }
    
    const btn = this;

    
    const estadoGuardado = window.crmGuardado.iniciar(document.getElementById('btnConfirmarReagenda'));
    if (!estadoGuardado) return;
    fetch(`/ventas/agenda-contactos/${reagendaIdOriginal}/reagendar`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': '{{ csrf_token() }}'
        },
        body: JSON.stringify({ motivo: motivo })
    })
    .then(window.crmGuardado.leerRespuesta)
    .then(data => {
        if (data.success) {
            estadoGuardado.confirmar('agenda-table-container');
            // Guardar motivo y datos para cuando se guarde el nuevo contacto
            reagendaMotivo = data.motivo;
            
            if (window.mostrarToast) window.mostrarToast(data.message, 'success');
            
            // Abrir modal nuevo con los datos del cliente pre-cargados
            abrirNuevoConDatosCliente(data.nuevo_contacto);
            
            const modal = bootstrap.Modal.getInstance(document.getElementById('modalMotivoReagenda'));
            modal.hide();
        } else {
            if (window.mostrarToast) window.mostrarToast(data.message, 'danger');
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-arrow-repeat"></i> Continuar con reagenda';
        }
    })
    .catch(error => {
        console.error('Error:', error);
        estadoGuardado.fallo(error);
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-arrow-repeat"></i> Continuar con reagenda';
    }).finally(() => estadoGuardado.terminar());
});

// Función para abrir modal nuevo con datos del cliente pre-cargados
function abrirNuevoConDatosCliente(datos) {
    // Limpiar campos del modal nuevo
    document.getElementById('cliente_id_nuevo').value = datos.id_cliente;
    document.getElementById('buscarClienteNuevo').value = datos.nombre_cliente;
    document.getElementById('asunto_nuevo').value = datos.asunto;
    document.getElementById('tipo_nuevo').value = datos.tipo;
    document.getElementById('comentario_nuevo').value = datos.comentario || '';
    document.getElementById('recordatorio_minutos_nuevo').value = datos.recordatorio_minutos || '';
    
    // Guardar el ID del origen para el nuevo registro
    document.getElementById('agenda_origen').value = datos.id_original;
    
    // Mostrar cliente seleccionado
    let html = `<div><strong>${datos.nombre_cliente}</strong>`;
    if (datos.telefono1) {
        html += `<br><small class="text-muted"><i class="bi bi-telephone"></i> ${datos.telefono1}</small>`;
    }
    if (datos.email1) {
        html += `<br><small class="text-muted"><i class="bi bi-envelope"></i> ${datos.email1}</small>`;
    }
    if (datos.domicilio) {
        html += `<br><small class="text-muted"><i class="bi bi-geo-alt"></i> ${datos.domicilio}</small>`;
    }
    html += `</div>`;
    
    document.getElementById('clienteInfoNuevo').innerHTML = html;
    document.getElementById('clienteSeleccionadoNuevo').style.display = 'block';
    
    // Usar fecha y hora del registro original si existen, si no, usar valores por defecto
    if (datos.fecha_original && datos.hora_original) {
        document.getElementById('fecha_nuevo').value = datos.fecha_original;
        document.getElementById('hora_nuevo').value = datos.hora_original;
    } else {
        // Fecha y hora por defecto (hoy + 1 hora)
        const hoy = new Date();
        const fechaDefault = hoy.toISOString().split('T')[0];
        const horaActual = `${hoy.getHours().toString().padStart(2, '0')}:${hoy.getMinutes().toString().padStart(2, '0')}`;
        document.getElementById('fecha_nuevo').value = fechaDefault;
        document.getElementById('hora_nuevo').value = horaActual;
    }
    
    new bootstrap.Modal(document.getElementById('modalNuevoContacto')).show();
}

// Resetear botón cuando se cierra el modal de motivo
document.getElementById('modalMotivoReagenda')?.addEventListener('hidden.bs.modal', function() {
    const btn = document.getElementById('btnConfirmarReagenda');
    if (btn) {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-arrow-repeat"></i> Continuar con reagenda';
    }
    reagendaIdOriginal = null;
    reagendaMotivo = null;
});

// ============================================
// POLLING LIGERO PARA ACTUALIZAR TABLA DE AGENDA
// ============================================
let pollingAgendaInterval = null;
let ultimoIdAgenda = {{ $contactos->isNotEmpty() ? $contactos->first()->id_agenda_contacto : 0 }};

function iniciarPollingAgenda() {
    if (pollingAgendaInterval) clearInterval(pollingAgendaInterval);
    
    pollingAgendaInterval = setInterval(() => {
        fetch(`/api/actualizar-tabla?modulo=agenda&ultimo_id=${ultimoIdAgenda}`)
            .then(response => response.json())
            .then(data => {
                if (data.hay_cambios && data.registros && data.registros.length > 0) {
                    data.registros.forEach(registro => {
                        actualizarFilaAgenda(registro);
                    });
                    ultimoIdAgenda = data.ultimo_id;
                }
            })
            .catch(error => console.error('Error en polling agenda:', error));
    }, 60000);
}

function actualizarFilaAgenda(contacto) {
    const fila = document.getElementById(`agenda-row-${contacto.id_agenda_contacto}`);
    
    if (fila) {
        const estadoBadge = fila.querySelector('.badge-estado');
        if (estadoBadge) {
            estadoBadge.className = `badge bg-${contacto.estado_color} badge-estado`;
            estadoBadge.textContent = contacto.estado_nombre;
        }
    } else if (contacto.es_nuevo) {
        window.refrescarListadoAgenda();
    }
}

document.addEventListener('DOMContentLoaded', function() {
    iniciarPollingAgenda();
});

window.addEventListener('beforeunload', function() {
    if (pollingAgendaInterval) clearInterval(pollingAgendaInterval);
});

document.addEventListener('DOMContentLoaded', function() {
    window.inicializarSelectorPerPage('perPageSelect');
});
document.getElementById('limpiarBuscarContacto')?.addEventListener('click', () => {
    const campo = document.getElementById('buscarContacto');
    campo.value = '';
    campo.dispatchEvent(new Event('input'));
    campo.focus();
});
</script>
@endpush
