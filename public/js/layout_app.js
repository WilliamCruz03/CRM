// Reintentar lecturas antes de que los interceptores de sesión procesen la respuesta.
(function () {
    try { sessionStorage.removeItem('crm_solicitud_reintentos'); } catch {}
    const fetchNativo = window.fetch.bind(window);
    window.fetch = async function (entrada, opciones = {}) {
        const esRequest = entrada instanceof Request;
        const metodo = String(opciones.method || (esRequest ? entrada.method : 'GET')).toUpperCase();
        const destino = new URL(esRequest ? entrada.url : entrada, window.location.href);
        if (!['GET', 'HEAD'].includes(metodo) || destino.origin !== window.location.origin) {
            return fetchNativo(entrada, opciones);
        }
        const signal = opciones.signal || (esRequest ? entrada.signal : null);
        for (let intento = 0; intento <= 2; intento++) {
            try {
                const respuesta = await fetchNativo(entrada, opciones);
                if (intento === 2 || ![500, 502, 503, 504].includes(respuesta.status) || signal?.aborted) return respuesta;
                // Libera la respuesta descartada antes de repetir la lectura.
                try { await respuesta.body?.cancel(); } catch {}
            } catch (error) {
                if (intento === 2 || signal?.aborted || !(error instanceof TypeError)) throw error;
            }
            await new Promise(resolve => setTimeout(resolve, 800 * (intento + 1)));
            if (signal?.aborted) throw signal.reason || new DOMException('Solicitud cancelada', 'AbortError');
        }
    };
})();

// Sidebar collapse toggle (soporta menús anidados)
document.querySelectorAll(".nav-collapse-toggle").forEach((toggle) => {
    toggle.addEventListener("click", function (e) {
        e.stopPropagation(); // Evitar que el click suba al padre

        const targetId = this.getAttribute("data-target");
        const submenu = document.getElementById(targetId);
        const icon = this.querySelector(".collapse-icon");

        // Solo cerrar otros menús del MISMO nivel (opcional, para mejor UX)
        // Pero NO cerrar los padres

        // Toggle del menú actual
        if (!submenu) return;
        const abierto = submenu.classList.toggle("show");
        this.classList.toggle("is-open", abierto);
        icon?.classList.toggle("rotated", abierto);
    });
});

// Control del sidebar: colapsable en desktop, drawer en móvil
(function () {
    const mainSidebar = document.getElementById("mainSidebar");
    const sidebarToggleBtn = document.getElementById("sidebarToggleBtn");
    const sidebarCloseBtn = document.getElementById("sidebarCloseBtn");
    const sidebarBackdrop = document.getElementById("sidebarBackdrop");
    const desktopBreakpoint = 992;
    const STORAGE_KEY = "crm_sidebar_collapsed";

    function isDesktop() {
        return window.innerWidth >= desktopBreakpoint;
    }

    // --- Desktop: colapsar/expandir ---
    function applyCollapsedState(collapsed) {
        if (!mainSidebar) return;
        if (collapsed) {
            mainSidebar.classList.add("collapsed");
        } else {
            mainSidebar.classList.remove("collapsed");
        }
    }

    function toggleCollapsed() {
        if (!mainSidebar) return;
        mainSidebar.classList.toggle("collapsed");
    }

    // Al cargar, el sidebar SIEMPRE inicia expandido (se ignora la preferencia guardada)
    if (isDesktop()) {
        applyCollapsedState(false);
    }

    // --- Móvil: drawer off-canvas ---
    function openMobileSidebar() {
        if (mainSidebar) mainSidebar.classList.add("show");
        if (sidebarBackdrop) sidebarBackdrop.classList.add("show");
        document.body.classList.add("sidebar-open");
    }

    function closeMobileSidebar() {
        if (mainSidebar) mainSidebar.classList.remove("show");
        if (sidebarBackdrop) sidebarBackdrop.classList.remove("show");
        document.body.classList.remove("sidebar-open");
    }

    // --- Click en botón de toggle ---
    if (sidebarToggleBtn) {
        sidebarToggleBtn.addEventListener("click", function (e) {
            e.preventDefault();
            e.stopPropagation();
            if (isDesktop()) {
                toggleCollapsed();
            } else {
                openMobileSidebar();
            }
        });
    }

    if (sidebarCloseBtn) {
        sidebarCloseBtn.addEventListener("click", function (e) {
            e.preventDefault();
            closeMobileSidebar();
        });
    }

    if (sidebarBackdrop) {
        sidebarBackdrop.addEventListener("click", function (e) {
            e.preventDefault();
            closeMobileSidebar();
        });
    }

    mainSidebar?.addEventListener("click", function (e) {
        if (!isDesktop() && e.target.closest("a.nav-link")) {
            closeMobileSidebar();
        }
    });

    document.addEventListener("keydown", function (e) {
        if (
            e.key === "Escape" &&
            mainSidebar &&
            mainSidebar.classList.contains("show")
        ) {
            closeMobileSidebar();
        }
    });

    // Si el usuario cambia de tamaño de ventana, limpiar el estado móvil
    let resizeTimeout = null;
    window.addEventListener("resize", function () {
        if (resizeTimeout) clearTimeout(resizeTimeout);
        resizeTimeout = setTimeout(function () {
            if (isDesktop()) {
                closeMobileSidebar();
                // El sidebar mantiene su estado actual al redimensionar
            } else {
                if (mainSidebar) mainSidebar.classList.remove("collapsed");
                closeMobileSidebar();
            }
        }, 150);
    });
})();

