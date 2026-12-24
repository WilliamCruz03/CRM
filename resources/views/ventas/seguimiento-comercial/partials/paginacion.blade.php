@if($resultados->total() > 0)
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 paginacion-bloque">
    <div class="text-muted small">Mostrando <strong>{{ $resultados->firstItem() ?? 0 }}</strong> hasta <strong>{{ $resultados->lastItem() ?? 0 }}</strong> de <strong>{{ $resultados->total() }}</strong> resultados</div>
    <div class="d-flex flex-wrap align-items-center gap-3">
        <div class="d-flex align-items-center gap-2">
            <label for="seguimientoPerPage" class="text-muted small mb-0">Mostrar</label>
            <select id="seguimientoPerPage" class="form-select form-select-sm w-auto">
                @foreach([5, 10, 15, 20, 50] as $opcion)
                <option value="{{ $opcion }}" @selected($resultados->perPage() === $opcion)>{{ $opcion }}</option>
                @endforeach
            </select>
            <span class="text-muted small">por página</span>
        </div>
        {{ $resultados->links('pagination.bootstrap-5') }}
    </div>
</div>
@endif
