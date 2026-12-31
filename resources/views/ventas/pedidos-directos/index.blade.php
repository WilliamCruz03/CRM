@extends('layouts.app')

@section('title', 'Sobre pedido - CRM')
@section('page-title', 'Pedidos con Anticipo' . ($sucursalAsignada !== 0 && $sucursalesOrigen->isNotEmpty() ? ' - Sucursal ' . e($sucursalesOrigen->first()->nombre) : ''))

@section('content')
<div id="moduloSobrePedido" class="container-fluid"
    data-buscar-clientes="{{ route('ventas.sobre-pedido.clientes.buscar') }}"
    data-consultar-telefono="{{ route('ventas.sobre-pedido.clientes.telefonos') }}"
    data-buscar-articulos="{{ route('ventas.sobre-pedido.articulos.buscar') }}"
    data-promocion-vigente="{{ $promocionVigente ? '1' : '0' }}"
    data-categorias="{{ json_encode($categorias, JSON_THROW_ON_ERROR) }}"
    data-umbral-publico="{{ \App\Services\Ventas\RegistrarPedidoDirecto::UMBRAL_PROMOCION_PUBLICO_CENTAVOS }}"
    data-csrf="{{ csrf_token() }}">
        <div class="page-header">
            <h3><i class="bi bi-truck"></i> Pedidos con Anticipo</h3>
            <p class="text-muted">Registra pedidos con anticipo y monitorea su estado</p>
        </div>
    @if(auth()->user()->puede('ventas', 'sobre_pedido', 'crear'))
    <div class="card mb-4">
        <div class="card-body">
            <label for="buscarClienteDirecto" class="form-label">Buscar cliente por nombre o teléfono</label>
            <div class="input-group">
                <div class="search-box crm-buscador-atajo">
                    <input id="buscarClienteDirecto" type="text" class="form-control" autocomplete="off">
                    <button type="button" class="bi bi-x-circle-fill crm-buscador-limpiar" id="limpiarBuscarClienteDirecto"
                        style="position: absolute; top: 50%; transform: translateY(-50%); z-index: 10; color: #6c757d; cursor: pointer; display: none; font-size: 1.2rem; background: none; border: none; padding: 0; line-height: 1;"
                        title="Limpiar búsqueda"></button>
                    <span class="crm-buscador-tecla"><kbd>/</kbd><span>Buscar</span></span>
                </div>
                <button type="button" class="btn btn-outline-secondary" data-bs-toggle="collapse"
                    data-bs-target="#altaClienteDirecto" aria-controls="altaClienteDirecto" aria-expanded="false">Nuevo cliente</button>
            </div>
            <div id="resultadosClienteDirecto" class="list-group mt-2" aria-live="polite"></div>
            <div aria-live="polite">
                <div id="tarjetaClienteDirecto" class="mt-3 rounded-3 border border-primary-subtle bg-primary-subtle text-primary-emphasis p-3" hidden>
                    <div class="d-flex align-items-center gap-3">
                        <i class="bi bi-person-circle fs-3" aria-hidden="true"></i>
                        <div class="text-break flex-grow-1">
                            <div class="small">Cliente seleccionado</div>
                            <div id="clienteDirectoSeleccionado" class="fs-4 fw-bold"></div>
                        </div>
                        <button type="button" id="quitarClienteDirecto" class="btn-close flex-shrink-0"
                            aria-label="Quitar cliente seleccionado" title="Quitar cliente seleccionado"></button>
                    </div>
                </div>
            </div>

            <div class="collapse" id="altaClienteDirecto">
                <form id="formClienteDirecto" class="border rounded p-3 my-3 crm-client-form" method="post" novalidate action="{{ route('ventas.sobre-pedido.clientes.store') }}">
                    @csrf
                    <h6 class="crm-form-section">Datos del nuevo cliente</h6>
                    <p class="form-text mt-0 mb-3">Nombre, apellido paterno y teléfono son obligatorios. Puedes agregar una dirección o referencia para ubicar al cliente.</p>
                    <div class="row g-2">
                        <label class="col-md-4">Nombre <span class="text-danger">*</span><input name="Nombre" onkeydown="return window.soloLetras(event)" oninput="window.aMayusculas(event)" class="form-control" maxlength="255" required></label>
                        <label class="col-md-4">Apellido paterno <span class="text-danger">*</span><input name="apPaterno" onkeydown="return window.soloLetras(event)" oninput="window.aMayusculas(event)" class="form-control" maxlength="255" required></label>
                        <label class="col-md-4">Apellido materno<input name="apMaterno" onkeydown="return window.soloLetras(event)" oninput="window.aMayusculas(event)" class="form-control" maxlength="255"></label>
                        <div class="col-md-4"><label for="telefonoClienteDirecto" class="form-label">Teléfono <span class="text-danger">*</span></label>
                            <input id="telefonoClienteDirecto" name="telefono1" type="tel" class="form-control" maxlength="50" pattern="[0-9]{10}[*]*" onkeydown="return window.soloNumeros(event)" autocomplete="off" required>
                            <span class="form-text d-block">Exactamente 10 dígitos. Si es compartido, usa los asteriscos indicados.</span>
                        </div>
                        <label class="col-md-8">Dirección o referencia<input name="Domicilio" oninput="window.aMayusculas(event)" class="form-control" maxlength="500"></label>
                    </div>
                    <div class="border rounded bg-light p-3 mt-3" data-coincidencias-telefono hidden>
                        <h6 class="mb-2">Clientes con teléfono coincidente</h6>
                        <div class="small text-muted mb-2" data-telefono-cargando hidden><span class="spinner-border spinner-border-sm text-primary" role="status"></span> Consultando teléfono...</div>
                        <p class="small mb-2" data-estado-telefono></p>
                        <div class="list-group mb-2" data-clientes-telefono></div>
                        <p class="small text-warning-emphasis mb-2" data-aviso-telefono hidden></p>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-usar-telefono-compartido hidden></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-reintentar-telefono hidden>Reintentar</button>
                    </div>
                    <div class="d-flex flex-wrap gap-2 mt-3">
                        <button type="submit" class="btn btn-outline-primary">Guardar y seleccionar cliente</button>
                        <button type="button" class="btn btn-outline-secondary" id="cancelarClienteDirecto">Cancelar</button>
                    </div>
                </form>
            </div>

            <form id="formSobrePedido" method="post" novalidate action="{{ route('ventas.sobre-pedido.store') }}" class="mt-3">
                @csrf
                <input name="id_cliente" type="hidden">
                <h6 class="crm-form-section">Datos del encargo</h6>
                <div class="row g-3 mb-3">
            <label class="col-md-3">Tipo de venta <span class="text-danger">*</span>
                <select name="tipo_venta" class="form-select" required>
                    <option value="">Selecciona</option>
                    <option value="convenio">Convenio</option>
                    <option value="publico">Público en general</option>
                </select>
            </label>
            <label class="col-md-3">Convenio
                <select name="id_convenio" class="form-select" disabled>
                    <option value="">Selecciona un convenio</option>
                    @foreach($convenios as $convenio)
                        <option value="{{ $convenio->id }}">{{ $convenio->convenio }}</option>
                    @endforeach
                </select>
            </label>
                    <label class="col-md-3">Fecha de encargo <span class="text-danger">*</span>
                        <input name="fecha_encargo" type="date" class="form-control"
                            value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required aria-describedby="ayudaFechaEncargo">
                        <span id="ayudaFechaEncargo" class="form-text d-block">Fecha en que el cliente solicitó el pedido.</span>
                    </label>
                    <div class="col-md-3">
                        <label for="sucursalOrigenPedido" class="form-label">Sucursal asignada</label>
                        @if($sucursalAsignada === 0)
                            <select id="sucursalOrigenPedido" name="id_sucursal_origen" class="form-select" required aria-label="Sucursal de origen">
                                <option value="">Selecciona una sucursal</option>
                                @foreach($sucursalesOrigen as $sucursal)
                                    <option value="{{ $sucursal->getKey() }}">{{ $sucursal->nombre }}</option>
                                @endforeach
                            </select>
                        @else
                            <input id="sucursalOrigenPedido" class="form-control" disabled
                                value="{{ $sucursalesOrigen->first()?->nombre ?? ('Sucursal ' . $sucursalAsignada) }}">
                        @endif
                    </div>
                </div>
                <h6 class="crm-form-section">Artículos y anticipo</h6>
                <p class="form-text mb-3">Busca el código de barras o captura la descripción si el artículo no está en catálogo. Indica la cantidad y el precio aproximado de cada artículo.</p>
                <div class="table-responsive border rounded mb-2 captura-articulos-contenedor">
                    <table class="table table-hover align-middle mb-0 captura-articulos-tabla">
                        <thead class="table-light"><tr><th>Código de barras</th><th>Descripción</th><th>Cantidad</th><th>Precio aproximado</th><th>
                            Categoría de descuento
                        </th><th>Acciones</th></tr></thead>
                        <tbody id="articulosSobrePedido"></tbody>
                        <template id="filaArticuloSobrePedido">
                            <tr data-articulo>
                                <td style="min-width: 10rem">
                                    <input aria-label="Código de barras" name="ean_consultado" class="form-control" inputmode="numeric" autocomplete="off" maxlength="13" pattern="[0-9]{1,13}">
                                    <div class="small text-muted mt-1" data-estado-ean aria-live="polite" hidden></div>
                                </td>
                                <td style="min-width: 14rem"><input aria-label="Descripción" name="descripcion" oninput="window.aMayusculas(event)" class="form-control" maxlength="255" required></td>
                                <td style="min-width: 6rem"><input aria-label="Cantidad" name="cantidad" type="number" value="1" min="1" max="999" step="1" autocomplete="off" class="form-control" required></td>
                                <td style="min-width: 9rem"><input aria-label="Precio aproximado" name="precio_unitario" type="number" min="0.50" max="99999999.99" step="0.50" class="form-control" required></td>
                                <td style="min-width: 15rem">
                                    <select aria-label="Categoría de descuento" name="categoria_promocion" class="form-select" required disabled></select>
                                </td>
                                <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger" data-quitar aria-label="Quitar artículo"><i class="bi bi-trash"></i></button></td>
                            </tr>
                        </template>
                    </table>
                </div>
                <button type="button" class="btn btn-sm btn-outline-primary" id="agregarArticuloSobrePedido">Agregar artículo</button>
                <div class="row align-items-end g-3 mt-2">
                    <div class="col-md-4">
                        <label for="anticipoPedidoDirecto" class="form-label">Anticipo recibido</label>
                        <input id="anticipoPedidoDirecto" name="anticipo_cliente" type="number" min="0"
                            max="9999999999.99" step="0.01" class="form-control" required>
                    </div>
                    <div class="col-md-5" id="totalesPedidoDirecto" aria-live="polite"></div>
                    <div class="col-md-3 d-flex flex-wrap gap-2">
                        <button class="btn btn-success btn-action" type="submit">Vista previa</button>
                        <button class="btn btn-outline-secondary btn-action" type="button" id="limpiarPedidoDirecto">Limpiar</button>
                    </div>
                </div>
            </form>


        </div>
    </div>

    @endif
    @if(auth()->user()->puede('ventas', 'sobre_pedido', 'ver'))
        <div id="tabla-pedidos-directos">@include('ventas.pedidos-directos.partials.tabla')</div>
    @endif