// Toasts compartidos: temporizador pausado al leer y agrupación de avisos recientes.
(() => {
    const grupos = new WeakMap();
    let secuencia = 0;
    const estilos = {
        success: {titulo: 'Operación completada', icono: 'bi-check-circle', duracion: 3500},
        info: {titulo: 'Información', icono: 'bi-info-circle', duracion: 5000},
        warning: {titulo: 'Revisa la información', icono: 'bi-exclamation-circle', duracion: 7000},
        danger: {titulo: 'No se pudo completar', icono: 'bi-exclamation-circle', duracion: 8000},
    };

    window.mostrarToast = function (mensaje, tipo = 'success', confirmacion = null) {
        if (typeof bootstrap === 'undefined' || !bootstrap.Toast) {
            console.log(`[${tipo}] ${mensaje}`);
            return;
        }
        const destino = confirmacion?.contenedor ?? document.body;
        let contenedor = destino.querySelector(':scope > .toast-container-center');
        if (!contenedor) {
            contenedor = document.createElement('div');
            contenedor.className = 'toast-container-center';
            destino.appendChild(contenedor);
        }
        if (!grupos.has(contenedor)) grupos.set(contenedor, new Map());
        const registros = grupos.get(contenedor);
        const variante = Object.hasOwn(estilos, tipo) ? tipo : 'danger';
        const config = estilos[variante];
        const texto = String(mensaje ?? '');
        const clave = JSON.stringify([variante, texto]);
        const ahora = performance.now();
        const anterior = registros.get(clave);
        if (!confirmacion && anterior && !anterior.cerrando && ahora - anterior.ultimoAviso <= 6000) {
            anterior.repetir(ahora);
            return;
        }

        const elemento = document.createElement('div');
        elemento.id = 'crm-toast-' + (++secuencia);
        elemento.className = 'toast fade crm-toast crm-toast-' + variante;
        elemento.setAttribute('role', variante === 'danger' || variante === 'warning' ? 'alert' : 'status');
        elemento.setAttribute('aria-atomic', 'true');
        // Conservar el formato HTML que ya admiten las llamadas existentes.
        elemento.innerHTML = `
            <div class="toast-header">
                <span class="crm-toast-icono"><i class="bi ${config.icono}" aria-hidden="true"></i></span>
                <strong class="me-auto">${confirmacion ? 'Confirmar acción' : config.titulo}</strong>
                <span class="crm-toast-repeticiones" hidden></span>
                <button type="button" class="btn-close" data-bs-dismiss="toast" title="Cerrar"></button>
            </div>
            <div class="toast-body">
                <div class="crm-toast-mensaje">${texto}</div>
                ${confirmacion
                    ? '<div class="crm-toast-acciones"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="toast">Cancelar</button><button type="button" class="btn btn-sm btn-warning" data-confirmar-toast>Confirmar</button></div>'
                    : '<div class="progress"><div class="progress-bar"></div></div>'}
            </div>`;
        contenedor.appendChild(elemento);
        const barra = elemento.querySelector('.progress-bar');
        const contador = elemento.querySelector('.crm-toast-repeticiones');
        const longitud = elemento.querySelector('.crm-toast-mensaje').textContent.length;
        const duracion = Math.min(15000, config.duracion + Math.ceil(Math.max(0, longitud - 120) / 80) * 1000);
        // Bootstrap conserva la presentación y los cierres; un solo temporizador controla barra y pausa.
        const toast = new bootstrap.Toast(elemento, {animation: true, autohide: false});
        const pausas = new Set();
        let restante = duracion;
        let inicio = 0;
        let temporizador = null;
        let mostrado = false;
        let repeticiones = 1;
        const registro = {cerrando: false, ultimoAviso: ahora, repetir};
        if (!confirmacion) registros.set(clave, registro);

        function dibujarTiempo() {
            if (!barra) return;
            barra.style.transition = 'none';
            barra.style.transform = 'scaleX(' + Math.max(0, restante / duracion) + ')';
        }
        function pausar(motivo) {
            pausas.add(motivo);
            if (temporizador !== null) {
                clearTimeout(temporizador);
                temporizador = null;
                restante = Math.max(0, restante - (performance.now() - inicio));
            }
            dibujarTiempo();
        }
        function iniciarTiempo() {
            if (confirmacion || !mostrado || registro.cerrando || pausas.size || temporizador !== null) return;
            dibujarTiempo();
            if (barra) {
                // Aplicar el punto de partida antes de animar únicamente el tiempo restante.
                void barra.offsetWidth;
                barra.style.transition = 'transform ' + restante + 'ms linear';
                barra.style.transform = 'scaleX(0)';
            }
            inicio = performance.now();
            temporizador = setTimeout(() => { temporizador = null; toast.hide(); }, restante);
        }
        function reanudar(motivo) { pausas.delete(motivo); iniciarTiempo(); }
        function repetir(instante) {
            pausar('repetido');
            registro.ultimoAviso = instante;
            contador.hidden = false;
            contador.textContent = '×' + (++repeticiones);
            contador.title = 'Este mensaje se ha repetido ' + repeticiones + ' veces.';
            restante = duracion;
            dibujarTiempo();
            reanudar('repetido');
        }

        elemento.addEventListener('mouseenter', () => pausar('puntero'));
        elemento.addEventListener('mouseleave', () => reanudar('puntero'));
        elemento.addEventListener('focusin', () => pausar('foco'));
        elemento.addEventListener('focusout', evento => {
            if (!elemento.contains(evento.relatedTarget)) reanudar('foco');
        });
        elemento.addEventListener('shown.bs.toast', () => {
            mostrado = true;
            if (elemento.matches(':hover')) pausas.add('puntero');
            if (elemento.contains(document.activeElement)) pausas.add('foco');
            iniciarTiempo();
        }, {once: true});
        elemento.addEventListener('hide.bs.toast', () => {
            registro.cerrando = true;
            if (temporizador !== null) clearTimeout(temporizador);
            temporizador = null;
        }, {once: true});
        elemento.addEventListener('hidden.bs.toast', () => {
            if (registros.get(clave) === registro) registros.delete(clave);
            toast.dispose();
            elemento.remove();
            if (!contenedor.childElementCount) contenedor.remove();
            confirmacion?.cerrar();
        }, {once: true});
        if (confirmacion) {
            elemento.querySelector('[data-confirmar-toast]').addEventListener('click', () => {
                toast.hide();
                confirmacion.aceptar();
            }, {once: true});
        }
        toast.show();
        if (confirmacion) elemento.querySelector('.crm-toast-acciones [data-bs-dismiss]').focus();
    };
})();
// Fin de toasts compartidos

