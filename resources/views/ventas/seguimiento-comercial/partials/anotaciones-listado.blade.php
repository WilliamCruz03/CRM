<div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
        <thead class="table-light"><tr><th>#</th><th>Anotación</th><th>Colaborador</th><th>Sucursal</th><th>Fecha y hora</th></tr></thead>
        <tbody>
            @forelse($anotacionesContacto ?? [] as $anotacionContacto)
            <tr>
                <td>{{ $anotacionesContacto->firstItem() + $loop->index }}</td>
                <td class="contacto-texto contacto-historial-nota">{{ $anotacionContacto->anotacion }}</td>
                <td>{{ $anotacionContacto->operador }}</td>
                <td>{{ $anotacionContacto->sucursal }}</td>
                <td class="text-nowrap">{{ \Carbon\Carbon::parse($anotacionContacto->created_at)->format('d/m/Y H:i') }}</td>
            </tr>
            @empty
            <tr><td colspan="5" class="text-center text-muted py-4">No hay anotaciones registradas para este cliente.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@if($anotacionesContacto && $anotacionesContacto->hasPages())
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
    <div class="text-muted small">Mostrando <strong>{{ $anotacionesContacto->firstItem() }}</strong> hasta <strong>{{ $anotacionesContacto->lastItem() }}</strong> de <strong>{{ $anotacionesContacto->total() }}</strong> anotaciones</div>
    {{ $anotacionesContacto->links('pagination.bootstrap-5') }}
</div>
@endif
