@extends('layouts.app')
@section('title', 'Seguimiento comercial - ' . $cliente->nombre_completo)
@section('page-title', 'Detalle de seguimiento comercial')
@section('content')
<div class="container-fluid seguimiento-comercial seguimiento-detalle" data-seguimiento-comercial>
    <div class="card mb-4 contacto-cabecera">
        <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-4">
            <div class="contacto-identidad">
                <h3 class="mb-2"><i class="bi bi-person-lines-fill text-primary"></i> {{ $cliente->nombre_completo }}</h3>
                <span class="text-muted">ID cliente: {{ $cliente->id_Cliente }}</span>
                <div class="mt-3"><a class="btn btn-outline-secondary btn-sm" href="{{ route('ventas.seguimiento-comercial.index', ['q' => request('volver_q'), 'page' => request('volver_pagina', 1), 'per_page' => request('volver_por_pagina', 15), 'orden' => request('volver_orden', 'nombre'), 'direccion' => request('volver_direccion', 'asc')]) }}"><i class="bi bi-arrow-left"></i> Volver al listado</a></div>
            </div>
            <div class="contacto-patron">
                <div class="d-flex align-items-center gap-2 mb-2"><i class="bi bi-bag-check text-primary"></i><span>Patrón de compra</span></div>
                <strong>{{ $patron['nombre'] }}</strong>
                <p class="mb-0 mt-2">{{ $patron['codigo'] === 'consecutivo' ? 'Misma familia en 3 o más fechas durante los últimos 90 días.' : ($patron['codigo'] === 'aleatorio' ? 'No se detectó recurrencia de una familia en los últimos 90 días.' : ($patron['codigo'] === 'sin_compras' ? 'Sin compras asociadas desde 2025.' : 'Solo se registra una fecha de compra desde 2025.')) }}</p>
            </div>
        </div>
    </div>
    <div class="card mb-4">
        <div class="card-header bg-white"><h5 class="mb-0"><i class="bi bi-person-vcard me-2"></i>Datos del cliente</h5></div>
        <div class="card-body">
            <div class="row g-4">
                <div class="col-md-6 col-xl-3"><div class="text-muted small mb-2">Teléfono principal</div><div>{{ $cliente->telefono1 ?: 'Sin teléfono' }}</div></div>
                <div class="col-md-6 col-xl-3"><div class="text-muted small mb-2">Teléfono secundario</div><div>{{ $cliente->telefono2 ?: 'Sin teléfono' }}</div></div>
                <div class="col-md-6 col-xl-3"><div class="text-muted small mb-2">Correo</div><div class="text-break">{{ $cliente->email1 ?: 'Sin correo' }}</div></div>
                <div class="col-md-6 col-xl-3"><div class="text-muted small mb-2">Dirección o referencia</div><div>{{ $cliente->Domicilio ?: 'Sin dirección registrada' }}</div></div>
            </div>
        </div>
    </div>
    @include('ventas.seguimiento-comercial.partials.contacto')
    <div class="card">
        <div class="card-header bg-white"><h5 class="mb-0"><i class="bi bi-bag"></i> Historial de compras</h5></div>
        <div class="card-body">
            <p class="text-muted">Del 01/01/2025 al {{ $hasta->format('d/m/Y') }} · Todas las sucursales · Sin ventas canceladas ni devoluciones.</p>
            <p class="form-text">Patrón: misma familia en 3 fechas distintas durante los últimos 90 días = consecutivo. El resto es aleatorio; sin compras o una sola fecha se muestra información específica.</p>
            <div class="row g-3 mb-4 seguimiento-resumen">
                <div class="col-md-4"><div class="text-muted small">Tickets de compra</div><strong>{{ number_format($resumen['tickets']) }}</strong></div>
                <div class="col-md-4"><div class="text-muted small">Importe comprado</div><strong>${{ number_format((float) $resumen['importe'], 2) }}</strong></div>
                <div class="col-md-4"><div class="text-muted small">Última compra</div><strong>{{ $resumen['ultima_compra'] ? \Carbon\Carbon::parse($resumen['ultima_compra'])->format('d/m/Y') : 'Sin compras registradas' }}</strong></div>
            </div>
            @if(!trim((string) $cliente->idtarjetaclientefrecuente))
            <div class="alert alert-info">Este cliente no tiene tarjeta de cliente frecuente; no es posible asociar su historial de ventas.</div>
            @endif
            @include('ventas.seguimiento-comercial.partials.estado-carga')
            <div data-resultados>@include('ventas.seguimiento-comercial.partials.compras')</div>
        </div>
    </div>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/seguimiento-comercial.js') }}?v={{ filemtime(public_path('js/seguimiento-comercial.js')) }}" defer></script>
<script src="{{ asset('js/contacto-comercial.js') }}?v={{ filemtime(public_path('js/contacto-comercial.js')) }}" defer></script>
@endpush
