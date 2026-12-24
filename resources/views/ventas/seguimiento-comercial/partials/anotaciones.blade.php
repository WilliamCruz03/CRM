<section class="contacto-anotacion mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
        <h5 class="mb-0"><i class="bi bi-journal-text me-2"></i>Anotaciones de colaboradores</h5>
        @if($puedeContactar)
        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalAnotacionContacto"><i class="bi bi-plus-circle me-1"></i>Agregar anotación</button>
        @endif
    </div>
    <p class="small mb-3">Historial compartido entre sucursales. Las notas se conservan para futuros contactos y no se envían por WhatsApp.</p>
    <div class="small mb-2" data-anotaciones-cargando hidden><span class="spinner-border spinner-border-sm text-primary" role="status"></span> Cargando anotaciones...</div>
    <button type="button" class="btn btn-sm btn-outline-primary mb-2" data-reintentar-anotaciones hidden>Reintentar</button>
    <div data-listado-anotaciones data-url="{{ route('ventas.seguimiento-comercial.anotaciones.index', ['cliente' => $cliente->id_Cliente]) }}">
        @include('ventas.seguimiento-comercial.partials.anotaciones-listado')
    </div>
</section>
@if($puedeContactar)
<div class="modal fade" id="modalAnotacionContacto" tabindex="-1">
    <div class="modal-dialog modal-lg"><div class="modal-content">
        <div class="modal-header bg-info text-white"><h5 class="modal-title">Agregar anotación</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
        <form data-form-anotacion action="{{ route('ventas.seguimiento-comercial.anotaciones.store', ['cliente' => $cliente->id_Cliente]) }}" method="post">
            @csrf
            <div class="modal-body">
                <p class="fw-semibold">{{ $cliente->nombre_completo }}</p>
                <label for="nuevaAnotacionContacto" class="form-label">Anotación</label>
                <textarea id="nuevaAnotacionContacto" name="anotacion" class="form-control" rows="5" minlength="3" maxlength="2000" required placeholder="Registra información útil para quienes contacten al cliente posteriormente."></textarea>
                <p class="form-text mb-0">Se registrarán tu nombre, sucursal y la fecha y hora de captura.</p>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-primary" data-guardar-anotacion>Guardar anotación</button></div>
        </form>
    </div></div>
</div>
@endif
