<!-- Modal Confirmar Eliminación -->
<div class="modal fade" id="modalConfirmarEliminar" tabindex="-1" aria-labelledby="modalConfirmarEliminarLabel" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white" id="modalConfirmarHeader">
                <h5 class="modal-title" id="modalConfirmarTitulo"><i class="bi bi-exclamation-triangle-fill"></i> Confirmar Eliminación</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center py-4">
                <i class="bi bi-trash3-fill text-danger" id="modalConfirmarIcono" style="font-size: 3rem;"></i>
                <h4 class="mt-3" id="modalConfirmarPregunta">¿Estás seguro?</h4>
                <p class="text-muted" id="detalleConfirmacion"></p>
            </div>
            <div class="modal-footer justify-content-center">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-danger" id="btnConfirmarEliminar">
                    <i class="bi bi-trash" id="btnConfirmarIcono"></i> <span id="btnConfirmarTexto">Sí, eliminar</span>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
// Variables globales para el modal
var tipoEliminar = null;
var idEliminar = null;
var nombreEliminar = null;
var callbackEliminar = null;

// Función para abrir el modal (ahora con estilo dinámico)
window.confirmarEliminar = function(tipo, id, nombre, callback = null) {
    if (window.crmGuardado.enCurso(document.getElementById('btnConfirmarEliminar'))) return;
    tipoEliminar = tipo;
    idEliminar = id;
    nombreEliminar = nombre;
    callbackEliminar = callback;
    
    // Configuración según el tipo
    const config = {
        'cliente': { color: 'danger', icono: 'bi-trash3-fill', titulo: 'Confirmar Eliminación', pregunta: '¿Estás seguro?', btnTexto: 'Sí, eliminar', btnIcono: 'bi-trash' },
        'bloquear_cliente': { color: 'danger', icono: 'bi-lock-fill', titulo: 'Confirmar Bloqueo', pregunta: '¿Bloquear cliente?', btnTexto: 'Sí, bloquear', btnIcono: 'bi-lock' },
        'desbloquear_cliente': { color: 'success', icono: 'bi-unlock-fill', titulo: 'Confirmar Desbloqueo', pregunta: '¿Desbloquear cliente?', btnTexto: 'Sí, desbloquear', btnIcono: 'bi-unlock' },
        'enfermedad': { color: 'danger', icono: 'bi-trash3-fill', titulo: 'Confirmar Eliminación', pregunta: '¿Estás seguro?', btnTexto: 'Sí, eliminar', btnIcono: 'bi-trash' },
        'patologia': { color: 'danger', icono: 'bi-trash3-fill', titulo: 'Confirmar Eliminación', pregunta: '¿Estás seguro?', btnTexto: 'Sí, eliminar', btnIcono: 'bi-trash' },
        'preferencia': { color: 'danger', icono: 'bi-trash3-fill', titulo: 'Confirmar Eliminación', pregunta: '¿Estás seguro?', btnTexto: 'Sí, eliminar', btnIcono: 'bi-trash' },
        'interes': { color: 'danger', icono: 'bi-trash3-fill', titulo: 'Confirmar Eliminación', pregunta: '¿Estás seguro?', btnTexto: 'Sí, eliminar', btnIcono: 'bi-trash' },
        'usuario': { color: 'danger', icono: 'bi-trash3-fill', titulo: 'Confirmar Eliminación', pregunta: '¿Estás seguro?', btnTexto: 'Sí, eliminar', btnIcono: 'bi-trash' },
        'permisos': { color: 'danger', icono: 'bi-trash3-fill', titulo: 'Confirmar Eliminación', pregunta: '¿Estás seguro?', btnTexto: 'Sí, eliminar', btnIcono: 'bi-trash' },
        'cotizacion': { color: 'danger', icono: 'bi-trash3-fill', titulo: 'Confirmar Eliminación', pregunta: '¿Estás seguro?', btnTexto: 'Sí, eliminar', btnIcono: 'bi-trash' },
        'producto_pedido': { color: 'danger', icono: 'bi-trash3-fill', titulo: 'Confirmar Eliminación', pregunta: '¿Estás seguro?', btnTexto: 'Sí, eliminar', btnIcono: 'bi-trash' },
        'cancelar_pedido': { color: 'warning', icono: 'bi-x-circle-fill', titulo: 'Confirmar Cancelación', pregunta: '¿Cancelar pedido?', btnTexto: 'Sí, cancelar', btnIcono: 'bi-x-circle' },
        'marcar_listo': { color: 'success', icono: 'bi-check-circle-fill', titulo: 'Confirmar acción', pregunta: '¿Marcar como lista?', btnTexto: 'Sí, marcar', btnIcono: 'bi-check-lg' },
        'contacto_realizado': { color: 'success', icono: 'bi-check-circle-fill', titulo: 'Confirmar Realizado', pregunta: '¿Marcar como realizado?', btnTexto: 'Sí, marcar', btnIcono: 'bi-check-lg' },
        'agenda_contacto': { color: 'danger', icono: 'bi-trash3-fill', titulo: 'Confirmar Eliminación', pregunta: '¿Estás seguro?', btnTexto: 'Sí, eliminar', btnIcono: 'bi-trash' },
        'respaldo': { color: 'danger', icono: 'bi-database-fill', titulo: 'Confirmar Eliminación', pregunta: '¿Estás seguro?', btnTexto: 'Sí, eliminar', btnIcono: 'bi-trash' }
    };
    
    const c = config[tipo] || { color: 'danger', icono: 'bi-question-circle-fill', titulo: 'Confirmar acción', pregunta: '¿Estás seguro?', btnTexto: 'Aceptar', btnIcono: 'bi-check-lg' };
    
    // Definir mensaje
    const mensajesPorTipo = {
        'cliente': `¿Eliminar el cliente "${nombre}"? Esta acción no se puede deshacer.`,
        'bloquear_cliente': `¿Bloquear el cliente "${nombre}"? Un cliente bloqueado tendra restricciones en el sistema.`,
        'desbloquear_cliente': `¿Desbloquear el cliente "${nombre}"? El cliente volverá a tener acceso completo.`,
        'enfermedad': `¿Eliminar la enfermedad "${nombre}"? Esta acción no se puede deshacer.`,
        'patologia': `¿Eliminar la patología "${nombre}"? Esta acción no se puede deshacer.`,
        'preferencia': `¿Eliminar esta preferencia? Esta acción no se puede deshacer.`,
        'interes': `¿Eliminar el interés "${nombre}"? Esta acción no se puede deshacer.`,
        'usuario': `¿Eliminar el usuario "${nombre}"? Esta acción no se puede deshacer.`,
        'permisos': `¿Eliminar el usuario "${nombre}"? Esta acción no se puede deshacer.`,
        'cotizacion': `¿Eliminar la cotización "${nombre}"? Esta acción no se puede deshacer.`,
        'producto_pedido': `¿Eliminar "${nombre}" del pedido? Esta acción no se puede deshacer.`,
        'cancelar_pedido': `¿Cancelar el pedido "${nombre}"? Esta acción no se puede deshacer.`,
        'marcar_listo': `¿Marcar "${nombre}" como lista? Una vez marcada, no se puede deshacer.`,
        'contacto_realizado': `¿Marcar el contacto "${nombre}" como realizado? Esta acción no se puede deshacer.`,
        'agenda_contacto': `¿Eliminar el contacto "${nombre}"? Esta acción no se puede deshacer.`,
        'respaldo': `¿Eliminar el respaldo "${nombre}"? Esta acción no se puede deshacer.`
    };
    
    const mensaje = mensajesPorTipo[tipo] || `¿${nombre}?`;
    
    // Aplicar estilos dinámicos
    const header = document.getElementById('modalConfirmarHeader');
    const titulo = document.getElementById('modalConfirmarTitulo');
    const icono = document.getElementById('modalConfirmarIcono');
    const pregunta = document.getElementById('modalConfirmarPregunta');
    const btn = document.getElementById('btnConfirmarEliminar');
    const btnIcono = document.getElementById('btnConfirmarIcono');
    const btnTexto = document.getElementById('btnConfirmarTexto');
    
    header.className = `modal-header bg-${c.color} text-white`;
    titulo.innerHTML = `<i class="bi ${c.icono}"></i> ${c.titulo}`;
    icono.className = `bi ${c.icono} text-${c.color}`;
    pregunta.textContent = c.pregunta;
    btn.className = `btn btn-${c.color}`;
    btnIcono.className = `bi ${c.btnIcono}`;
    btnTexto.textContent = c.btnTexto;
    
    document.getElementById('detalleConfirmacion').textContent = mensaje;
    
    new bootstrap.Modal(document.getElementById('modalConfirmarEliminar')).show();
};