// ============================================
// VALIDACIONES GLOBALES EN TIEMPO REAL
// ============================================

// Filtros compartidos de teclado y contenido (incluye pegado y autocompletado).
(() => {
    const filtros = {
        soloLetras: {
            caracter: /^[\p{L}\p{M}\s*.]$/u,
            invalidos: /[^\p{L}\p{M}\s*.]/gu,
            mensaje: 'Solo se permiten letras, *, . y espacios',
        },
        soloNumeros: {
            caracter: /^[0-9+\-\s*.]$/,
            invalidos: /[^0-9+\-\s*.]/g,
            mensaje: 'Solo se permiten números, +, -, *, . y espacios',
        },
    };

    function limpiar(campo, filtro) {
        if (!campo || typeof campo.value !== 'string') return;
        const original = campo.value;
        const limpio = original.replace(filtro.invalidos, '');
        if (original === limpio) return;
        const inicio = campo.selectionStart;
        const fin = campo.selectionEnd;
        const direccion = campo.selectionDirection;
        campo.value = limpio;
        if (typeof inicio === 'number' && typeof fin === 'number') {
            campo.setSelectionRange(
                original.slice(0, inicio).replace(filtro.invalidos, '').length,
                original.slice(0, fin).replace(filtro.invalidos, '').length,
                direccion,
            );
        }
        window.mostrarToast?.(filtro.mensaje, 'warning');
    }

    for (const [nombre, filtro] of Object.entries(filtros)) {
        window[nombre] = evento => {
            if (evento.isComposing || evento.keyCode === 229) return true;
            if (['input', 'change', 'compositionend'].includes(evento.type)) {
                limpiar(evento.target, filtro);
                return true;
            }
            // Copiar, pegar, cortar, seleccionar todo y deshacer conservan su función.
            // Las teclas de navegación no representan caracteres que insertar.
            if (evento.ctrlKey || evento.metaKey || !evento.key || evento.key.length !== 1) return true;
            if (filtro.caracter.test(evento.key)) return true;
            evento.preventDefault();
            window.mostrarToast?.(filtro.mensaje, 'warning');
            return false;
        };
    }

    function filtrarContenido(evento) {
        const campo = evento.target;
        if (evento.isComposing || !campo?.matches?.('input, textarea')) return;
        const manejadores = ['onkeydown', 'onkeypress', 'oninput', 'onbeforeinput', 'onpaste']
            .map(atributo => campo.getAttribute(atributo) || '').join(' ');
        const nombre = Object.keys(filtros).find(nombre => manejadores.includes(nombre));
        if (nombre) limpiar(campo, filtros[nombre]);
    }
    // Delegación: también cubre campos de modales y parciales agregados por AJAX.
    // Captura: los oninput existentes (p. ej. mayúsculas) reciben el valor limpio.
    document.addEventListener('input', filtrarContenido, true);
    document.addEventListener('change', filtrarContenido, true);
    document.addEventListener('compositionend', filtrarContenido, true);
})();
// Fin de filtros compartidos de caracteres.

