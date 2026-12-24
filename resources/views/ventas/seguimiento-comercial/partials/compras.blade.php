<div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
        <thead class="table-light"><tr>
            @foreach(['codigo' => ['Código de barras', ''], 'descripcion' => ['Descripción', ''], 'cantidad' => ['Cantidad acumulada', 'text-end'], 'importe' => ['Importe acumulado', 'text-end'], 'dias_compra' => ['Días con compra', 'text-center'], 'primera_compra' => ['Primera compra', ''], 'ultima_compra' => ['Última compra', '']] as $campo => [$etiqueta, $clase])
                @php
                    $activo = request('orden', 'ultima_compra') === $campo;
                    $direccion = request('direccion', 'desc');
                @endphp
                <th class="{{ $clase }}" @if($activo) aria-sort="{{ $direccion === 'asc' ? 'ascending' : 'descending' }}" @endif>
                    <a class="text-reset text-decoration-none" data-orden-compras href="{{ request()->fullUrlWithQuery(['orden' => $campo, 'direccion' => $activo && $direccion === 'asc' ? 'desc' : 'asc', 'page' => 1]) }}">
                        {{ $etiqueta }} <i class="bi {{ $activo ? ($direccion === 'asc' ? 'bi-arrow-up' : 'bi-arrow-down') : 'bi-arrow-down-up' }}"></i>
                    </a>
                </th>
            @endforeach
        </tr></thead>
        <tbody>
            @forelse($articulos as $articulo)
            <tr>
                <td class="text-nowrap">{{ $articulo->F_CODBAR ?: 'Sin código' }}</td>
                <td>{{ $articulo->descripcion }}</td>
                <td class="text-end">{{ number_format((float) $articulo->cantidad, 2) }}</td>
                <td class="text-end text-nowrap">${{ number_format((float) $articulo->importe, 2) }}</td>
                <td class="text-center">{{ $articulo->dias_compra }}</td>
                <td class="text-nowrap">{{ \Carbon\Carbon::parse($articulo->primera_compra)->format('d/m/Y') }}</td>
                <td class="text-nowrap">{{ \Carbon\Carbon::parse($articulo->ultima_compra)->format('d/m/Y') }}</td>
            </tr>
            @empty
            <tr><td colspan="7" class="crm-empty-state"><i class="bi bi-bag crm-empty-icon"></i>No hay compras asociadas al cliente desde el 1 de enero de 2025.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@include('ventas.seguimiento-comercial.partials.paginacion', ['resultados' => $articulos])
