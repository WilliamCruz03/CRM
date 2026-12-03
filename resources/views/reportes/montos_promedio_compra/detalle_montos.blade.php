@extends('layouts.app')

@section('title', 'Historial de Compras - ' . $cliente->nombre_completo)
@section('page-title', 'Detalle de montos promedios por cliente')

@section('content')
<div class="container-fluid crm-report crm-report-detail">
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h3 class="card-title mb-0">
                        Historial de Compras: <strong>{{ $cliente->nombre_completo }}</strong>
                    </h3>
                    <div>
                        <a href="{{ route('reportes.compras_cliente.montos-promedio-compra', request()->except(['page', 'per_page', 'orden_detalle', 'direccion_detalle'])) }}" class="btn btn-secondary btn-sm">
                            <i class="bi bi-arrow-left"></i> Regresar
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Mostrar los filtros aplicados --}}
    <div class="row mt-3">
        <div class="col-md-12">
            <div class="alert alert-info">
                <i class="bi bi-info-circle"></i>
                <strong>Filtros aplicados:</strong>
                Período: {{ \Carbon\Carbon::parse($fechaInicio)->format('d/m/Y') }} - {{ \Carbon\Carbon::parse($fechaFin)->format('d/m/Y') }}
                @if($compras->isEmpty())
                    <br><span class="text-warning"><i class="bi bi-exclamation-triangle text-warning"></i> No hay compras en este período para este cliente.</span>
                @endif
            </div>
        </div>
    </div>

    <!-- Resumen del Cliente -->
    <div class="row">
        <div class="col-md-3">
            <div class="small-box">
                <div class="inner">
                    <h3>{{ number_format($totalCompras) }}</h3>
                    <p><i class="bi bi-receipt text-info"></i> Total de Compras</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="small-box">
                <div class="inner">
                    <h3>${{ number_format($montoTotal, 2) }}</h3>
                    <p><i class="bi bi-currency-dollar text-success"></i> Monto Total</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="small-box">
                <div class="inner">
                    <h3>${{ number_format($montoPromedio, 2) }}</h3>
                    <p><i class="bi bi-calculator text-warning"></i> Monto Promedio</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="small-box">
                <div class="inner">
                    <h3>{{ \Carbon\Carbon::parse($fechaInicio)->format('d/m/Y') }} - {{ \Carbon\Carbon::parse($fechaFin)->format('d/m/Y') }}</h3>
                    <p><i class="bi bi-calendar text-primary"></i> Período de Análisis</p>
                </div>
            </div>
        </div>
    </div>