// Convertir a mayúsculas mientras se escribe
window.aMayusculas = function (e) {
    const inicio = e.target.selectionStart;
    const fin = e.target.selectionEnd;

    e.target.value = e.target.value.toUpperCase();

    // Restaurar la posición del cursor
    e.target.setSelectionRange(inicio, fin);
};

/**
 * Muestra un spinner de carga dentro de un contenedor de tabla.
 * @param {string} selectorContenedor - Selector CSS del tbody donde se muestra el spinner
 * @param {string} mensaje - Texto opcional a mostrar
 * @param {number} colspan - Cantidad de columnas a cubrir
 */
window.mostrarSpinnerTabla = function (
    selectorContenedor,
    mensaje = "Buscando...",
    colspan = 10,
) {
    const contenedor = document.querySelector(selectorContenedor);
    if (!contenedor) return;

    contenedor.innerHTML = `
        <tr>
            <td colspan="${colspan}" class="text-center py-5">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">${mensaje}</span>
                </div>
                <p class="mt-2 text-muted">${mensaje}</p>
            </td>
        </tr>
    `;
};

// Actualizar fecha y hora del sidebar en tiempo real
function actualizarHoraSidebar() {
    const ahora = new Date();

    // Formatear fecha: "DIA SEMANA, NUMERO DIA, MES Y AÑO"
    const opcionesFecha = {
        weekday: "long",
        year: "numeric",
        month: "long",
        day: "numeric",
    };
    const fechaFormateada = ahora.toLocaleDateString("es-MX", opcionesFecha);
    // Capitalizar primera letra
    const fechaCapitalizada =
        fechaFormateada.charAt(0).toUpperCase() + fechaFormateada.slice(1);

    // Formatear hora: "HORA, MINUTOS, SEGUNDOS"
    // Comentado porque el div de la hora está oculto
    // const horaFormateada = ahora.toLocaleTimeString('es-MX', {
    //     hour: '2-digit',
    //     minute: '2-digit',
    //     second: '2-digit',
    //     hour12: false
    // });

    const fechaElement = document.getElementById("sidebarFecha");
    // const horaElement = document.getElementById('sidebarHora');

    if (fechaElement) fechaElement.textContent = fechaCapitalizada;
    //if (horaElement) horaElement.textContent = horaFormateada;
}

