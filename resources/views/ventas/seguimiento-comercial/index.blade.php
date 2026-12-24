@extends('layouts.app')
@section('title', 'Seguimiento comercial - CRM')
@section('page-title', 'Seguimiento comercial')
@section('content')
<div class="container-fluid seguimiento-comercial" data-seguimiento-comercial>
    <div class="page-header">
        <h3><i class="bi bi-person-lines-fill"></i> Seguimiento comercial</h3>
        <p class="text-muted">Consulta los clientes y su historial de compras para preparar el contacto comercial.</p>
    </div>
    <div class="card">
        <div class="card-body">
            <form method="get" class="crm-toolbar mb-4" data-busqueda-clientes>
                <label for="buscarSeguimientoComercial" class="form-label">Buscar cliente</label>
                <div class="search-box crm-buscador-atajo">
                    <i class="bi bi-search"></i>
                    <input type="text" id="buscarSeguimientoComercial" name="q" class="form-control" value="{{ request('q') }}" placeholder="Buscar por nombre, teléfono o ID..." autocomplete="off" maxlength="150">
                    <button type="button" class="bi bi-x-circle-fill seguimiento-limpiar crm-buscador-limpiar" data-limpiar-busqueda title="Limpiar búsqueda" @if(!request('q')) hidden @endif></button>
                    <span class="crm-buscador-tecla"><kbd>/</kbd><span>Buscar</span></span>
                </div>
                <p class="form-text mb-0">Clientes y prospectos de todas las sucursales. Escribe al menos 3 caracteres.</p>
            </form>
            @include('ventas.seguimiento-comercial.partials.estado-carga')
            <div data-resultados>
                @include('ventas.seguimiento-comercial.partials.clientes')
            </div>
        </div>
    </div>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/seguimiento-comercial.js') }}?v={{ filemtime(public_path('js/seguimiento-comercial.js')) }}" defer></script>
@endpush
