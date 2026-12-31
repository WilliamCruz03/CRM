@php
    [$ordenActual, $direccionActual] = \App\Support\OrdenListado::estado(request(), $moduloOrden);
    $seleccionado = $ordenActual === $claveOrden;
    $direccionSiguiente = $seleccionado && $direccionActual === 'asc' ? 'desc' : 'asc';
@endphp
<th class="{{ $claseOrden ?? 'py-3 small fw-bold' }}" @if($seleccionado) aria-sort="{{ $direccionActual === 'asc' ? 'ascending' : 'descending' }}" @endif>
    <a class="text-reset text-decoration-none crm-orden-enlace" data-orden-listado="{{ $claveOrden }}"
       href="{{ request()->fullUrlWithQuery(['orden' => $claveOrden, 'direccion' => $direccionSiguiente, 'page' => 1]) }}">
        {{ $tituloOrden }}
        <i class="bi {{ $seleccionado ? ($direccionActual === 'asc' ? 'bi-arrow-up' : 'bi-arrow-down') : 'bi-arrow-down-up' }}" aria-hidden="true"></i>
    </a>
</th>