</div>
@include('ventas.pedidos.partials.modal-cancelar-pedido')
<div class="modal fade" id="vistaPreviaPedidoDirecto" tabindex="-1" aria-labelledby="tituloVistaPreviaPedido">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="tituloVistaPreviaPedido">Vista previa del ticket</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="bg-light border rounded p-3 mb-3">
                    <div class="small text-muted">Cliente</div>
                    <div class="fs-5 fw-bold" data-cliente-previo></div>
                </div>
                <h3 class="h6">Artículos sobre pedido</h3>
                <ul class="list-group mb-3" data-articulos-previos></ul>
                <p class="small text-muted" data-aviso-promocion></p>
                <dl class="bg-light border rounded p-3 mb-0">
                    <div class="d-flex justify-content-between gap-3"><dt>Total estimado</dt><dd data-total-previo></dd></div>
                    <div class="d-flex justify-content-between gap-3"><dt>Anticipo recibido</dt><dd class="fw-bold mb-0" data-anticipo-previo></dd></div>
                </dl>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Editar captura</button>
                <button type="button" class="btn btn-outline-primary" data-agregar-previo>Agregar artículo</button>
                <button type="button" class="btn btn-success" data-guardar-previo>Guardar pedido</button>
            </div>
        </div>
    </div>
</div>
<div class="modal fade" id="confirmacionPedidoDirecto" tabindex="-1"
    aria-labelledby="tituloConfirmacionPedido" aria-describedby="mensajeConfirmacionPedido">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="tituloConfirmacionPedido"></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p id="mensajeConfirmacionPedido" class="mb-0"></p>
                <div class="mt-3" data-ticket-entrega hidden>
                    <label for="folioTicketEntrega" class="form-label">Número de ticket</label>
                    <input id="folioTicketEntrega" type="text" class="form-control" inputmode="numeric"
                        maxlength="6" autocomplete="off" placeholder="Hasta 6 dígitos">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" data-confirmar>Confirmar</button>
            </div>
        </div>
    </div>