// Actualizar cada segundo
document.addEventListener("DOMContentLoaded", function () {
    actualizarHoraSidebar();
    setInterval(actualizarHoraSidebar, 1000);
});

// ============================================
// SELECTOR DE RESULTADOS POR PÁGINA - GLOBAL
// ============================================

// Atajo reutilizable: solo los buscadores principales marcados con esta clase.
(() => {
    document.addEventListener('keydown', evento => {
        if (!['/', 'Escape'].includes(evento.key) || evento.ctrlKey || evento.metaKey || evento.altKey
            || evento.isComposing || evento.repeat || evento.defaultPrevented) return;

        const destino = evento.target;
        const activo = document.activeElement;
        if (document.querySelector('.modal.show, .modal.showing, dialog[open]')) return;
        if (evento.key === 'Escape') {
            if (activo?.matches?.('.crm-buscador-atajo input') && !activo.matches(':disabled') && !activo.readOnly) {
                evento.preventDefault();
                if (activo.value.length) {
                    activo.value = '';
                    // Reutilizar la búsqueda y la limpieza de cada módulo:
                    // también llega a listeners delegados de parciales AJAX.
                    activo.dispatchEvent(new Event('input', {bubbles: true}));
                } else {
                    activo.blur();
                }
            }
            return;
        }
        const estaEditando = elemento => elemento?.isContentEditable
            || elemento?.closest?.('input, textarea, select, [role="textbox"]');
        if (estaEditando(destino) || estaEditando(activo)) return;

        const buscador = [...document.querySelectorAll('.crm-buscador-atajo input')].find(input =>
            ['text', 'search'].includes(input.type) && !input.matches(':disabled') && !input.readOnly
            && !input.closest('[inert]') && input.getClientRects().length
            && !['hidden', 'collapse'].includes(getComputedStyle(input).visibility));
        if (!buscador) return;

        evento.preventDefault();
        buscador.focus();
        buscador.setSelectionRange(buscador.value.length, buscador.value.length);
    });
})();
// Fin del atajo reutilizable de buscadores.

// Valor actual de per_page (compartido entre vistas)
window.perPageActual = 15;

window.inicializarSelectorPerPage = function (
    selectId,
    callbackRefrescar = null,
) {
    const perPageSelect = document.getElementById(selectId);
    if (!perPageSelect) return;

    window.perPageActual = parseInt(perPageSelect.value, 10) || 15;

    // onchange reemplaza el handler anterior (no duplica)
    perPageSelect.onchange = function () {
        const perPage = parseInt(this.value, 10) || 15;
        window.perPageActual = perPage;

        const urlObj = new URL(window.location.href);
        urlObj.searchParams.set("per_page", perPage);
        urlObj.searchParams.delete("page");

        if (typeof callbackRefrescar === "function") {
            window.history.replaceState({}, "", urlObj);
            callbackRefrescar();
            return;
        }

        window.location.href = urlObj.toString();
    };
};
