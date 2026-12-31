// Ordenamiento optativo de listados: agrupar clics y serializar las lecturas existentes.
(() => {
    'use strict';
    const registros = new WeakMap();

    async function ejecutar(estado) {
        estado.temporizador = null;
        if (estado.consultando || !estado.pendiente) return;
        const elegido = estado.pendiente;
        estado.pendiente = null;
        estado.consultando = true;
        window.history.replaceState(null, '', elegido.url);
        try {
            await estado.refrescar();
        } catch {
            window.crmGuardado?.consultaFallida(estado.contenedor, estado.refrescar);
        } finally {
            estado.consultando = false;
            if (estado.pendiente && estado.temporizador === null) ejecutar(estado);
        }
    }

    window.crmOrdenListado = {
        registrar(id, refrescar) {
            const contenedor = document.getElementById(id);
            if (!contenedor || registros.has(contenedor)) return;
            contenedor.setAttribute('data-listado-ordenable', '');
            registros.set(contenedor, {contenedor, refrescar, consultando: false, pendiente: null, ultimo: null, temporizador: null});
        },
    };

    document.addEventListener('click', evento => {
        if (evento.defaultPrevented || evento.button > 0 || evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.altKey) return;
        const enlace = evento.target.closest?.('[data-orden-listado]');
        const contenedor = enlace?.closest('[data-listado-ordenable]');
        const estado = contenedor && registros.get(contenedor);
        if (!estado) return;
        evento.preventDefault();
        const clave = enlace.dataset.ordenListado;
        const direccion = estado.ultimo?.clave === clave
            ? (estado.ultimo.direccion === 'asc' ? 'desc' : 'asc')
            : new URL(enlace.href, window.location.href).searchParams.get('direccion');
        const url = new URL(window.location.href);
        url.searchParams.set('orden', clave);
        url.searchParams.set('direccion', direccion === 'desc' ? 'desc' : 'asc');
        url.searchParams.delete('page');
        estado.ultimo = {clave, direccion: url.searchParams.get('direccion')};
        estado.pendiente = {url};
        clearTimeout(estado.temporizador);
        estado.temporizador = setTimeout(() => ejecutar(estado), 250);
    });
})();
