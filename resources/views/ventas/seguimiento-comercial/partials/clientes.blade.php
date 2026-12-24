<div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
        <thead class="table-light"><tr>
            @foreach(['id' => 'ID cliente', 'nombre' => 'Nombre completo', 'estado' => 'Estado', 'telefono' => 'Teléfonos'] as $campo => $etiqueta)
                @php
                    $activo = request('orden', 'nombre') === $campo;
                    $direccion = request('direccion', 'asc');
                @endphp
                <th @if($activo) aria-sort="{{ $direccion === 'asc' ? 'ascending' : 'descending' }}" @endif>
                    <a class="text-reset text-decoration-none d-block" data-orden-clientes href="{{ request()->fullUrlWithQuery(['orden' => $campo, 'direccion' => $activo && $direccion === 'asc' ? 'desc' : 'asc', 'page' => 1]) }}">
                        {{ $etiqueta }} <i class="bi {{ $activo ? ($direccion === 'asc' ? 'bi-arrow-up' : 'bi-arrow-down') : 'bi-arrow-down-up' }}"></i>
                    </a>
                </th>
            @endforeach
            <th>Contacto</th><th>Status</th><th>Acciones</th>
        </tr></thead>
        <tbody>
            @forelse($clientes as $cliente)
            <tr>
                <td>{{ $cliente->id_Cliente }}</td>
                <td class="fw-semibold">{{ $cliente->nombre_completo }}</td>
                <td><span class="badge {{ trim($cliente->status) === 'CLIENTE' ? 'bg-success' : 'bg-warning text-dark' }}">{{ $cliente->status }}</span></td>
                <td>
                    @php
                        $telefonos = array_filter([
                            'Principal' => trim((string) $cliente->telefono1),
                            'Secundario' => trim((string) $cliente->telefono2),
                        ], fn ($numero) => $numero !== '');
                    @endphp
                    <div class="small">
                        @forelse($telefonos as $tipoTelefono => $numero)
                            <div class="text-nowrap"><i class="bi bi-telephone text-muted"></i> {{ $numero }}{{ $tipoTelefono === 'Secundario' ? ' (secundario)' : '' }}</div>
                        @empty
                            <span class="text-muted">Sin teléfono</span>
                        @endforelse
                    </div>
                </td>
                <td>
                    @if($cliente->contactoComercial && $cliente->contactoComercial->no_contactar)<span class="badge bg-danger">No contactar</span>@endif
                    @if($cliente->contactoComercial && !$cliente->contactoComercial->no_contactar && $cliente->contactoComercial->preferencia_contacto === 'acepta_futuros_contactos')<span class="badge bg-info text-dark">Acepta nuevos contactos</span>@endif
                    @if($cliente->contactoComercial && $cliente->contactoComercial->contactado)<span class="badge bg-success">Contactado</span>
                    @elseif(!$cliente->contactoComercial || !$cliente->contactoComercial->no_contactar)<span class="badge bg-secondary">Sin envío confirmado</span>@endif
                </td>
                <td>
                    @if($cliente->contactoComercial)
                    <span class="badge bg-{{ \App\Services\Ventas\GestionContactoComercial::COLORES_RESULTADO[$cliente->contactoComercial->resultado] ?? 'secondary' }}">{{ $cliente->contactoComercial->resultado_nombre }}</span>
                    @else
                    <span class="text-muted">—</span>
                    @endif
                </td>
                <td><a class="btn btn-sm btn-outline-primary" href="{{ route('ventas.seguimiento-comercial.show', ['cliente' => $cliente->id_Cliente, 'volver_q' => request('q'), 'volver_pagina' => $clientes->currentPage(), 'volver_por_pagina' => $clientes->perPage(), 'volver_orden' => request('orden', 'nombre'), 'volver_direccion' => request('direccion', 'asc')]) }}"><i class="bi bi-eye"></i> Ver detalle</a></td>
            </tr>
            @empty
            <tr><td colspan="7" class="crm-empty-state"><i class="bi bi-person-search crm-empty-icon"></i>No se encontraron clientes ni prospectos con esos datos.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@include('ventas.seguimiento-comercial.partials.paginacion', ['resultados' => $clientes])