<!-- Tabla de Compras (Tickets) -->
<div class="card">
    <div class="card-header">
        <h5>Compras por Ticket</h5>
    </div>
    <div class="card-body">
        @if($compras->isEmpty())
            <div class="alert alert-warning text-center">
                <i class="bi bi-exclamation-triangle"></i>
                No se encontraron compras para este cliente en el período seleccionado.
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-bordered table-striped" id="ticketsTable">
                    <thead>
                        <tr>
                            @php
                                $seleccionado = request('orden_detalle', 'fecha') === 'numero';
                                $direccion = request('direccion_detalle', 'desc');
                            @endphp
                            <th @if($seleccionado) aria-sort="{{ $direccion === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                <a class="text-reset text-decoration-none" href="{{ request()->fullUrlWithQuery(['orden_detalle' => 'numero', 'direccion_detalle' => $seleccionado && $direccion === 'asc' ? 'desc' : 'asc', 'page' => 1]) }}"># <i class="bi {{ $seleccionado ? ($direccion === 'asc' ? 'bi-arrow-up' : 'bi-arrow-down') : 'bi-arrow-down-up' }}" aria-hidden="true"></i></a>
                            </th>
                            @php
                                $seleccionado = request('orden_detalle', 'fecha') === 'fecha';
                                $direccion = request('direccion_detalle', 'desc');
                            @endphp
                            <th @if($seleccionado) aria-sort="{{ $direccion === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                <a class="text-reset text-decoration-none" href="{{ request()->fullUrlWithQuery(['orden_detalle' => 'fecha', 'direccion_detalle' => $seleccionado && $direccion === 'asc' ? 'desc' : 'asc', 'page' => 1]) }}">Fecha <i class="bi {{ $seleccionado ? ($direccion === 'asc' ? 'bi-arrow-up' : 'bi-arrow-down') : 'bi-arrow-down-up' }}" aria-hidden="true"></i></a>
                            </th>
                            @php
                                $seleccionado = request('orden_detalle', 'fecha') === 'ticket';
                                $direccion = request('direccion_detalle', 'desc');
                            @endphp
                            <th @if($seleccionado) aria-sort="{{ $direccion === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                <a class="text-reset text-decoration-none" href="{{ request()->fullUrlWithQuery(['orden_detalle' => 'ticket', 'direccion_detalle' => $seleccionado && $direccion === 'asc' ? 'desc' : 'asc', 'page' => 1]) }}">Ticket <i class="bi {{ $seleccionado ? ($direccion === 'asc' ? 'bi-arrow-up' : 'bi-arrow-down') : 'bi-arrow-down-up' }}" aria-hidden="true"></i></a>
                            </th>
                            @php
                                $seleccionado = request('orden_detalle', 'fecha') === 'status_label';
                                $direccion = request('direccion_detalle', 'desc');
                            @endphp
                            <th @if($seleccionado) aria-sort="{{ $direccion === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                <a class="text-reset text-decoration-none" href="{{ request()->fullUrlWithQuery(['orden_detalle' => 'status_label', 'direccion_detalle' => $seleccionado && $direccion === 'asc' ? 'desc' : 'asc', 'page' => 1]) }}">Status <i class="bi {{ $seleccionado ? ($direccion === 'asc' ? 'bi-arrow-up' : 'bi-arrow-down') : 'bi-arrow-down-up' }}" aria-hidden="true"></i></a>
                            </th>
                            @php
                                $seleccionado = request('orden_detalle', 'fecha') === 'monto';
                                $direccion = request('direccion_detalle', 'desc');
                            @endphp
                            <th @if($seleccionado) aria-sort="{{ $direccion === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                <a class="text-reset text-decoration-none" href="{{ request()->fullUrlWithQuery(['orden_detalle' => 'monto', 'direccion_detalle' => $seleccionado && $direccion === 'asc' ? 'desc' : 'asc', 'page' => 1]) }}">Monto <i class="bi {{ $seleccionado ? ($direccion === 'asc' ? 'bi-arrow-up' : 'bi-arrow-down') : 'bi-arrow-down-up' }}" aria-hidden="true"></i></a>
                            </th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($compras as $index => $compra)
                        <tr>
                            <td style="text-align: center">{{ $compra->numero }}</td>
                            <td style="text-align: center">{{ \Carbon\Carbon::parse($compra->fecha)->format('d/m/Y') }}</td>
                            <td style="text-align: center">{{ $compra->ticket }}</td>
                            <td style="text-align: center">
                                @php
                                    $status = $compra->F_STATUS ?? null;
                                    $badgeClass = 'bg-success';
                                    $statusLabel = 'Completado';
                                    
                                    if ($status === 'C') {
                                        $badgeClass = 'bg-danger';
                                        $statusLabel = 'Cancelado';
                                    } elseif ($status === 'D') {
                                        $badgeClass = 'bg-warning';
                                        $statusLabel = 'Devolución';
                                    }
                                @endphp
                                <span class="badge {{ $badgeClass }}">{{ $statusLabel }}</span>
                            </td>
                            <td style="text-align: right">${{ number_format($compra->monto, 2) }}</td>
                            <td style="text-align: center">
                                <a href="{{ route('reportes.compras_cliente.montos-promedio-compra.productos', [
                                    'clienteId' => $cliente->id_Cliente,
                                    'ticket' => $compra->ticket,
                                    'top' => $top ?? 'todos',
                                    'sort_by' => $sortBy ?? 'monto_promedio',
                                    'filtro_fecha' => $filtroFecha ?? 'este_ano',
                                    'fecha_inicio' => $fechaInicio,
                                    'fecha_fin' => $fechaFin,
                                    'search_cliente' => request('search_cliente', $searchCliente ?? '')
                                ]) }}" class="btn btn-info btn-sm">
                                    <i class="bi bi-box-seam"></i> Ver Productos
                                </a>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
                @if(method_exists($compras, 'total') && $compras->total() > 15)
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 paginacion-bloque">
                        <div class="text-muted small">
                            Mostrando <strong>{{ $compras->firstItem() }}</strong> hasta <strong>{{ $compras->lastItem() }}</strong>
                            de <strong>{{ $compras->total() }}</strong> resultados
                        </div>
                        <div class="d-flex align-items-center gap-3">
                            <div class="d-flex align-items-center gap-2">
                                <span class="text-muted small">Mostrar</span>
                                <select id="perPageSelect" class="form-select form-select-sm" style="width: auto;">
                                    @foreach([5, 10, 15, 20, 50] as $opcion)
                                        <option value="{{ $opcion }}" @selected($compras->perPage() === $opcion)>{{ $opcion }}</option>
                                    @endforeach
                                </select>
                                <span class="text-muted small">por página</span>
                            </div>
                            {{ $compras->appends(request()->query())->links('pagination.bootstrap-5') }}
                        </div>
                    </div>
                @endif
        @endif
    </div>
</div>

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function() {
        window.inicializarSelectorPerPage?.('perPageSelect');
    });
</script>
@endpush
@endsection