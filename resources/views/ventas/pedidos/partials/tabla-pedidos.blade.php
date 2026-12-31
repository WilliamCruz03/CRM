@php
    // Obtener configuraciones UNA SOLA VEZ antes del ciclo
    $sucursalAsignada = $sucursalAsignada ?? 0;
    $esRepartidor = $esRepartidor ?? false;
    $esCRM = $esCRM ?? false;
    $esSucursal = $esSucursal ?? false;
    $permisos = $permisos ?? [];
    $puedeEditar = $permisos['editar'] ?? false;
    $puedeEliminar = $permisos['eliminar'] ?? false;
    
    // Obtener el usuario autenticado
    $user = auth()->user();
    
    // Si el usuario tiene perfil Sucursal, asegurar que use su sucursal efectiva
    if ($esSucursal) {
        $sucursalAsignada = $user->sucursal_asignada_efectiva;
    }
@endphp

<div class="table-responsive">
    <table class="table table-hover">
        <thead class="table-light">
            <tr>
                @include('partials.encabezado-ordenable', ['moduloOrden' => 'pedidos', 'claveOrden' => 'folio', 'tituloOrden' => 'Folio Pedido', 'claseOrden' => 'py-3 small fw-bold'])
                @include('partials.encabezado-ordenable', ['moduloOrden' => 'pedidos', 'claveOrden' => 'cotizacion', 'tituloOrden' => 'Cotización Origen', 'claseOrden' => 'py-3 small fw-bold text-center'])
                @include('partials.encabezado-ordenable', ['moduloOrden' => 'pedidos', 'claveOrden' => 'cliente', 'tituloOrden' => 'Cliente', 'claseOrden' => 'py-3 small fw-bold'])
                @include('partials.encabezado-ordenable', ['moduloOrden' => 'pedidos', 'claveOrden' => 'fecha', 'tituloOrden' => 'Fecha - Hora', 'claseOrden' => 'py-3 small fw-bold text-center'])
                @if($esCRM)
                    <th class="py-3 small fw-bold">Sucursales</th>
                @endif
                @include('partials.encabezado-ordenable', ['moduloOrden' => 'pedidos', 'claveOrden' => 'repartidor', 'tituloOrden' => 'Repartidor', 'claseOrden' => 'py-3 small fw-bold'])
                @if(!$esRepartidor || $esSucursal)
                    <th class="py-3 small fw-bold">Seguimiento</th>
                @endif
                @include('partials.encabezado-ordenable', ['moduloOrden' => 'pedidos', 'claveOrden' => 'estado', 'tituloOrden' => 'Status', 'claseOrden' => 'py-3 small fw-bold'])
                <th class="py-3 small fw-bold">Acciones</th>
            </tr>
        </thead>
        <tbody id="pedidosTableBody">
            @forelse($pedidos as $pedido)
            <tr id="pedido-row-{{ $pedido->id_pedido }}" data-id-pedido="{{ $pedido->id_pedido }}">
                <td>
                    <span class="badge bg-primary">{{ $pedido->folio_pedido }}</span>
                </td>
                <td>
                    <span class="badge bg-secondary">{{ $pedido->sobre_pedido ? 'Sobre pedido' : ($pedido->cotizacion->folio ?? '-') }}</span>
                </td>
                <td>
                    <strong>{{ $pedido->sobre_pedido ? ($pedido->cliente_pedido?->nombre_completo ?? '-') : ($pedido->cotizacion->nombre_cliente ?? '-') }}</strong>
                    @if($pedido->cliente_pedido)
                        <br><small class="text-muted">
                            <i class="bi bi-telephone"></i> {{ $pedido->cliente_pedido->telefono1 ?? '' }}
                        </small>
                    @endif
                </td>
                <td>
                    {{ $pedido->fecha_pedido ? $pedido->fecha_pedido->format('d/m/Y H:i') : '-' }}
                </td>
                
                @if($esCRM)
                <td>
                    @php
                        $sucursalesPedido = $pedido->sucursales->pluck('sucursal.nombre')->implode(', ');
                    @endphp
                    <span class="badge bg-info">{{ $pedido->sucursales->count() }}</span>
                    <br><small class="text-muted">{{ Str::limit($sucursalesPedido, 50) }}</small>
                </td>
                @endif
                
                <td>
                    @if($pedido->repartidor)
                        {{ $pedido->repartidor->Nombre }} {{ $pedido->repartidor->apPaterno }} {{ $pedido->repartidor->apMaterno }}
                    @else
                        <span class="text-muted">Sin asignar</span>
                    @endif
                </td>

                @if(!$esRepartidor || $esSucursal)
                    <td class="text-center">
                        @if(!$pedido->sobre_pedido && in_array($pedido->status, [2, 3]))
                        <button type="button" class="btn btn-sm btn-outline-primary btn-action"
                                onclick="abrirModalSeguimientoPedido({{ $pedido->id_pedido }}, '{{ $pedido->folio_pedido }}', {{ $pedido->status }})"
                                title="Registrar seguimiento">
                            <i class="bi bi-chat-dots"></i>
                        </button>
                        @else
                            <span class="text-muted">-</span>
                        @endif
                    </td>
                @endif
                
                <!-- Status según tipo de usuario -->
                <td>
                    @php
                        $esMiPedido = ($pedido->id_repartidor == $user->id_personal_empresa);
                    @endphp
                    
                    @if($pedido->sobre_pedido)
                        <span class="badge crm-status bg-{{ $pedido->status_color }}">{{ $pedido->status_nombre }}</span>
                    @elseif($esRepartidor && $esMiPedido)
                        {{-- Repartidor (o CRM+Repartidor) viendo sus propios pedidos --}}
                        @if($pedido->status == 2)
                            <span class="badge crm-status bg-warning">Pendiente de entrega</span>
                        @elseif($pedido->status == 3)
                            <span class="badge crm-status bg-success">Entregado</span>
                        @elseif($pedido->status == 1)
                            <span class="badge crm-status bg-danger">Cancelado</span>
                        @else
                            <span class="badge bg-secondary">{{ $pedido->status_nombre }}</span>
                        @endif
                    @elseif($esCRM)
                        {{-- CRM: ver status general del pedido (incluye CRM+Repartidor para pedidos no asignados a él) --}}
                        @if($pedido->status == 2)
                            @php
                                $productosSinSucursal = $pedido->detalles->where('se_elimino', 0)->whereNull('id_sucursal_surtido')->count();
                                $todosProductosAsignados = ($productosSinSucursal === 0);
                                $sucursalesPendientes = $pedido->sucursales->contains('status', 0);
                                $todasSucursalesListas = $pedido->sucursales->isNotEmpty() && !$sucursalesPendientes;
                            @endphp
                            
                            @if(!$todosProductosAsignados)
                                <span class="badge bg-warning">Esperando asignación de sucursal</span>
                            @elseif($todasSucursalesListas && !$pedido->id_repartidor)
                                <span class="badge bg-info">Esperando asignación de repartidor</span>
                            @elseif($pedido->id_repartidor)
                                @if($esMiPedido)
                                    <span class="badge bg-primary">Asignado a ti</span>
                                @else
                                    <span class="badge bg-primary">Repartidor asignado</span>
                                @endif
                            @else
                                <span class="badge bg-warning">Esperando despacho de sucursales</span>
                            @endif
                        @elseif($pedido->status == 3)
                            <span class="badge crm-status bg-success">Finalizado</span>
                        @elseif($pedido->status == 1)
                            <span class="badge crm-status bg-danger">Cancelado</span>
                        @else
                            <span class="badge bg-secondary">{{ $pedido->status_nombre }}</span>
                        @endif
                    @elseif($esSucursal)
                        {{-- Sucursal: ver status de su sucursal --}}
                        @php
                            $miSucursal = $pedido->sucursales->firstWhere('id_sucursal', $sucursalAsignada);
                        @endphp
                        @if($miSucursal)
                            @if($miSucursal->status == 1)
                                <span class="badge crm-status bg-success">Despachado</span>
                            @else
                                <span class="badge crm-status bg-warning">Pendiente</span>
                            @endif
                        @else
                            <span class="badge bg-secondary">Sin asignar</span>
                        @endif
                    @else
                        {{-- Sin perfil específico --}}
                        <span class="badge bg-secondary">{{ $pedido->status_nombre }}</span>
                    @endif
                </td>
                
                <td class="pe-3 text-end">
                    <div class="btn-group" role="group">
                        @if($pedido->sobre_pedido)
                            @include('ventas.pedidos-directos.ticket-link')
                        @else
                        <!-- MARCAR COMO LISTO (Sucursal o CRM con sucursal) -->
                        @php
                            $puedeMarcar = $user->puedeMarcarListoPedido($pedido) && $puedeEditar;
                        @endphp

                        @if($puedeMarcar)
                            @php
                                // Obtener el registro de orden_pedido_sucursal para la sucursal del usuario
                                $miSucursal = $pedido->sucursales->firstWhere('id_sucursal', $sucursalAsignada);
                                $yaMarcadoListo = $miSucursal && $miSucursal->status == 1;
                                $tienePendientes = $miSucursal && !$yaMarcadoListo;
                                
                                $productosExternos = $pedido->detalles->where('se_elimino', 0)
                                    ->where('id_sucursal_surtido', $sucursalAsignada)
                                    ->filter(function($detalle) {
                                        return str_starts_with($detalle->ean, 'T');
                                    })->count();
                                
                                $sucursalId = $sucursalAsignada;
                                $sucursalPedidoId = $miSucursal ? $miSucursal->id_pedido_sucursal : null;
                            @endphp

                            @if($tienePendientes && $sucursalPedidoId)
                                <button type="button" class="btn btn-sm btn-outline-success btn-action"
                                        onclick="marcarListoSucursal({{ $pedido->id_pedido }}, {{ $productosExternos }}, {{ $sucursalPedidoId }}, {{ $sucursalId }})"
                                        title="Marcar como listo">
                                    <i class="bi bi-check2-circle"></i>
                                </button>
                            @endif
                        @endif
                        
                        <!-- VER DETALLES (CRM, Sucursal, Repartidor con asignados) -->
                        @if(!$esRepartidor || $esSucursal || ($esRepartidor && $esMiPedido))
                            <button type="button" class="btn btn-sm btn-outline-info btn-action"
                                    onclick="verPedido({{ $pedido->id_pedido }})"
                                    title="Ver detalles">
                                <i class="bi bi-eye"></i>
                            </button>
                        @endif
                        
                        <!-- EDITAR PEDIDO (SOLO CRM, pedido en proceso, sin repartidor) -->
                        @if($esCRM && $puedeEditar && $pedido->status == 2 && !$pedido->id_repartidor)
                            <button type="button" class="btn btn-sm btn-outline-primary btn-action"
                                    onclick="editarPedido({{ $pedido->id_pedido }})"
                                    title="Editar pedido">
                                <i class="bi bi-pencil"></i>
                            </button>
                        @endif
                        
                        <!-- DESCARGAR PDF (CRM, Sucursal, Repartidor con asignados) -->
                        @if(!$esRepartidor || $esSucursal || ($esRepartidor && $esMiPedido))
                            <button type="button" class="btn btn-sm btn-outline-secondary btn-action"
                                    onclick="descargarPDFPedido({{ $pedido->id_pedido }})"
                                    title="Generar PDF">
                                <i class="bi bi-file-pdf"></i>
                            </button>
                        @endif
                        
                        <!-- CANCELAR PEDIDO (todos con permiso eliminar) -->
                        @if($puedeEliminar && $pedido->status != 3)
                            <button type="button" class="btn btn-sm btn-outline-danger btn-action"
                                    onclick="confirmarCancelarPedido({{ $pedido->id_pedido }}, '{{ $pedido->folio_pedido }}')"
                                    title="Cancelar pedido">
                                <i class="bi bi-x-circle"></i>
                            </button>
                        @endif
                        @endif
                    </div>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="9" class="text-center py-4 crm-empty-state">
                    <i class="bi bi-truck crm-empty-icon"></i>
                    <p class="text-muted mt-2">{{ request()->filled('search_term') ? 'No se encontraron pedidos con esa búsqueda.' : 'No hay pedidos para los filtros actuales.' }}</p>
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>

<!-- Paginación -->
@if(method_exists($pedidos, 'hasPages') && $pedidos->hasPages())
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 paginacion-bloque">

    {{-- Mostrando X hasta Y de Z resultados --}}
    <div class="text-muted small">
        Mostrando <strong>{{ $pedidos->firstItem() }}</strong> hasta <strong>{{ $pedidos->lastItem() }}</strong>
        de <strong>{{ $pedidos->total() }}</strong> resultados
    </div>

    <div class="d-flex align-items-center gap-3">
        {{-- Selector de per_page --}}
        <div class="d-flex align-items-center gap-2">
            <span class="text-muted small">Mostrar</span>
            <select id="perPageSelect" class="form-select form-select-sm" style="width: auto;">
                @foreach([5, 10, 15, 20, 50] as $option)
                    <option value="{{ $option }}" {{ (int) request('per_page', 15) === $option ? 'selected' : '' }}>
                        {{ $option }}
                    </option>
                @endforeach
            </select>
            <span class="text-muted small">por página</span>
        </div>

        {{-- Links de paginación --}}
        {{ $pedidos->appends(request()->query())->links('pagination.bootstrap-5') }}
    </div>
</div>
@endif
