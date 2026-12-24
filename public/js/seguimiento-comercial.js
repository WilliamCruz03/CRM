(() => {
    'use strict';
    const modulo = document.querySelector('[data-seguimiento-comercial]');
    if (!modulo) return;
    const resultados = modulo.querySelector('[data-resultados]');
    const cargando = modulo.querySelector('[data-cargando]');
    const error = modulo.querySelector('[data-error-consulta]');
    const buscador = modulo.querySelector('[name="q"]');
    const limpiar = modulo.querySelector('[data-limpiar-busqueda]');
    let solicitud;
    let pendiente = location.href;
    let debounce;

    function inicializarPaginacion() {
        window.inicializarSelectorPerPage?.('seguimientoPerPage', () => cargar(location.href));
    }

    async function cargar(destino, actualizarUrl = true) {
        solicitud?.abort();
        const actual = new AbortController();
        solicitud = actual;
        const timeout = setTimeout(() => actual.abort('timeout'), 30000);
        pendiente = destino;
        cargando.hidden = false;
        error.hidden = true;
        resultados.setAttribute('aria-busy', 'true');
        try {
            const respuesta = await fetch(destino, {
                headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
                credentials: 'same-origin', signal: actual.signal,
            });
            if (respuesta.status === 401 || respuesta.status === 419 || respuesta.redirected) {
                throw new Error('Tu sesión ha expirado. Vuelve a iniciar sesión para continuar.');
            }
            if (!respuesta.ok || !respuesta.headers.get('content-type')?.includes('application/json')) {
                throw new Error('No se pudo consultar la información. Intenta nuevamente.');
            }
            const datos = await respuesta.json();
            if (typeof datos.html !== 'string') throw new Error('La respuesta recibida no es válida. Intenta nuevamente.');
            if (solicitud !== actual || actual.signal.aborted) return;
            // HTML de parciales Blade: los datos se escapan en el servidor con {{ }}.
            resultados.innerHTML = datos.html;
            if (actualizarUrl) history.replaceState({}, '', destino);
            inicializarPaginacion();
        } catch (fallo) {
            if (solicitud !== actual || (actual.signal.aborted && actual.signal.reason !== 'timeout')) return;
            const mensaje = actual.signal.reason === 'timeout'
                ? 'La consulta tardó demasiado. Puedes reintentar.'
                : fallo instanceof TypeError || fallo instanceof SyntaxError
                    ? 'No se pudo conectar con el servidor o la respuesta no es válida. Puedes reintentar.'
                    : fallo.message || 'No se pudo consultar la información. Puedes reintentar.';
            error.querySelector('[data-error-mensaje]').textContent = mensaje;
            error.hidden = false;
            window.mostrarToast?.(mensaje, 'warning');
        } finally {
            clearTimeout(timeout);
            if (solicitud === actual) {
                cargando.hidden = true;
                resultados.removeAttribute('aria-busy');
            }
        }
    }

    function buscar() {
        const termino = buscador.value.trim();
        limpiar.hidden = buscador.value.length === 0;
        clearTimeout(debounce);
        // Invalidar una búsqueda anterior incluso mientras corre el debounce.
        solicitud?.abort();
        if (termino.length > 0 && termino.length < 3) return;
        debounce = setTimeout(() => {
            const url = new URL(location.href);
            if (termino) url.searchParams.set('q', termino);
            else url.searchParams.delete('q');
            url.searchParams.delete('page');
            cargar(url.href);
        }, 300);
    }

    buscador?.addEventListener('input', buscar);
    modulo.querySelector('[data-busqueda-clientes]')?.addEventListener('submit', evento => {
        evento.preventDefault();
        buscar();
    });
    limpiar?.addEventListener('click', () => {
        buscador.value = '';
        buscar();
        buscador.focus();
    });
    resultados.addEventListener('click', evento => {
        const enlace = evento.target.closest('.pagination a, [data-orden-compras], [data-orden-clientes]');
        if (!enlace || evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.altKey) return;
        evento.preventDefault();
        cargar(enlace.href);
    });
    modulo.querySelector('[data-reintentar]').addEventListener('click', () => cargar(pendiente));
    inicializarPaginacion();
})();
