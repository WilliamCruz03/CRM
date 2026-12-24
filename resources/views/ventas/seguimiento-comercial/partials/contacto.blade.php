@if($contactosDisponibles)
@include('ventas.seguimiento-comercial.partials.anotaciones')
@endif
<div class="card mb-4 contacto-gestion">
    <div class="card-header bg-white d-flex flex-wrap align-items-center justify-content-between gap-3">
        <h5 class="mb-0"><i class="bi bi-chat-dots"></i> Contacto comercial</h5>
        <div class="d-flex flex-wrap gap-2">
            @if($contacto && $contacto->contactado)<span class="badge bg-success">Contactado</span>@endif
            @if($contacto && $contacto->no_contactar)<span class="badge bg-danger">No contactar</span>@endif
            @if($contacto && !$contacto->no_contactar && $contacto->preferencia_contacto === 'acepta_futuros_contactos')<span class="badge bg-info text-dark">Acepta nuevos contactos</span>@endif
        </div>
    </div>
    <div class="card-body">
        @if(!$contactosDisponibles)
            <div class="alert alert-info mb-0">La consulta de compras está disponible. Para habilitar los contactos, ejecuta el script SQL de Seguimiento comercial.</div>
        @else
            @if($contacto)
            <div class="row g-4 contacto-gestion-resumen">
                <div class="col-md-4"><div class="text-muted small mb-2">Gestión</div><strong>{{ $contacto->estado === 'confirmado' ? 'Envío confirmado' : 'Sin envío confirmado' }}</strong></div>
                <div class="col-md-4"><div class="text-muted small mb-2">Resultado del mensaje</div><span class="badge bg-{{ \App\Services\Ventas\GestionContactoComercial::COLORES_RESULTADO[$contacto->resultado] ?? 'secondary' }}">{{ $nombresResultados->get($contacto->resultado, $contacto->resultado) }}</span></div>
                <div class="col-md-4"><div class="text-muted small mb-2">Fecha y hora de envío</div><strong>{{ $contacto->envio_confirmado_en ? \Carbon\Carbon::parse($contacto->envio_confirmado_en)->format('d/m/Y H:i') : 'Sin confirmar' }}</strong></div>
            </div>
            <p class="contacto-preferencia"><span class="text-muted">Preferencia del cliente:</span>
                @if($contacto->no_contactar)<span class="badge bg-danger">No contactar</span>
                @else<span class="badge bg-secondary">{{ $preferenciasCliente->firstWhere('codigo', $contacto->preferencia_contacto ?? 'sin_preferencia')->nombre ?? 'Sin preferencia registrada' }}</span>@endif
            </p>
            @if($contacto->id_preferencia)
                <p class="contacto-preferencia"><i class="bi bi-chat-square-text me-2 text-primary"></i><span class="text-muted">Medio de contacto preferido:</span> <strong>{{ $preferencias->firstWhere('id_tipo', $contacto->id_preferencia)->nombre ?? 'Preferencia registrada no disponible en el catálogo activo' }}</strong></p>
            @endif
            @if($contacto->mensaje)
            <details class="contacto-mensaje">
                <summary class="contacto-mensaje-boton">
                    <i class="bi bi-chat-left-text"></i>
                    <span>Ver mensaje {{ $contacto->estado === 'confirmado' ? 'enviado' : 'preparado' }}</span>
                    <i class="bi bi-chevron-down contacto-mensaje-chevron"></i>
                </summary>
                <div class="contacto-mensaje-cuerpo">
                    <p class="contacto-texto mb-0">{{ $contacto->mensaje }}</p>
                </div>
            </details>
            @endif
            @endif
            @if($puedeContactar)
            <div class="contacto-acciones">
            @if($contacto && $contacto->no_contactar)
                <div class="alert alert-danger">Este cliente solicitó no ser contactado. No se permite preparar mensajes.</div>
            @elseif(!$puedePrepararContacto)
                <p class="text-muted mb-3">Actualiza la preferencia del cliente para habilitar la preparación de mensajes.</p>
            @else
                <a class="btn btn-primary me-2 mb-2" href="{{ route('ventas.seguimiento-comercial.contacto', ['cliente' => $cliente->id_Cliente]) }}"><i class="bi bi-chat-text"></i> {{ $contacto && $contacto->estado === 'confirmado' ? 'Preparar nuevo contacto' : ($contacto && $contacto->mensaje ? 'Continuar preparación' : 'Preparar contacto') }}</a>
            @endif
            <button type="button" class="btn btn-outline-primary mb-2" data-bs-toggle="modal" data-bs-target="#modalResultadoContacto"><i class="bi bi-pencil-square me-1"></i>Actualizar resultado y preferencia</button>
            </div>
            @endif
            @if($historialContacto && $historialContacto->total())
                <section class="contacto-historial">
                <h6 class="mb-3"><i class="bi bi-clock-history me-2 text-primary"></i>Historial de contactos</h6>
                <div class="table-responsive"><table class="table table-hover align-middle">
                    <thead class="table-light"><tr><th>Fecha y hora</th><th>Colaborador</th><th>Sucursal</th><th>Gestión</th></tr></thead>
                    <tbody>@foreach($historialContacto as $evento)
                        <tr>
                            <td class="text-nowrap">{{ \Carbon\Carbon::parse($evento->registrado_en)->format('d/m/Y H:i') }}</td>
                            <td>{{ $evento->operador }}</td>
                            <td>{{ $evento->sucursal }}</td>
                            <td>{{ ['borrador_guardado' => 'Mensaje preparado', 'envio_confirmado' => 'Envío confirmado', 'resultado_actualizado' => 'Resultado / preferencia', 'recontacto_iniciado' => 'Nuevo contacto iniciado'][$evento->evento] ?? $evento->evento }}<div class="text-muted small">{{ $nombresResultados->get($evento->resultado, $evento->resultado) }}</div>
                                @php($detalleEvento = json_decode($evento->detalle ?? '{}', true) ?: [])
                                <div class="text-muted small">Preferencia: {{ $preferenciasCliente->firstWhere('codigo', $detalleEvento['preferencia_contacto'] ?? (!empty($detalleEvento['no_contactar']) ? 'no_contactar' : 'sin_preferencia'))->nombre ?? 'Sin preferencia registrada' }}</div>
                                @if(!empty($detalleEvento['mensaje']))
                                <details class="mt-2"><summary class="text-primary">Ver mensaje y artículos</summary>
                                    <p class="contacto-texto mt-2 mb-2">{{ $detalleEvento['mensaje'] }}</p>
                                    @if(!empty($detalleEvento['articulos']))<ul class="small mb-2">@foreach($detalleEvento['articulos'] as $articuloEvento)<li>{{ $articuloEvento['ean'] }} · {{ $articuloEvento['descripcion'] }}</li>@endforeach</ul>@endif
                                </details>
                                @endif
                            </td>
                        </tr>
                    @endforeach</tbody>
                </table></div>
                {{ $historialContacto->links('pagination.bootstrap-5') }}
                </section>
            @endif
        @endif
    </div>
