@extends('layouts.app')

@section('title', 'Intereses - CRM')
@section('page-title', 'Registro de Intereses')

@section('content')
<div class="container-fluid">
    <div class="page-header">
        <h3><i class="bi bi-star"></i> Registro de Intereses</h3>
        <p class="text-muted">Gestiona el catálogo de intereses de clientes</p>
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
            @if($puedeVer)
            <div class="search-box crm-buscador-atajo">
                <i class="bi bi-search"></i>
                <input type="text" class="form-control" id="buscarInteres" value="{{ request('q') }}" placeholder="Buscar interés..." autocomplete="off">
                <button type="button" class="bi bi-x-circle-fill crm-buscador-limpiar" id="limpiarBuscarInteres"
                style="position: absolute; top: 50%; transform: translateY(-50%); z-index: 10; color: #6c757d; cursor: pointer; display: none; font-size: 1.2rem; background: none; border: none; padding: 0; line-height: 1;"
                title="Limpiar búsqueda"></button>
                <span class="crm-buscador-tecla"><kbd>/</kbd><span>Buscar</span></span>
            </div>
            @endif
        </div>
        <div class="col-md-6 text-end">
            @if($puedeCrear)
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalNuevoInteres">
                <i class="bi bi-plus-circle"></i> Nuevo Interés
            </button>
            @endif
        </div>
    </div>
    @endif

    @if($puedeVer)
    <div id="intereses-table-container">@include('clientes.intereses.partials.tabla')</div>
    @elseif($puedeCrear)
    <div class="card">
        <div class="card-body text-center py-5">
            <i class="bi bi-star" style="font-size: 3rem; color: #ccc;"></i>
            <p class="text-muted mt-3">No tienes permiso para ver el listado de intereses, pero puedes crear nuevos.</p>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalNuevoInteres">
                <i class="bi bi-plus-circle"></i> Crear nuevo interés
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
@include('clientes.intereses.partials.modal-nuevo-interes')
@include('clientes.intereses.partials.modal-editar-interes')
@endsection

@push('scripts')
<script>
let interesActualId = null;
let timeoutIdInteres;

function editarInteres(id) {
    interesActualId = id;
    
    fetch(`/intereses/${id}/edit`, {
        headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            document.getElementById('edit_interes_id').value = data.data.id_interes;
            document.getElementById('edit_interes_descripcion').value = data.data.Descripcion;
            
            const modal = new bootstrap.Modal(document.getElementById('modalEditarInteres'));
            modal.show();
        } else {
            if (window.mostrarToast) window.mostrarToast('Error al cargar los datos', 'danger');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        if (window.mostrarToast) window.mostrarToast('Error de conexión', 'danger');
    });
}

let versionIntereses = 0;
window.refrescarListadoIntereses = async function() {
    const contenedor = document.getElementById('intereses-table-container');
    if (!contenedor) return;
    const version = ++versionIntereses;
    const url = new URL(window.location.href);
    const termino = document.getElementById('buscarInteres').value.trim();
    if ((url.searchParams.get('q') || '') !== termino) url.searchParams.delete('page');
    if (termino) url.searchParams.set('q', termino);
    else url.searchParams.delete('q');
    contenedor.setAttribute('aria-busy', 'true');
    try {
        const respuesta = await fetch(url.href, {headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, cache: 'no-store'});
        if (!respuesta?.ok) throw new Error('Consulta fallida');
        const datos = await respuesta.json();
        if (typeof datos.html !== 'string') throw new Error('Respuesta inesperada');
        if (version !== versionIntereses) return;
        contenedor.innerHTML = datos.html;
        window.history.replaceState(null, '', url);
        window.inicializarSelectorPerPage?.('perPageSelect');
        window.crmGuardado.consultaCorrecta(contenedor);
        return true;
    } catch {
        if (version === versionIntereses) window.crmGuardado.consultaFallida(contenedor, () => window.refrescarListadoIntereses());
        return false;
    } finally {
        if (version === versionIntereses) contenedor.removeAttribute('aria-busy');
    }
};
const buscadorIntereses = document.getElementById('buscarInteres');
buscadorIntereses?.addEventListener('input', () => {
    clearTimeout(timeoutIdInteres);
    ++versionIntereses;
    document.getElementById('limpiarBuscarInteres').style.display = buscadorIntereses.value ? '' : 'none';
    timeoutIdInteres = setTimeout(window.refrescarListadoIntereses, 300);
});
document.getElementById('limpiarBuscarInteres')?.addEventListener('click', () => {
    buscadorIntereses.value = '';
    buscadorIntereses.dispatchEvent(new Event('input'));
    buscadorIntereses.focus();
});

document.addEventListener('DOMContentLoaded', function() {
    window.inicializarSelectorPerPage('perPageSelect');
});
</script>
@endpush
@push('scripts')
<script>
window.crmOrdenListado.registrar('intereses-table-container', () => window.refrescarListadoIntereses());
</script>
@endpush