// Función para eliminar producto del pedido (sin mensaje adicional)
window.ejecutarEliminarProductoPedido = function(index, nombre) {
    if (typeof window.eliminarProductoPorIndice === 'function') {
        window.eliminarProductoPorIndice(index);
        if (window.mostrarToast) window.mostrarToast(`"${nombre}" eliminado del pedido`, 'success');
    }
};

// Función para cancelar pedido
window.ejecutarCancelarPedido = function(id, folio) {
    const estadoGuardado = window.crmGuardado.iniciar(document.getElementById('btnConfirmarEliminar'));
    if (!estadoGuardado) return;
    fetch(`/ventas/pedidos/${id}`, {
        method: 'DELETE',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content'),
            'Accept': 'application/json'
        }
    })
    .then(window.crmGuardado.leerRespuesta)
    .then(data => {
        if (data.success) {
            estadoGuardado.confirmar('tabla-pedidos-container');
            if (window.mostrarToast) window.mostrarToast(`Pedido "${folio}" cancelado correctamente`, 'success');
            window.refrescarTablaPedidos?.(false, false);
        } else {
            const errorMsg = data.message || 'Error al cancelar el pedido';
            if (window.mostrarToast) window.mostrarToast(errorMsg, 'danger');
        }
    })
    .catch(error => {
        console.error('Error al cancelar:', error);
        estadoGuardado.fallo(error);
    }).finally(() => estadoGuardado.terminar());
};