</div>
@if($contactosDisponibles && $puedeContactar)
<div class="modal fade" id="modalResultadoContacto" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg"><div class="modal-content">
        <div class="modal-header bg-info text-white"><h5 class="modal-title">Resultado y preferencia del contacto</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
        <div class="modal-body"><p class="fw-semibold">{{ $cliente->nombre_completo }}</p>
            <form id="formResultadoContacto" data-form-resultado action="{{ route('ventas.seguimiento-comercial.contacto.resultado', ['cliente' => $cliente->id_Cliente]) }}" method="post">
                @csrf
                <input type="hidden" name="version" value="{{ $contacto->version ?? 0 }}">
                <label for="resultadoContacto" class="form-label">Resultado del mensaje</label>
                <select id="resultadoContacto" name="resultado" class="form-select mb-3">
                    @foreach($resultadosContacto as $resultado)
                        @if(($contacto && $contacto->estado === 'confirmado') || $resultado->codigo === 'pendiente')
                        <option value="{{ $resultado->codigo }}" @selected(($contacto->resultado ?? 'pendiente') === $resultado->codigo)>{{ $resultado->nombre }}</option>
                        @endif
                    @endforeach
                </select>
                <p class="form-text">Registra lo que verificaste en WhatsApp; el CRM no detecta automáticamente la entrega ni la lectura.</p>
                <label for="preferenciaClienteContacto" class="form-label">Preferencia del cliente</label>
                <select id="preferenciaClienteContacto" name="preferencia_contacto" class="form-select mb-3">
                    @foreach($preferenciasCliente as $preferenciaCliente)
                    <option value="{{ $preferenciaCliente->codigo }}" @selected(($contacto->preferencia_contacto ?? 'sin_preferencia') === $preferenciaCliente->codigo)>{{ $preferenciaCliente->nombre }}</option>
                    @endforeach
                </select>
                <p class="form-text">Solo “No desea ser contactado” bloquea nuevos mensajes. Al cambiar a “Sin preferencia registrada” o “Desea ser contactado nuevamente”, podrás contactar al cliente otra vez.</p>
                <label for="preferenciaResultadoContacto" class="form-label">Medio de contacto preferido</label>
                <select id="preferenciaResultadoContacto" name="id_preferencia" class="form-select mb-3"><option value="">Sin medio registrado</option>@foreach($preferencias as $preferencia)<option value="{{ $preferencia->id_tipo }}" @selected(($contacto->id_preferencia ?? null) == $preferencia->id_tipo)>{{ $preferencia->nombre }}</option>@endforeach</select>
            </form>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button type="submit" form="formResultadoContacto" class="btn btn-primary" data-guardar-resultado>Guardar resultado</button></div>
    </div></div>
</div>
@endif
