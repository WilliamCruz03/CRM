<!-- Modal Editar Patología -->
<div class="modal fade" id="modalEditarPatologia" tabindex="-1" aria-labelledby="modalEditarPatologiaLabel" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-warning">
                <h5 class="modal-title" id="modalEditarPatologiaLabel">
                    <i class="bi bi-pencil-square"></i> Editar Patología
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="formEditarPatologia">
                    @csrf
                    @method('PUT')
                    <input type="hidden" id="edit_patologia_id" name="patologia_id">
                    
                    <div class="mb-3">
                        <label class="form-label">Descripción de la patología <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="edit_patologia_descripcion" name="descripcion" 
                               oninput="aMayusculas(event)"
                               required>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-warning" onclick="guardarEdicionPatologia()">Guardar cambios</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
// La variable patologiaActualId se define en el index

window.guardarEdicionPatologia = function() {
    const id = document.getElementById('edit_patologia_id').value;
    const descripcion = document.getElementById('edit_patologia_descripcion').value.trim();
    
    if (!descripcion) {
        if (window.mostrarToast) window.mostrarToast('La descripción es requerida', 'warning');
        return;
    }
    
    const estadoGuardado = window.crmGuardado.iniciar(document.querySelector('#modalEditarPatologia .modal-footer .btn-warning'));
    if (!estadoGuardado) return;
    fetch(`/enfermedades/${id}`, {
        method: 'PUT',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': '{{ csrf_token() }}'
        },
        body: JSON.stringify({ descripcion: descripcion })
    })
    .then(window.crmGuardado.leerRespuesta)
    .then(data => {
        if (data.success) {
            estadoGuardado.confirmar('patologias-table-container');
            const modal = bootstrap.Modal.getInstance(document.getElementById('modalEditarPatologia'));
            modal.hide();
            if (window.mostrarToast) window.mostrarToast('Patología actualizada', 'success');
            window.refrescarListadoPatologias?.();
        } else {
            if (window.mostrarToast) window.mostrarToast(data.message || 'Error al actualizar', 'danger');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        estadoGuardado.fallo(error);
    }).finally(() => estadoGuardado.terminar());
};

// Limpiar el campo cuando se cierra el modal
document.addEventListener('DOMContentLoaded', function() {
    const modalEditar = document.getElementById('modalEditarPatologia');
    if (modalEditar) {
        modalEditar.addEventListener('hidden.bs.modal', function() {
            document.getElementById('edit_patologia_descripcion').value = '';
            document.getElementById('edit_patologia_id').value = '';
        });
    }
});

// Event listener para cargar datos al abrir el modal
document.addEventListener('DOMContentLoaded', function() {
    const modalEditar = document.getElementById('modalEditarPatologia');
    if (modalEditar) {
        modalEditar.addEventListener('show.bs.modal', function(event) {
            const button = event.relatedTarget;
            const patologiaId = button.getAttribute('data-patologia-id');
            
            // Mostrar loading en el campo de descripción
            const descripcionInput = document.getElementById('edit_patologia_descripcion');
            if (descripcionInput) {
                descripcionInput.value = 'Cargando...';
                descripcionInput.disabled = true;
            }
            
            fetch(`/enfermedades/${patologiaId}/edit`, {
                headers: { 'Accept': 'application/json' }
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error(`Error HTTP: ${response.status}`);
                }
                return response.json();
            })
            .then(data => {
                // Habilitar el campo nuevamente
                if (descripcionInput) {
                    descripcionInput.disabled = false;
                }
                
                if (data.success) {
                    document.getElementById('edit_patologia_id').value = data.data.id_patologia;
                    document.getElementById('edit_patologia_descripcion').value = data.data.descripcion;
                } else {
                    // Mostrar error del servidor
                    if (window.mostrarToast) {
                        window.mostrarToast(data.message || 'Error al cargar los datos', 'danger');
                    }
                    // Cerrar el modal si hubo error
                    const modal = bootstrap.Modal.getInstance(document.getElementById('modalEditarPatologia'));
                    if (modal) modal.hide();
                }
            })
            .catch(error => {
                console.error('Error:', error);
                if (descripcionInput) {
                    descripcionInput.disabled = false;
                    descripcionInput.value = '';
                }
                
                let mensajeError = 'Error de conexión al cargar los datos';
                if (error.message.includes('404')) {
                    mensajeError = 'La patología no existe o fue eliminada';
                } else if (error.message.includes('403')) {
                    mensajeError = 'No tienes permiso para editar esta patología';
                } else if (error.message.includes('500')) {
                    mensajeError = 'Error interno del servidor';
                }
                
                if (window.mostrarToast) {
                    window.mostrarToast(mensajeError, 'danger');
                }
                
                // Cerrar el modal si hubo error
                const modal = bootstrap.Modal.getInstance(document.getElementById('modalEditarPatologia'));
                if (modal) modal.hide();
            });
        });
    }
});
</script>
@endpush