// Función para eliminar usuario
window.ejecutarEliminarUsuario = function(id, nombre) {
    const estadoGuardado = window.crmGuardado.iniciar(document.getElementById('btnConfirmarEliminar'));
    if (!estadoGuardado) return;
    fetch(`/seguridad/usuarios/${id}`, {
        method: 'DELETE',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content'),
            'Accept': 'application/json'
        }
    })
    .then(window.crmGuardado.leerRespuesta)
    .then(data => {
        if (data.success) {
            estadoGuardado.confirmar('seguridad-table-container');
            const fila = document.getElementById(`usuario-row-${id}`);
            if (fila) fila.remove();
            if (window.mostrarToast) window.mostrarToast(`Usuario "${nombre}" eliminado correctamente`, 'success');
        } else {
            const errorMsg = data.message || 'Error al eliminar el usuario';
            if (window.mostrarToast) window.mostrarToast(errorMsg, 'danger');
        }
    })
    .catch(error => {
        console.error('Error al eliminar:', error);
        estadoGuardado.fallo(error);
    }).finally(() => estadoGuardado.terminar());
};

// Función para eliminar cotización
window.ejecutarEliminarCotizacion = function(id, folio) {
    const estadoGuardado = window.crmGuardado.iniciar(document.getElementById('btnConfirmarEliminar'));
    if (!estadoGuardado) return;
    fetch(`/ventas/cotizaciones/${id}`, {
        method: 'DELETE',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content'),
            'Accept': 'application/json'
        }
    })
    .then(window.crmGuardado.leerRespuesta)
    .then(data => {
        if (data.success) {
            estadoGuardado.confirmar('tabla-cotizaciones-container');
            const fila = document.getElementById(`cotizacion-row-${id}`);
            if (fila) fila.remove();
            if (window.mostrarToast) window.mostrarToast(`Cotización "${folio}" eliminada correctamente`, 'success');
        } else {
            const errorMsg = data.message || 'Error al eliminar la cotización';
            if (window.mostrarToast) window.mostrarToast(errorMsg, 'danger');
        }
    })
    .catch(error => {
        console.error('Error al eliminar:', error);
        estadoGuardado.fallo(error);
    }).finally(() => estadoGuardado.terminar());
};

// Función para eliminar cliente
window.ejecutarEliminarCliente = function(id, nombre) {
    const estadoGuardado = window.crmGuardado.iniciar(document.getElementById('btnConfirmarEliminar'));
    if (!estadoGuardado) return;
    fetch(`/clientes/${id}`, {
        method: 'DELETE',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content'),
            'Accept': 'application/json'
        }
    })
    .then(window.crmGuardado.leerRespuesta)
    .then(data => {
        if (data.success) {
            estadoGuardado.confirmar('clientes-table-container');
            const fila = document.getElementById(`cliente-row-${id}`);
            if (fila) fila.remove();
            if (window.mostrarToast) window.mostrarToast(`Cliente "${nombre}" eliminado correctamente`, 'success');
        } else {
            const errorMsg = data.message || 'Error al eliminar el cliente';
            if (window.mostrarToast) window.mostrarToast(errorMsg, 'danger');
        }
    })
    .catch(error => {
        console.error('Error al eliminar:', error);
        estadoGuardado.fallo(error);
    }).finally(() => estadoGuardado.terminar());
};

