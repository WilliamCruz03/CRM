@extends('layouts.app')
@section('title', 'Preparar contacto - ' . $cliente->nombre_completo)
@section('page-title', 'Preparar contacto comercial')
@section('content')
<div class="container-fluid seguimiento-comercial" data-contacto-editor
    data-buscar-url="{{ route('ventas.seguimiento-comercial.articulos') }}"
    data-guardar-url="{{ route('ventas.seguimiento-comercial.contacto.guardar', ['cliente' => $cliente->id_Cliente]) }}"
    data-confirmar-url="{{ route('ventas.seguimiento-comercial.contacto.confirmar', ['cliente' => $cliente->id_Cliente]) }}"
    data-csrf="{{ csrf_token() }}" data-nombre="{{ trim((string) $cliente->Nombre) }}"
    data-es-crm="{{ in_array(auth()->user()->sucursal_asignada, [0, '0'], true) ? '1' : '0' }}"
    data-pie="{{ json_encode($configPie, JSON_UNESCAPED_UNICODE) }}" data-colaborador="{{ $colaboradorMensaje }}"
    data-sucursal-id="{{ $sucursalMensajeId }}" data-sucursal-nombre="{{ $sucursalesMensaje->firstWhere('id_sucursal', $sucursalMensajeId)->nombre ?? '' }}"
    data-configurar-pie-url="{{ route('ventas.seguimiento-comercial.pie.configurar') }}"
    data-version="{{ $contacto->version ?? 0 }}" data-plantillas="{{ $plantillas->toJson() }}"
    data-articulos="{{ $articulosSeleccionados->map(fn ($articulo) => ['EAN' => $articulo->ean, 'descripcion' => $articulo->descripcion])->values()->toJson() }}"
    data-mas-comprados="{{ $masComprados->toJson() }}"
    data-mas-comprados-url="{{ route('ventas.seguimiento-comercial.mas-comprados', ['cliente' => $cliente->id_Cliente]) }}"
    data-plantilla-id="{{ $contacto->id_plantilla ?? '' }}"
    data-preparado="{{ $contacto && $contacto->mensaje && (int) $contacto->preparado_por === (int) auth()->id() ? '1' : '0' }}">
    <div class="mb-4 contacto-preparar-encabezado">
        <div><h3><i class="bi bi-chat-dots"></i> Preparar contacto</h3><p class="text-muted mb-0">Selecciona el tipo de contacto y revisa el mensaje antes de abrir WhatsApp.</p></div>
        <a class="btn btn-outline-secondary btn-sm mt-3" href="{{ route('ventas.seguimiento-comercial.show', ['cliente' => $cliente->id_Cliente]) }}"><i class="bi bi-arrow-left"></i> Volver a la ficha</a>
    </div>
    <div class="card mb-4"><div class="card-body">
        @if($nuevoContacto)
            <div class="alert alert-info"><i class="bi bi-info-circle me-1"></i> Se encontró un contacto anterior. Prepararás un nuevo mensaje sin artículos seleccionados; el mensaje y los artículos anteriores se conservan en el historial.</div>
        @elseif(!empty($contacto->mensaje))
            <div class="alert alert-info"><i class="bi bi-info-circle me-1"></i>
                @if($articulosSeleccionados->isNotEmpty())
                    Se encontró un mensaje anterior y se cargaron sus productos automáticamente. Puedes quitar productos o agregar nuevos; el mensaje se actualizará con tu selección mientras no edites el texto manualmente.
                @else
                    Se encontró un mensaje anterior sin productos seleccionados. Puedes agregar productos para preparar tu mensaje.
                @endif
            </div>
        @endif
        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <label for="sucursalMensajeContacto" class="form-label">Sucursal del mensaje</label>
                @if(in_array(auth()->user()->sucursal_asignada, [0, '0'], true))
                <select id="sucursalMensajeContacto" class="form-select">
                    <option value="">Selecciona una sucursal</option>
                    @foreach($sucursalesMensaje as $sucursalMensaje)
                    <option value="{{ $sucursalMensaje->id_sucursal }}" data-nombre="{{ $sucursalMensaje->nombre }}" @selected((int) $sucursalMensajeId === (int) $sucursalMensaje->id_sucursal)>{{ $sucursalMensaje->nombre }}</option>
                    @endforeach
                </select>
                @else
                <input id="sucursalAsignadaMensaje" class="form-control" value="{{ $sucursalesMensaje->firstWhere('id_sucursal', $sucursalMensajeId)->nombre ?? 'Sucursal no disponible' }}" disabled>
                @endif
            </div>
            @if(in_array(auth()->user()->sucursal_asignada, [0, '0'], true))
            <div class="col-md-6 d-flex flex-column justify-content-end">
                <label class="form-check-label"><input type="checkbox" id="activarPieContacto" class="form-check-input me-1" @checked($configPie['activo']) @disabled(!$configPie['disponible'])> Incluir pie en todas las sucursales</label>
                @if(!$configPie['disponible'])<p class="form-text mb-0">Ejecuta el script del pie de mensaje para habilitar esta configuración.</p>@endif
            </div>
            @endif
        </div>
        <label for="tipoContactoComercial" class="form-label">Tipo de contacto</label>
        <select id="tipoContactoComercial" class="form-select contacto-tipo">
            <option value="">Selecciona el tipo de contacto</option>
            @foreach(\App\Services\Ventas\GestionContactoComercial::TIPOS as $valor => $nombre)
            <option value="{{ $valor }}" @selected(($contacto->tipo ?? '') === $valor)>{{ $nombre }}</option>
            @endforeach
        </select>
        <p class="form-text mb-0 mt-2" data-ayuda-tipo>Recompra: un artículo. Complementarios: uno o varios. General: artículos opcionales.</p>
    </div></div>
    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card"><div class="card-header bg-white"><h5 class="mb-0"><i class="bi bi-box-seam"></i> Artículos</h5></div><div class="card-body">
                <label for="buscarArticuloContacto" class="form-label">Buscar por código o descripción</label>
                <div class="search-box"><i class="bi bi-search"></i><input type="text" id="buscarArticuloContacto" class="form-control" maxlength="150" autocomplete="off" placeholder="Escribe al menos 3 caracteres..." disabled></div>
                <div class="text-muted small mt-2" data-busqueda-cargando hidden><span class="spinner-border spinner-border-sm text-primary" role="status"></span> Buscando artículos...</div>
                <div class="alert alert-warning mt-3" data-busqueda-error hidden><span></span> <button type="button" class="btn btn-sm btn-outline-secondary" data-reintentar-articulos>Reintentar</button></div>
                <div class="list-group mt-3 contacto-resultados" data-resultados-articulos></div>
                <div class="border rounded p-3 mt-3 bg-light">
                    <h6 class="mb-1"><i class="bi bi-bag-check"></i> Artículos comprados por este cliente</h6>
                    <p class="text-muted small mb-2">Todos los artículos comprados desde enero de 2025. Primero aparecen los de mayor inventario; después, los agotados de más a menos comprados. Puedes seleccionar también los que indican «Sin inventario». Las existencias corresponden a la sucursal del mensaje.</p>
                    <div class="text-muted small mb-2" data-frecuentes-cargando hidden><span class="spinner-border spinner-border-sm text-primary" role="status"></span> Consultando existencias...</div>
                    <div class="alert alert-warning small" data-frecuentes-error hidden><span></span> <button type="button" class="btn btn-sm btn-outline-secondary" data-reintentar-frecuentes>Reintentar</button></div>
                    <div class="list-group contacto-resultados" data-mas-comprados></div>
                </div>
                <h6 class="mt-4 mb-3">Artículos seleccionados <span class="badge bg-secondary" data-total-articulos>0</span></h6>
                <ul class="list-group" data-seleccion-articulos></ul>
                <p class="form-text mt-2 mb-0">Las descripciones se conservan en el historial del contacto.</p>
            </div></div>
        </div>
        <div class="col-lg-7">
            <div class="card"><div class="card-header bg-white"><h5 class="mb-0"><i class="bi bi-person"></i> {{ $cliente->nombre_completo }}</h5></div><div class="card-body">
                <form data-form-contacto novalidate>
                    <div class="mb-3">
                        <label for="telefonoContactoComercial" class="form-label">Teléfono para WhatsApp</label>
                        <select id="telefonoContactoComercial" class="form-select" @disabled(!$telefonos)>
                            @if(count($telefonos) !== 1)<option value="">Selecciona un teléfono</option>@endif
                            @foreach($telefonos as $campo => $telefono)
                            <option value="{{ $campo }}" @selected(($contacto->telefono_campo ?? '') === $campo)>{{ $campo === 'telefono1' ? 'Principal' : 'Secundario' }} · {{ $telefono['original'] }}</option>
                            @endforeach
                        </select>
                        @if(!$telefonos)<div class="text-danger small mt-2">El cliente no tiene un teléfono válido para WhatsApp. Corrige sus datos antes de preparar el envío.</div>@endif
                    </div>
                    <div class="mb-3">
                        <label for="mensajeContactoComercial" class="form-label">Mensaje para el cliente</label>
                        <p class="form-text mt-0" data-aviso-plantilla>Selecciona un tipo para cargar la plantilla disponible.</p>
                        <textarea id="mensajeContactoComercial" class="form-control" rows="14" maxlength="3000" disabled>{{ $contacto->mensaje_base ?? $contacto->mensaje ?? '' }}</textarea>
                        <p class="form-text mt-2">Puedes editar el nombre, las descripciones y el mensaje; no se modifica el catálogo. El pie que aparece debajo se agrega al final al abrir WhatsApp.</p>
                        <div class="alert alert-warning small mt-2" data-aviso-articulos-mensaje hidden>Cambiaste los artículos o la sucursal y conservamos tu texto editado. Revisa el mensaje o usa «Regenerar mensaje» para incorporar la selección actual.</div>
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2">
                            <small class="text-muted" data-contador-mensaje>0 / 3000</small>
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-regenerar-mensaje disabled><i class="bi bi-arrow-clockwise"></i> Regenerar mensaje</button>
                        </div>
                    </div>
                    <div class="border rounded bg-light p-3 mb-3" data-pie-contenedor hidden>
                        <div class="text-muted small mb-2">Pie del mensaje · no editable</div>
                        <div class="contacto-texto" data-pie-mensaje></div>
                    </div>
                    <div class="mb-3"><label for="preferenciaContactoComercial" class="form-label">Medio de contacto preferido</label>
                        <select id="preferenciaContactoComercial" class="form-select">
                            <option value="">Sin medio registrado</option>
                            @foreach($preferencias as $preferencia)<option value="{{ $preferencia->id_tipo }}" @selected(($contacto->id_preferencia ?? null) == $preferencia->id_tipo)>{{ $preferencia->nombre }}</option>@endforeach
                        </select>
                    </div>
                    <div class="alert alert-info small">Se abrirá WhatsApp con el mensaje preparado; esto no confirma el envío. Después de enviarlo, vuelve aquí y confirma. La preferencia “No desea ser contactado” bloquea nuevos mensajes.</div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-success" @disabled(!$telefonos) data-abrir-whatsapp><i class="bi bi-whatsapp"></i> Abrir WhatsApp</button>
                        <button type="button" class="btn btn-primary" data-confirmar-envio disabled><i class="bi bi-check2-circle"></i> Confirmar envío</button>
                    </div>
                    <p class="form-text mb-0 mt-3" data-estado-borrador></p>
                </form>
            </div></div>
        </div>
    </div>
    <div class="modal fade" id="modalAbrirWhatsAppContacto" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
            <div class="modal-header bg-info text-white"><h5 class="modal-title">Abrir WhatsApp</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <p>¿Dónde deseas abrir el mensaje preparado?</p>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-success" data-whatsapp-web><i class="bi bi-globe"></i> WhatsApp Web</button>
                    <button type="button" class="btn btn-outline-success" data-whatsapp-escritorio><i class="bi bi-window"></i> Aplicación de escritorio</button>
                </div>
                <p class="text-muted small mt-3 mb-0">Para usar la aplicación de escritorio debes tenerla instalada. Después de enviar el mensaje, vuelve al CRM y confirma el envío.</p>
            </div>
        </div></div>
    </div>
    <div class="modal fade" id="modalConfirmacionContactoComercial" tabindex="-1" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
            <div class="modal-header bg-info text-white"><h5 class="modal-title">Confirmar acción</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
            <div class="modal-body"><p class="mb-0" data-texto-confirmacion></p></div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button type="button" class="btn btn-primary" data-aceptar-confirmacion>Continuar</button></div>
        </div></div>
    </div>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/contacto-comercial.js') }}?v={{ filemtime(public_path('js/contacto-comercial.js')) }}" defer></script>
@endpush