</div>
@if(auth()->user()->puede('ventas', 'sobre_pedido', 'editar'))
    <div class="modal fade" id="editarPedidoDirecto" tabindex="-1" aria-labelledby="tituloEditarPedidoDirecto">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="post" novalidate>
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="tituloEditarPedidoDirecto">Editar pedido</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body row g-3">
                    <label class="col-sm-6">Fecha de encargo
                        <input type="date" name="fecha_encargo" class="form-control" max="{{ today()->toDateString() }}">
                    </label>
                    <label class="col-sm-6">Anticipo recibido <span class="text-danger">*</span>
                        <input type="number" name="anticipo_cliente" class="form-control" min="0" max="9999999999.99" step="0.01" required>
                    </label>
                    <label class="col-sm-6">Estado <span class="text-danger">*</span>
                        <select name="status" class="form-select" required>
                            <option value="2">En proceso</option>
                            <option value="3">Entregado</option>
                        </select>
                    </label>
                    <label class="col-sm-6" data-editar-ticket>Número de ticket
                        <input type="text" name="folio_ticket_entrega" class="form-control" inputmode="numeric" maxlength="6" pattern="[0-9]{1,6}">
                    </label>
                    <p class="small text-muted mb-0" data-aviso-reapertura hidden>Al reabrir el pedido se borrarán la fecha de entrega y el número de ticket.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar cambios</button>
                </div>
            </form>
        </div>
    </div>
@endif
@endsection

@push('scripts')
@php
    $archivoPedidosDirectos = public_path('js/pedidos-directos.js');
    $urlPedidosDirectos = parse_url(asset('js/pedidos-directos.js'), PHP_URL_PATH);
@endphp
@if(is_file($archivoPedidosDirectos))
    <script src="{{ asset('js/pedido-directo-telefonos.js') }}?v={{ filemtime(public_path('js/pedido-directo-telefonos.js')) }}" defer></script>
    <script src="{{ $urlPedidosDirectos }}?v={{ hash_file('sha256', $archivoPedidosDirectos) }}" defer></script>
@endif
@endpush
