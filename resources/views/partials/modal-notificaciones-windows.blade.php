<div class="modal fade" id="configuracionNotificacionesWindows" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-bell me-2"></i>Notificaciones de Windows</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" title="Cerrar"></button>
            </div>
            <div class="modal-body" id="recordatoriosPedidosWindows"
                data-usuario="{{ auth()->id() }}"
                data-sucursal="{{ (int) auth()->user()->sucursal_asignada }}"
                data-consulta="{{ route('ventas.sobre-pedido.recordatorio', [], false) }}"
                data-destino="{{ route('ventas.sobre-pedido.index', [], false) }}"
                data-icono="{{ asset('images/logo-fp-normal.png') }}">
                <p>Consultamos el inventario de tu sucursal asignada <strong>cada 5 minutos</strong>. Si un pedido con anticipo sigue en proceso y tiene artículos disponibles, recibirás un aviso para realizar la venta.</p>
                <p class="text-muted small">Solo se consultan códigos de barras reales; los artículos con código temporal se omiten. Si tu sucursal asignada es 0, no se generan avisos de inventario.</p>
                <p class="text-muted small">Mantén el CRM abierto; puedes minimizarlo. Los avisos pueden retrasarse si el equipo se suspende o el navegador pausa la pestaña. No se agregan a la campana del CRM.</p>
                <div class="border rounded p-3 mb-3" role="status" data-estado-notificaciones></div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-primary" data-activar-notificaciones>Activar notificaciones</button>
                    <button type="button" class="btn btn-outline-secondary" data-probar-notificaciones>Probar aviso</button>
                    <button type="button" class="btn btn-outline-danger" data-desactivar-notificaciones>Desactivar</button>
                </div>
                <p class="text-muted small mt-3 mb-0">La configuración se guarda para tu usuario en este navegador. Si bloqueaste las notificaciones, habilítalas desde los permisos del sitio. Windows también debe permitir avisos del navegador.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