// Función para eliminar patología
window.ejecutarEliminarPatologia = function(id, nombre) {
    const estadoGuardado = window.crmGuardado.iniciar(document.getElementById('btnConfirmarEliminar'));
    if (!estadoGuardado) return;
    fetch(`/enfermedades/${id}`, {
        method: 'DELETE',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content'),
            'Accept': 'application/json'
        }
    })
    .then(window.crmGuardado.leerRespuesta)
    .then(data => {
        if (data.success) {
            estadoGuardado.confirmar('patologias-table-container');
            window.refrescarListadoPatologias?.();
            window.mostrarToast?.('Patología eliminada correctamente', 'success');
        } else {
            const errorMsg = data.message || 'Error al eliminar la patología';
            if (window.mostrarToast) window.mostrarToast(errorMsg, 'danger');
        }
    })
    .catch(error => {
        console.error('Error al eliminar:', error);
        estadoGuardado.fallo(error);
    }).finally(() => estadoGuardado.terminar());
};

// Función para eliminar interés
window.ejecutarEliminarInteres = function(id, nombre) {
    const estadoGuardado = window.crmGuardado.iniciar(document.getElementById('btnConfirmarEliminar'));
    if (!estadoGuardado) return;
    fetch(`/intereses/${id}`, {
        method: 'DELETE',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content'),
            'Accept': 'application/json'
        }
    })
    .then(window.crmGuardado.leerRespuesta)
    .then(data => {
        if (data.success) {
            estadoGuardado.confirmar('intereses-table-container');
            window.refrescarListadoIntereses?.();
            window.mostrarToast?.('Interés eliminado correctamente', 'success');
        } else {
            const errorMsg = data.message || 'Error al eliminar el interés';
            if (window.mostrarToast) window.mostrarToast(errorMsg, 'danger');
        }
    })
    .catch(error => {
        console.error('Error al eliminar:', error);
        estadoGuardado.fallo(error);
    }).finally(() => estadoGuardado.terminar());
};

// Botón confirmar del modal
document.getElementById('btnConfirmarEliminar')?.addEventListener('click', function() {
    const modal = bootstrap.Modal.getInstance(document.getElementById('modalConfirmarEliminar'));
    modal.hide();
    
    // Si hay callback personalizado, usarlo
    if (callbackEliminar && typeof callbackEliminar === 'function') {
        callbackEliminar();
    }
    // Si no, usar la lógica original por tipo
    else if (tipoEliminar === 'cliente' && window.ejecutarEliminarCliente) {
        window.ejecutarEliminarCliente(idEliminar, nombreEliminar);
    } else if (tipoEliminar === 'enfermedad' && window.ejecutarEliminarEnfermedad) {
        window.ejecutarEliminarEnfermedad(idEliminar, nombreEliminar);
    } else if (tipoEliminar === 'patologia' && window.ejecutarEliminarPatologia) {
        window.ejecutarEliminarPatologia(idEliminar, nombreEliminar);
    } else if (tipoEliminar === 'preferencia' && window.ejecutarEliminarPreferencia) {
        window.ejecutarEliminarPreferencia(idEliminar, nombreEliminar);
    } else if (tipoEliminar === 'interes' && window.ejecutarEliminarInteres) {
        window.ejecutarEliminarInteres(idEliminar, nombreEliminar);
    } else if (tipoEliminar === 'usuario' && window.ejecutarEliminarUsuario) {
        window.ejecutarEliminarUsuario(idEliminar, nombreEliminar);
    } else if (tipoEliminar === 'cotizacion' && window.ejecutarEliminarCotizacion) {
        window.ejecutarEliminarCotizacion(idEliminar, nombreEliminar);
    } else if (tipoEliminar === 'producto_pedido' && window.ejecutarEliminarProductoPedido) {
        window.ejecutarEliminarProductoPedido(idEliminar, nombreEliminar);
    } else if (tipoEliminar === 'cancelar_pedido' && window.ejecutarCancelarPedido) {
        window.ejecutarCancelarPedido(idEliminar, nombreEliminar);
    } else if (tipoEliminar === 'marcar_listo' && window.ejecutarMarcarListo) {
        window.ejecutarMarcarListo(idEliminar, nombreEliminar);
    } else if (tipoEliminar === 'respaldo' && window.ejecutarEliminarRespaldo) {
        window.ejecutarEliminarRespaldo(idEliminar, nombreEliminar);
    } else if (tipoEliminar === 'permisos' && window.ejecutarEliminarUsuario) {
        window.ejecutarEliminarUsuario(idEliminar, nombreEliminar);
    } else {
        if (window.mostrarToast) {
            window.mostrarToast('No se ha implementado la función para eliminar este tipo de elemento', 'warning');
        }
    }
    
    // Limpiar variables
    tipoEliminar = null;
    idEliminar = null;
    nombreEliminar = null;
    callbackEliminar = null;
});
</script>
