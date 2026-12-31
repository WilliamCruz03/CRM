@extends('layouts.app')

@section('title', 'Permisos de Usuarios - CRM')
@section('page-title', 'Gestión de Permisos')

@section('content')
<div class="container-fluid">
    <div class="page-header">
        <h3><i class="bi bi-key"></i> Gestión de Permisos</h3>
        <p class="text-muted">Administra los permisos de acceso de los usuarios del sistema</p>
    </div>

    @php
        $puedeVer = $permisos['ver'] ?? false;
        $puedeCrear = $permisos['crear'] ?? false;
        $puedeEditar = $permisos['editar'] ?? false;
        $puedeEliminar = $permisos['eliminar'] ?? false;
    @endphp

    @if($puedeVer || $puedeCrear)
    <div class="row mb-4 crm-toolbar">
        <div class="col-md-6">
            <div class="search-box crm-buscador-atajo">
                <i class="bi bi-search"></i>
                <input type="text" class="form-control" id="buscarUsuario" value="{{ request('q') }}" placeholder="Buscar usuario por nombre..." autocomplete="off">
                <button type="button" class="bi bi-x-circle-fill crm-buscador-limpiar" id="limpiarBuscarUsuario"
                style="position: absolute; top: 50%; transform: translateY(-50%); z-index: 10; color: #6c757d; cursor: pointer; display: none; font-size: 1.2rem; background: none; border: none; padding: 0; line-height: 1;"
                title="Limpiar búsqueda"></button>
                <span class="crm-buscador-tecla"><kbd>/</kbd><span>Buscar</span></span>
            </div>
        </div>
        <div class="col-md-6 text-end">
            @if($puedeCrear)
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalNuevoUsuario">
                <i class="bi bi-plus-circle"></i> Nuevo Usuario
            </button>
            @endif
        </div>
    </div>

    <div id="seguridad-table-container">@include('seguridad.permisos.partials.tabla')</div>
    @else
    <div class="alert alert-warning">
        <i class="bi bi-exclamation-triangle"></i> No tienes permiso para acceder a este módulo.
    </div>
    @endif
</div>

<!-- Modal Editar Permisos -->
@include('seguridad.usuarios.partials.modal-nuevo-usuario')
@include('seguridad.permisos.partials.modal-editar-permisos')
@endsection

@push('scripts')
<script>
let versionListadoSeguridad = 0;
window.refrescarListadoSeguridad = async function() {
    const contenedor = document.getElementById('seguridad-table-container');
    if (!contenedor) return;
    const version = ++versionListadoSeguridad;
    const url = new URL(window.location.href);
    const texto = document.getElementById('buscarUsuario').value.trim();
    const termino = texto.length >= 3 ? texto : '';
    if ((url.searchParams.get('q') || '') !== termino) url.searchParams.delete('page');
    if (termino) url.searchParams.set('q', termino);
    else url.searchParams.delete('q');
    contenedor.setAttribute('aria-busy', 'true');
    try {
        const respuesta = await fetch(url.href, {headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, cache: 'no-store'});
        if (!respuesta?.ok) throw new Error('Consulta fallida');
        const datos = await respuesta.json();
        if (typeof datos.html !== 'string') throw new Error('Respuesta inesperada');
        if (version !== versionListadoSeguridad) return;
        contenedor.innerHTML = datos.html;
        window.history.replaceState(null, '', url);
        window.inicializarSelectorPerPage?.('perPageSelect');
        window.crmGuardado.consultaCorrecta(contenedor);
        return true;
    } catch {
        if (version === versionListadoSeguridad) window.crmGuardado.consultaFallida(contenedor, () => window.refrescarListadoSeguridad());
        return false;
    } finally {
        if (version === versionListadoSeguridad) contenedor.removeAttribute('aria-busy');
    }
};
// Buscar sobre el mismo listado paginado para conservar orden, permisos y filtros.
let timeoutBusquedaPermisos = null;
document.getElementById('buscarUsuario')?.addEventListener('input', function() {
    clearTimeout(timeoutBusquedaPermisos);
    ++versionListadoSeguridad;
    document.getElementById('seguridad-table-container')?.removeAttribute('aria-busy');
    const termino = this.value.trim();
    if (!termino) window.refrescarListadoSeguridad();
    else if (termino.length >= 3) timeoutBusquedaPermisos = setTimeout(window.refrescarListadoSeguridad, 300);
});

// Delegación de eventos para botones de edición
document.addEventListener('click', function(e) {
    const btn = e.target.closest('[data-bs-toggle="modal"][data-bs-target="#modalEditarPermisos"]');
    if (btn) {
        const usuarioId = btn.getAttribute('data-usuario-id');
        if (usuarioId) {
            cargarDatosPermisos(usuarioId);
        }
    }
});

document.addEventListener('DOMContentLoaded', function() {
    window.inicializarSelectorPerPage('perPageSelect');
});
document.getElementById('limpiarBuscarUsuario')?.addEventListener('click', () => {
    const campo = document.getElementById('buscarUsuario');
    campo.value = '';
    campo.dispatchEvent(new Event('input'));
    campo.focus();
});
</script>
@endpush

@push('scripts')
<script>
window.crmOrdenListado.registrar('seguridad-table-container', () => window.refrescarListadoSeguridad());
</script>
@endpush
