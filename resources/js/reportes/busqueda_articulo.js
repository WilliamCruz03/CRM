(function () {
    'use strict';

    // =================================================================
    // Helpers compartidos
    // =================================================================

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function formatearFechaLocal(valor) {
        if (!valor) return '—';

        // Caso 1: "YYYY-MM-DD" (sin hora) → usar directo.
        if (typeof valor === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(valor)) {
            const [anio, mes, dia] = valor.split('-');
            return `${dia}/${mes}/${anio}`;
        }

        // Caso 2: ISO con timezone ("2026-09-09T00:00:00.000000Z") → extraer solo la fecha.
        if (typeof valor === 'string' && /^\d{4}-\d{2}-\d{2}T/.test(valor)) {
            const [fecha] = valor.split('T');
            const [anio, mes, dia] = fecha.split('-');
            return `${dia}/${mes}/${anio}`;
        }

        // Caso 3: fallback (Date object, timestamp, otros formatos).
        const d = new Date(valor);
        if (isNaN(d.getTime())) return valor;
        const dia = String(d.getDate()).padStart(2, '0');
        const mes = String(d.getMonth() + 1).padStart(2, '0');
        const anio = d.getFullYear();
        return `${dia}/${mes}/${anio}`;
    }

    function formatearMonto(valor) {
        const n = Number(valor);
        if (!isFinite(n)) return '—';
        return '$' + n.toLocaleString('es-MX', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });
    }

    function formatearFrecuencia(valor) {
        const n = Number(valor);
        if (!isFinite(n) || n <= 0) return '—';
        return n.toFixed(2) + ' días';
    }

    function detectarMensajeError(err) {
        const msg = String(err && err.message ? err.message : err || '');
        if (/SQLSTATE/i.test(msg) || /Invalid object name/i.test(msg) || /Invalid column/i.test(msg)) {
            return 'Error de base de datos. Verifique la conexión o contacte al administrador.';
        }
        if (/Connection refused|ECONNREFUSED/i.test(msg)) {
            return 'No se pudo conectar con el servidor. Intente nuevamente.';
        }
        return msg || 'Ocurrió un error inesperado.';
    }

    function mostrarErrorGenerico(contId, spanId, mensaje) {
        const cont = document.getElementById(contId);
        const span = document.getElementById(spanId);
        if (!cont || !span) return;
        span.textContent = mensaje;
        cont.classList.remove('d-none');
        if (typeof window.mostrarToast === 'function') {
            window.mostrarToast(mensaje, 'danger');
        }
    }

    function alcanceSucursal() {
        const sucursal = document.getElementById('sucursalReporteArticulo');
        return sucursal
            ? {sucursal_reporte: sucursal.value, todas_sucursales: '1'}
            : {todas_sucursales: document.getElementById('todasSucursalesArticulo')?.checked ? '1' : '0'};
    }

    async function fetchJson(url, signal) {
        const scopeUrl = new URL(url, window.location.href);
        Object.entries(alcanceSucursal()).forEach(([clave, valor]) => scopeUrl.searchParams.set(clave, valor));
        const res = await fetch(scopeUrl.href, {
            signal,
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            redirect: 'follow',
        });

        // Detectar redirect a login (o a cualquier página HTML).
        const contentType = res.headers.get('content-type') || '';
        const esJson = contentType.includes('application/json');

        if (!esJson) {
            const texto = await res.text();
            // Heurística: si el HTML contiene la pantalla de login, avisamos.
            if (/Iniciar Sesi[oó]n|name=["']password["']|id=["']login/i.test(texto)) {
                throw new Error('Tu sesión expiró. Recargá la página e iniciá sesión nuevamente.');
            }
            throw new Error('Respuesta no JSON: ' + texto.slice(0, 200));
        }

        const json = await res.json();
        if (!res.ok) {
            if (json && json.errors) {
                const first = Object.values(json.errors)[0];
                throw new Error(Array.isArray(first) ? first[0] : String(first));
            }
            throw new Error(json.message || `HTTP ${res.status}`);
        }
        return json;
    }

    // =================================================================
    // TAB 1 — Búsqueda por Artículo
    // =================================================================

    function initTab1() {
        const RUTAS = {
            data:    window.REPORTE_BUSQUEDA_ARTICULO_DATA_URL,
            tickets: window.REPORTE_BUSQUEDA_ARTICULO_TICKETS_URL || '',
            export: window.REPORTE_BUSQUEDA_ARTICULO_EXPORT_URL || '',
        };

        const PER_PAGE_DEFAULT = 15;
        const SORT_BY_DEFAULT = 'ultima_compra_desc';

        const state = {
            ean: '',
            fecha_inicio: '',
            fecha_fin: '',
            per_page: PER_PAGE_DEFAULT,
            sort_by: SORT_BY_DEFAULT,
            sortKey: 'ultima_compra',
            sortDir: 'desc',
            clienteSeleccionado: null,
            ultimaData: null,
        };

        function normalizarEanEnInput() {
            const input = document.getElementById('inputEan');
            if (!input) return;
            const valor = (input.value || '').trim();
            if (/^\d+$/.test(valor) && valor.length < 13) {
                input.value = valor.padStart(13, '0');
            } else {
                input.value = valor;
            }
        }

        function renderEncabezado(articulo) {
            const cont = document.getElementById('articuloHeader');
            const eanEl = document.getElementById('articuloEan');
            const descEl = document.getElementById('articuloDescripcion');
            if (!cont || !eanEl || !descEl) return;
            eanEl.textContent = articulo.ean || '—';
            descEl.textContent = articulo.descripcion || '—';
            cont.classList.remove('d-none');
        }

        function renderTablaClientes(clientes) {
            const tbody = document.getElementById('tablaClientesBody');
            const wrapper = document.getElementById('tablaWrapper');
            if (!tbody || !wrapper) return;

            if (!clientes || clientes.length === 0) {
                tbody.innerHTML = `<tr><td colspan="8" class="text-center text-muted py-4">Sin resultados para el período seleccionado.</td></tr>`;
                wrapper.classList.remove('d-none');
                return;
            }

            tbody.innerHTML = clientes.map((c) => {
                const nombre = c.nombre_cliente || 'CLIENTE NO IDENTIFICADO';
                const telefono = c.telefono || '—';
                const sucursal = c.sucursal || '—';
                const isSelected = state.clienteSeleccionado === c.id_Cliente;
                const selectedClass = isSelected ? 'table-primary' : '';
                return `
                    <tr class="fila-cliente ${selectedClass}"
                        data-cliente-id="${escapeHtml(c.cliente_consulta || c.id_Cliente || '')}"
                        data-cliente-tarjeta="${escapeHtml(c.idtarjetaclientefrecuente || '')}"
                        data-cliente-nombre="${escapeHtml(nombre)}"
                        data-sucursal-id="${c.id_sucursal || ''}"
                        data-sucursal-nombre="${escapeHtml(c.sucursal || '')}"
                        role="button">
                        <td>${escapeHtml(nombre)}</td>
                        <td>${escapeHtml(telefono)}</td>
                        <td>${escapeHtml(sucursal)}</td>
                        <td class="text-end">${escapeHtml(c.compras)}</td>
                        <td class="text-end">${escapeHtml(formatearFrecuencia(c.frecuencia))}</td>
                        <td>${escapeHtml(formatearFechaLocal(c.primera_compra))}</td>
                        <td>${escapeHtml(formatearFechaLocal(c.ultima_compra))}</td>
                        <td class="text-end">${escapeHtml(formatearMonto(c.monto_total))}</td>
                    </tr>`;
            }).join('');

            wrapper.classList.remove('d-none');

            // Re-adjuntar listeners.
            tbody.querySelectorAll('.fila-cliente').forEach((tr) => {
                tr.addEventListener('click', () => {
                    const id = tr.getAttribute('data-cliente-id');
                    const tarjeta = tr.getAttribute('data-cliente-tarjeta');
                    const nombre = tr.getAttribute('data-cliente-nombre') || '—';
                    const sucursalId = tr.getAttribute('data-sucursal-id') || '';
                    const sucursalNombre = tr.getAttribute('data-sucursal-nombre') || '';

                    // Preferir id_Cliente, fallback a idtarjetaclientefrecuente.
                    const clienteId = id || tarjeta;
                    if (!clienteId) return;

                    seleccionarCliente(clienteId, nombre, sucursalId, sucursalNombre);
                });
            });
        }

        function renderPaginacion(paginacion) {
            const container = document.getElementById('paginacionContainer');
            const resumen = document.getElementById('resumenMostrando');

            if (container) {
                // Construir paginación con "prev" y "next" basados en has_more.
                const page = paginacion?.current_page || 1;
                const hasMore = paginacion?.has_more || false;
                const perPage = paginacion?.per_page || 15;

                let html = '<nav aria-label="Paginación"><ul class="pagination mb-0">';
                html += `<li class="page-item ${page === 1 ? 'disabled' : ''}">
                    <a class="page-link" href="#" data-page="${page - 1}">
                        <i class="bi bi-chevron-left"></i>
                    </a>
                </li>`;
                html += `<li class="page-item active"><span class="page-link">${page}</span></li>`;
                html += `<li class="page-item ${!hasMore ? 'disabled' : ''}">
                    <a class="page-link" href="#" data-page="${page + 1}">
                        <i class="bi bi-chevron-right"></i>
                    </a>
                </li>`;
                html += '</ul></nav>';

                container.innerHTML = html;

                container.querySelectorAll('a[data-page]').forEach((a) => {
                    a.addEventListener('click', (ev) => {
                        ev.preventDefault();
                        const newPage = Number(a.getAttribute('data-page'));
                        if (newPage >= 1) cargarData(newPage);
                    });
                });
            }

            if (resumen) {
                const page = paginacion?.current_page || 1;
                resumen.textContent = `Página ${page}`;
            }
        }

        function renderModalTickets(nombreCliente, sucursalCliente, tickets, articulo) {
            const nombreEl = document.getElementById('modalTicketsClienteNombre');
            const sucursalEl = document.getElementById('modalTicketsClienteSucursal');
            const bodyEl = document.getElementById('modalTicketsClienteBody');
            const totalEl = document.getElementById('modalTicketsClienteTotal');

            if (!bodyEl) return;

            if (nombreEl) nombreEl.textContent = nombreCliente || '—';
            if (sucursalEl) sucursalEl.textContent = sucursalCliente ? `(${sucursalCliente})` : '';

            const eanBuscado = articulo && articulo.ean ? articulo.ean : state.ean;

            // Aplanar todas las líneas de todos los tickets.
            const lineas = [];
            (tickets || []).forEach((t) => {
                (t.lineas || []).forEach((l) => {
                    lineas.push({
                        ticket: t.F_NUMTICKE,
                        ...l,
                    });
                });
            });

            if (lineas.length === 0) {
                bodyEl.innerHTML = `<tr><td colspan="12" class="text-center text-muted py-3">Sin tickets para este cliente en el período.</td></tr>`;
                if (totalEl) totalEl.textContent = formatearMonto(0);
                return;
            }

            // Ordenar por ticket DESC y luego por código.
            lineas.sort((a, b) => {
                if (String(a.ticket) === String(b.ticket)) {
                    return String(a.codigo || '').localeCompare(String(b.codigo || ''));
                }
                return String(b.ticket).localeCompare(String(a.ticket));
            });

            bodyEl.innerHTML = lineas.map((l) => {
                const esBuscado = String(l.codigo) === String(eanBuscado);
                const destacado = esBuscado ? 'table-warning fw-semibold' : '';
                const pordesc = Number(l.pordesc) > 0 ? Number(l.pordesc).toFixed(2) + '%' : '—';
                const pordesconv = Number(l.pordesconv) > 0 ? Number(l.pordesconv).toFixed(2) + '%' : '—';
                return `
                    <tr class="${destacado}">
                        <td class="small">${escapeHtml(l.ticket || '—')}</td>
                        <td class="small">${escapeHtml(l.sucursal || '—')}</td>
                        <td class="small">${escapeHtml(formatearFechaLocal(l.fecha))}</td>
                        <td class="small text-end">${escapeHtml(l.num_caja || '—')}</td>
                        <td class="small">${escapeHtml(l.codigo || '—')}</td>
                        <td class="small">${escapeHtml(l.descripcion || '—')}</td>
                        <td class="small text-end">${escapeHtml(l.cantidad ?? '—')}</td>
                        <td class="small text-end">${escapeHtml(pordesc)}</td>
                        <td class="small text-end">${escapeHtml(pordesconv)}</td>
                        <td class="small text-end">${escapeHtml(l.num_cajero || '—')}</td>
                        <td class="small">${escapeHtml(l.nom_cajero || '—')}</td>
                        <td class="small text-end">${escapeHtml(formatearMonto(l.monto))}</td>
                    </tr>`;
            }).join('');

            // Total = suma de todos los montos.
            const total = lineas.reduce((acc, l) => acc + (Number(l.monto) || 0), 0);
            if (totalEl) totalEl.textContent = formatearMonto(total);
        }

        function setLoading(loading) {
            const el = document.getElementById('loadingIndicator');
            if (!el) return;
            el.classList.toggle('d-none', !loading);
        }

        function setDetalleLoading(loading) {
            const el = document.getElementById('detalleLoading');
            if (!el) return;
            el.classList.toggle('d-none', !loading);
        }

        function actualizarBotonExport() {
            const btn = document.getElementById('btnExportarTab1');
            if (!btn) return;

            const tieneDatos = state.ultimaData
                && Array.isArray(state.ultimaData.clientes)
                && state.ultimaData.clientes.length > 0;

            if (!tieneDatos) {
                btn.classList.add('d-none');
                return;
            }

            const params = new URLSearchParams({
                ...alcanceSucursal(),
                ean: state.ean,
                fecha_inicio: state.fecha_inicio,
                fecha_fin: state.fecha_fin,
                sort_by: state.sort_by,
            });

            btn.href = `${RUTAS.export}?${params.toString()}`;
            btn.classList.remove('d-none');
        }

        let consultaActual = 0;
        let peticionActual;
        async function cargarData(page) {
        const consulta = ++consultaActual;
        peticionActual?.abort();
        peticionActual = new AbortController();
        const errorCont = document.getElementById('errorContainer');
        if (errorCont) errorCont.classList.add('d-none');

        setLoading(true);
        try {
            const params = new URLSearchParams({
                ...alcanceSucursal(),
                ean: state.ean,
                fecha_inicio: state.fecha_inicio,
                fecha_fin: state.fecha_fin,
                per_page: String(state.per_page),
                sort_by: state.sort_by,
            });
            if (page && page > 1) params.set('page', String(page));

            const json = await fetchJson(`${RUTAS.data}?${params.toString()}`, peticionActual.signal);
            if (consulta !== consultaActual) return;
            if (!json.success) {
                mostrarErrorGenerico('errorContainer', 'errorMessage', json.message || 'No se pudo obtener el reporte.');
                return;
            }


            state.ultimaData = json;
            state.sortKey = 'ultima_compra';
            state.sortDir = 'desc';

            renderEncabezado(json.articulo);
            renderKpis(null);
            if (json.cargar_kpis) {
                fetchJson(window.REPORTE_BUSQUEDA_ARTICULO_KPIS_URL + '?' + params.toString(), peticionActual.signal)
                    .then(indicadores => { if (consulta === consultaActual) renderKpis(indicadores.kpis); })
                    .catch(error => {
                        if (error.name !== 'AbortError' && consulta === consultaActual && window.mostrarToast) {
                            window.mostrarToast('No se pudieron cargar los indicadores. Puedes volver a consultar; el listado sigue disponible.', 'warning');
                        }
                    });
            }
            document.getElementById('placeholderInicial').classList.add('d-none');
            renderTablaClientes(json.clientes);
            renderPaginacion(json.paginacion);
            actualizarIndicadoresOrden();
            actualizarBotonExport();
        } catch (err) {
            if (err.name !== 'AbortError' && consulta === consultaActual) mostrarErrorGenerico('errorContainer', 'errorMessage', detectarMensajeError(err));
        } finally {
            if (consulta === consultaActual) setLoading(false);
        }
        }

        async function cargarTickets(clienteId, sucursalId) {
            if (!state.ultimaData) return;
            setDetalleLoading(true);
            try {
                const params = new URLSearchParams({
                ...alcanceSucursal(),
                    ean: state.ean,
                    fecha_inicio: state.fecha_inicio,
                    fecha_fin: state.fecha_fin,
                });
                if (sucursalId) params.set('id_sucursal', sucursalId);
                const url = RUTAS.tickets.replace('__ID__', String(clienteId)) + '?' + params.toString();
                const json = await fetchJson(url);
                if (!json.success) {
                    mostrarErrorGenerico('errorContainer', 'errorMessage', json.message || 'No se pudo obtener el detalle.');
                    return;
                }
                const nombre = document.getElementById('detalleClienteNombre').textContent || '';
                renderPanelDetalle(nombre, json.tickets, json.articulo);
            } catch (err) {
                mostrarErrorGenerico('errorContainer', 'errorMessage', detectarMensajeError(err));
            } finally {
                setDetalleLoading(false);
            }
        }

        function seleccionarCliente(clienteId, nombre, sucursalId, sucursalNombre) {
            state.clienteSeleccionado = clienteId;

            // Highlight en la fila.
            document.querySelectorAll('.fila-cliente').forEach((tr) => {
                const id = tr.getAttribute('data-cliente-id') || tr.getAttribute('data-cliente-tarjeta');
                tr.classList.toggle('table-primary', id === String(clienteId));
            });

            // Abrir modal + cargar tickets.
            abrirModalTickets(clienteId, nombre, sucursalId, sucursalNombre);
        }

        async function abrirModalTickets(clienteId, nombre, sucursalId, sucursalNombre) {
            const modalEl = document.getElementById('modalTicketsClienteArticulo');
            if (!modalEl || !window.bootstrap) return;

            const bodyEl = document.getElementById('modalTicketsClienteBody');
            const loading = document.getElementById('modalTicketsLoading');
            if (bodyEl) bodyEl.innerHTML = '';
            if (loading) loading.classList.remove('d-none');

            const modal = window.bootstrap.Modal.getOrCreateInstance(modalEl);
            modal.show();

            try {
                const params = new URLSearchParams({
                ...alcanceSucursal(),
                    ean: state.ean,
                    fecha_inicio: state.fecha_inicio,
                    fecha_fin: state.fecha_fin,
                });
                if (sucursalId) params.set('id_sucursal', sucursalId);  // ver nota abajo
                const url = RUTAS.tickets.replace('__ID__', String(clienteId)) + '?' + params.toString();
                const json = await fetchJson(url);

                if (!json.success) {
                    mostrarErrorGenerico('errorContainer', 'errorMessage', json.message || 'No se pudo obtener el detalle.');
                    return;
                }

                renderModalTickets(nombre, sucursalNombre, json.tickets, json.articulo);
            } catch (err) {
                mostrarErrorGenerico('errorContainer', 'errorMessage', detectarMensajeError(err));
            } finally {
                if (loading) loading.classList.add('d-none');
            }
        }

        function renderKpis(kpis) {
            const wrapper = document.getElementById('kpisWrapper');
            if (!wrapper) return;

            if (!kpis) {
                wrapper.classList.add('d-none');
                return;
            }

            // KPI 1: artículo con mayor costo.
            const articuloCaro = kpis.articulo_mayor_costo;
            if (articuloCaro) {
                document.getElementById('kpiArticuloCaro').textContent =
                    `${articuloCaro.ean} — ${articuloCaro.descripcion}`;
                document.getElementById('kpiArticuloCaroCosto').textContent =
                    `Costo: ${formatearMonto(articuloCaro.costo)}`;
            } else {
                document.getElementById('kpiArticuloCaro').textContent = '—';
                document.getElementById('kpiArticuloCaroCosto').textContent = '';
            }

            // KPI 2: costo de compra de lo vendido del EAN buscado.
            const inv = kpis.inventario_por_costo || [];
            if (inv.length > 0) {
                const costoTotal = inv.reduce((acc, r) => acc + Number(r.costo_total || 0), 0);
                const unidades = inv.reduce((acc, r) => acc + Number(r.unidades || 0), 0);
                const nombresSucursales = inv.map(r => r.sucursal || '—').join(', ');

                document.getElementById('kpiInventarioCosto').textContent = formatearMonto(costoTotal);
                document.getElementById('kpiInventarioSucursales').textContent =
                    `${unidades.toFixed(0)} unidades · ${inv.length} sucursal(es)`;
                document.getElementById('kpiInventarioSucursales').title = nombresSucursales;
            } else {
                document.getElementById('kpiInventarioCosto').textContent = '—';
                document.getElementById('kpiInventarioSucursales').textContent = 'Sin ventas en el período';
            }

            // KPI 3: producto con mayor venta en todo el período.
            const productoMayor = kpis.producto_mayor_venta;
            if (productoMayor) {
                document.getElementById('kpiProductoMayorVenta').textContent =
                    `${productoMayor.ean} — ${productoMayor.descripcion}`;
                document.getElementById('kpiProductoMayorVentaMonto').textContent =
                    formatearMonto(productoMayor.monto);
            } else {
                document.getElementById('kpiProductoMayorVenta').textContent = '—';
                document.getElementById('kpiProductoMayorVentaMonto').textContent = '';
            }

            wrapper.classList.remove('d-none');
        }

        // ------------------------------------------------------------------
        // Ordenamiento por clic en columnas
        // ------------------------------------------------------------------

        function getValorOrdenable(cliente, clave) {
            switch (clave) {
                case 'nombre':
                    return (cliente.nombre_cliente || '').toLowerCase();
                case 'telefono':
                    return (cliente.telefono || '').toLowerCase();
                case 'sucursal':
                    return (cliente.sucursal || '').toLowerCase();
                case 'compras':
                    return Number(cliente.compras) || 0;
                case 'frecuencia':
                    return Number(cliente.frecuencia) || 0;
                case 'primera_compra':
                    return cliente.primera_compra ? new Date(cliente.primera_compra).getTime() : 0;
                case 'ultima_compra':
                    return cliente.ultima_compra ? new Date(cliente.ultima_compra).getTime() : 0;
                case 'monto_total':
                    return Number(cliente.monto_total) || 0;
                default:
                    return 0;
            }
        }

        function ordenarClientes(clave, direccion) {
            if (!state.ultimaData || !state.ultimaData.clientes) return;

            state.ultimaData.clientes.sort((a, b) => {   // sin copia
                const sinIdentificar = Number(a.no_identificado || 0) - Number(b.no_identificado || 0);
                if (sinIdentificar) return sinIdentificar;
                const va = getValorOrdenable(a, clave);
                const vb = getValorOrdenable(b, clave);
                if (va < vb) return direccion === 'asc' ? -1 : 1;
                if (va > vb) return direccion === 'asc' ? 1 : -1;
                return 0;
            });

            // Guardar estado de orden en memoria
            state.sortKey = clave;
            state.sortDir = direccion;

            renderTablaClientes(state.ultimaData.clientes);
            actualizarIndicadoresOrden();
            
            state.sort_by = clave === 'compras' ? (direccion === 'desc' ? 'compras_desc' : 'compras_asc')
                : clave === 'ultima_compra' ? (direccion === 'desc' ? 'ultima_compra_desc' : 'ultima_compra_asc')
                : clave === 'monto_total' ? (direccion === 'desc' ? 'monto_desc' : 'monto_asc')
                : state.sort_by;

            actualizarBotonExport();
        }

        function actualizarIndicadoresOrden() {
            document.querySelectorAll('#tablaClientesArticulo th.sortable').forEach((th) => {
                const key = th.getAttribute('data-sort-key');
                const ind = th.querySelector('.sort-indicator');
                if (!ind) return;
                if (key === state.sortKey) {
                    ind.textContent = state.sortDir === 'asc' ? '▲' : '▼';
                    th.classList.add('table-active');
                } else {
                    ind.textContent = '';
                    th.classList.remove('table-active');
                }
            });
        }

        function bindOrdenamientoColumnas() {
            document.querySelectorAll('#tablaClientesArticulo th.sortable').forEach((th) => {
                th.addEventListener('click', () => {
                    const key = th.getAttribute('data-sort-key');
                    if (!key || !state.ultimaData) return;

                    // Si es la misma columna: toggle asc/desc. Si es otra: default desc.
                    const nuevaDir = (state.sortKey === key && state.sortDir === 'desc') ? 'asc' : 'desc';
                    ordenarClientes(key, nuevaDir);
                });
            });
        }

        function validarFiltros() {
            const ean = (document.getElementById('inputEan').value || '').trim();
            const fi = document.getElementById('inputFechaInicio').value;
            const ff = document.getElementById('inputFechaFin').value;

            if (!ean) {
                window.mostrarToast && window.mostrarToast('Ingrese un código de barras.', 'warning');
                return false;
            }
            if (fi && ff && ff < fi) {
                window.mostrarToast && window.mostrarToast('La fecha fin debe ser igual o posterior a la fecha inicio.', 'warning');
                return false;
            }
            return true;
        }

        function onBuscar() {
            const eanEl = document.getElementById('inputEan');
            const fiEl = document.getElementById('inputFechaInicio');
            const ffEl = document.getElementById('inputFechaFin');

            if (!eanEl || !fiEl || !ffEl) return;

            const ean = (eanEl.value || '').trim();
            const fi = fiEl.value;
            const ff = ffEl.value;

            if (!ean) {
                window.mostrarToast && window.mostrarToast('Ingrese un código de barras.', 'warning');
                return;
            }
            if (fi && ff && ff < fi) {
                window.mostrarToast && window.mostrarToast('La fecha fin debe ser igual o posterior a la fecha inicio.', 'warning');
                return;
            }

            normalizarEanEnInput();

            state.ean = eanEl.value.trim();
            state.fecha_inicio = fi;
            state.fecha_fin = ff;

            const diasRango = (new Date(ff) - new Date(fi)) / (1000 * 60 * 60 * 24);
            if (diasRango > 365 && typeof window.mostrarToast === 'function') {
                window.mostrarToast('Rango de fechas mayor a 365 días: la consulta puede ser lenta.', 'warning');
            }

            cargarData(1);
        }

        function limpiarFiltros() {
            consultaActual++;
            peticionActual?.abort();
            setLoading(false);
            clearTimeout(lecturaPendiente);
            const eanEl = document.getElementById('inputEan');
            const fiEl = document.getElementById('inputFechaInicio');
            const ffEl = document.getElementById('inputFechaFin');

            if (eanEl) eanEl.value = '';
            if (fiEl) fiEl.value = '';
            if (ffEl) ffEl.value = '';

            state.ean = '';
            state.fecha_inicio = '';
            state.fecha_fin = '';
            state.per_page = PER_PAGE_DEFAULT;
            state.sort_by = SORT_BY_DEFAULT;
            state.sortKey = 'ultima_compra';
            state.sortDir = 'desc';
            state.clienteSeleccionado = null;
            state.ultimaData = null;

            document.getElementById('articuloHeader')?.classList.add('d-none');
            document.getElementById('tablaWrapper')?.classList.add('d-none');
            document.getElementById('placeholderInicial')?.classList.remove('d-none');
            document.getElementById('errorContainer')?.classList.add('d-none');
            document.getElementById('btnExportarTab1')?.classList.add('d-none');
            document.getElementById('kpisWrapper')?.classList.add('d-none');

            actualizarIndicadoresOrden();
        }

        const eanInput = document.getElementById('inputEan');
        const fi = document.getElementById('inputFechaInicio');
        const ff = document.getElementById('inputFechaFin');

        if (eanInput) { eanInput.value = ''; eanInput.addEventListener('blur', normalizarEanEnInput); }
        if (fi) fi.value = '';
        if (ff) ff.value = '';

        let lecturaPendiente;
        eanInput?.addEventListener('keydown', evento => {
            if (evento.key !== 'Enter') return;
            evento.preventDefault(); clearTimeout(lecturaPendiente); onBuscar();
        });
        eanInput?.addEventListener('input', () => {
            clearTimeout(lecturaPendiente);
            if (/^\d{13}$/.test(eanInput.value.trim())) {
                lecturaPendiente = setTimeout(onBuscar, 300);
            }
        });
        [fi, ff, document.getElementById('todasSucursalesArticulo'), document.getElementById('sucursalReporteArticulo')].forEach(campo => campo?.addEventListener('change', () => {
            clearTimeout(lecturaPendiente);
            if (eanInput?.value.trim()) onBuscar();
        }));
        document.getElementById('btnBuscar')?.addEventListener('click', () => { clearTimeout(lecturaPendiente); onBuscar(); });
        document.getElementById('btnLimpiarFiltros')?.addEventListener('click', limpiarFiltros);
        document.getElementById('btnReintentar')?.addEventListener('click', () => { if (state.ean) cargarData(1); });
        
        bindOrdenamientoColumnas();

    }

    // =================================================================
    // TAB 2 — Búsqueda por Cliente
    // =================================================================

    function initTab2() {
        const RUTAS = {
            buscarCliente: window.REPORTE_BUSQUEDA_CLIENTE_SEARCH_URL,
            dataCliente:   window.REPORTE_BUSQUEDA_CLIENTE_DATA_URL || '',
            detalleTicket: window.REPORTE_BUSQUEDA_CLIENTE_TICKET_URL || '',
            exportCliente: window.REPORTE_BUSQUEDA_CLIENTE_EXPORT_URL || '',
        };

        const state = {
            clienteId: null,
            clienteNombre: null,
            clienteTelefono: null,
            chartGrupos: null,
            filtros: {
                fecha_inicio: '',
                fecha_fin: '',
            },
            debounceTimer: null,
            ultimaBusqueda: '',
        };

        // =================================================================
        // Autocomplete de clientes (en vivo)
        // =================================================================

        const inputBuscar = document.getElementById('inputBuscarCliente');
        const dropdown = document.getElementById('sugerenciasClientes');

        function ocultarSugerencias() {
            if (dropdown) dropdown.classList.add('d-none');
        }

        function renderSugerencias(clientes) {
            if (!dropdown) return;

            if (!clientes || clientes.length === 0) {
                dropdown.innerHTML = `<div class="list-group-item text-muted">Sin coincidencias.</div>`;
                dropdown.classList.remove('d-none');
                return;
            }

            dropdown.innerHTML = clientes.map((c) => {
                const tel = [c.telefono1, c.telefono2].filter(Boolean).join(' / ') || 'Sin teléfono';
                return `
                    <button type="button"
                            class="list-group-item list-group-item-action cliente-sugerencia"
                            data-cliente-id="${c.id_Cliente}"
                            data-cliente-nombre="${escapeHtml(c.nombre_completo || '—')}"
                            data-cliente-tel="${escapeHtml(tel)}">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="fw-semibold">${escapeHtml(c.nombre_completo || '—')}</span>
                            <small class="text-muted">${escapeHtml(tel)}</small>
                        </div>
                    </button>`;
            }).join('');

            dropdown.classList.remove('d-none');

            dropdown.querySelectorAll('.cliente-sugerencia').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const id = Number(btn.getAttribute('data-cliente-id'));
                    const nombre = btn.getAttribute('data-cliente-nombre') || '—';
                    const tel = btn.getAttribute('data-cliente-tel') || '';
                    seleccionarCliente(id, nombre, tel);
                });
            });
        }

        async function buscarClientes(q) {
            const cont = document.getElementById('clienteErrorContainer');
            if (cont) cont.classList.add('d-none');

            try {
                const json = await fetchJson(`${RUTAS.buscarCliente}?q=${encodeURIComponent(q)}`);
                if (!json.success) {
                    ocultarSugerencias();
                    return;
                }
                renderSugerencias(json.clientes || []);
            } catch (err) {
                mostrarErrorGenerico('clienteErrorContainer', 'clienteErrorMessage', detectarMensajeError(err));
            }
        }

        function onInputCliente() {
            const q = (inputBuscar.value || '').trim();

            if (q.length < 3) {
                ocultarSugerencias();
                return;
            }

            if (q === state.ultimaBusqueda) return;
            state.ultimaBusqueda = q;

            clearTimeout(state.debounceTimer);
            state.debounceTimer = setTimeout(() => buscarClientes(q), 300);
        }

        function seleccionarCliente(clienteId, nombre, tel) {
            state.clienteId = clienteId;
            state.clienteNombre = nombre;
            state.clienteTelefono = tel;

            inputBuscar.value = nombre;
            state.ultimaBusqueda = nombre;
            ocultarSugerencias();

            const wrap = document.getElementById('clienteSeleccionadoWrap');
            const nombreEl = document.getElementById('clienteSeleccionadoNombre');
            const telEl = document.getElementById('clienteSeleccionadoTel');
            if (wrap) wrap.classList.remove('d-none');
            if (nombreEl) nombreEl.textContent = nombre;
            if (telEl) telEl.textContent = tel ? `(${tel})` : '';
        }

        async function abrirModalTickets(clienteId, nombre, sucursalId) {
            const modalEl = document.getElementById('modalTicketsClienteArticulo');
            if (!modalEl || !window.bootstrap) return;

            const bodyEl = document.getElementById('modalTicketsClienteBody');
            const loading = document.getElementById('modalTicketsLoading');
            if (bodyEl) bodyEl.innerHTML = '';
            if (loading) loading.classList.remove('d-none');

            const modal = window.bootstrap.Modal.getOrCreateInstance(modalEl);
            modal.show();

            try {
                const params = new URLSearchParams({
                ...alcanceSucursal(),
                    ean: state.ean,
                    fecha_inicio: state.fecha_inicio,
                    fecha_fin: state.fecha_fin,
                });
                if (sucursalId) params.set('id_sucursal', sucursalId);
                const url = RUTAS.tickets.replace('__ID__', String(clienteId)) + '?' + params.toString();
                const json = await fetchJson(url);

                if (!json.success) {
                    mostrarErrorGenerico('errorContainer', 'errorMessage', json.message || 'No se pudo obtener el detalle.');
                    return;
                }

                renderModalTickets(nombre, sucursalNombre, json.tickets, json.articulo);
            } catch (err) {
                mostrarErrorGenerico('errorContainer', 'errorMessage', detectarMensajeError(err));
            } finally {
                if (loading) loading.classList.add('d-none');
            }
        }

        function quitarCliente() {
            state.clienteId = null;
            state.clienteNombre = null;
            state.clienteTelefono = null;
            state.ultimaBusqueda = '';

            if (inputBuscar) inputBuscar.value = '';
            ocultarSugerencias();
            document.getElementById('clienteSeleccionadoWrap')?.classList.add('d-none');
            document.getElementById('clienteResultado')?.classList.add('d-none');
            document.getElementById('clientePlaceholder')?.classList.remove('d-none');

            if (state.chartGrupos) {
                state.chartGrupos.destroy();
                state.chartGrupos = null;
            }
        }

        // =================================================================
        // Carga de data
        // =================================================================

        function validarFechas() {
            const fi = document.getElementById('inputFechaInicioCli').value;
            const ff = document.getElementById('inputFechaFinCli').value;

            if (!fi || !ff) {
                window.mostrarToast && window.mostrarToast('Seleccione fecha inicio y fin.', 'warning');
                return null;
            }
            if (ff < fi) {
                window.mostrarToast && window.mostrarToast('La fecha fin debe ser igual o posterior a la fecha inicio.', 'warning');
                return null;
            }
            return { fi, ff };
        }

        function validarClienteYFechas() {
            if (!state.clienteId) {
                window.mostrarToast && window.mostrarToast('Seleccione un cliente de la lista.', 'warning');
                return null;
            }
            return validarFechas();
        }

        async function cargarDataCliente() {
            const fechas = validarClienteYFechas();
            if (!fechas) return;

            state.filtros.fecha_inicio = fechas.fi;
            state.filtros.fecha_fin = fechas.ff;

            const loading = document.getElementById('clienteLoading');
            const placeholder = document.getElementById('clientePlaceholder');
            const resultado = document.getElementById('clienteResultado');
            const errorCont = document.getElementById('clienteErrorContainer');
            if (errorCont) errorCont.classList.add('d-none');

            if (loading) loading.classList.remove('d-none');
            if (placeholder) placeholder.classList.add('d-none');
            if (resultado) resultado.classList.add('d-none');

            try {
                const params = new URLSearchParams({
                ...alcanceSucursal(),
                    fecha_inicio: state.filtros.fecha_inicio,
                    fecha_fin: state.filtros.fecha_fin,
                });
                const url = RUTAS.dataCliente.replace('__ID__', String(state.clienteId)) + '?' + params.toString();
                const json = await fetchJson(url);

                if (!json.success) {
                    mostrarErrorGenerico('clienteErrorContainer', 'clienteErrorMessage', json.message || 'No se pudo obtener el detalle.');
                    return;
                }

                renderClienteResultado(json);
                if (resultado) resultado.classList.remove('d-none');
            } catch (err) {
                mostrarErrorGenerico('clienteErrorContainer', 'clienteErrorMessage', detectarMensajeError(err));
            } finally {
                if (loading) loading.classList.add('d-none');
            }
        }

        function actualizarBotonExportTab2() {
            const btn = document.getElementById('btnExportarTab2');
            if (!btn) return;

            if (!state.clienteId || !state.filtros.fecha_inicio || !state.filtros.fecha_fin) {
                btn.classList.add('d-none');
                return;
            }

            const url = RUTAS.exportCliente.replace('__ID__', String(state.clienteId));
            const params = new URLSearchParams({
                ...alcanceSucursal(),
                fecha_inicio: state.filtros.fecha_inicio,
                fecha_fin: state.filtros.fecha_fin,
            });

            btn.href = `${url}?${params.toString()}`;
            btn.classList.remove('d-none');
        }

        // =================================================================
        // Render
        // =================================================================

        function renderClienteResultado(json) {
            document.getElementById('clienteNombreCompleto').textContent = json.cliente?.nombre_completo || '—';
            document.getElementById('clienteTelefono').textContent =
                [json.cliente?.telefono1, json.cliente?.telefono2].filter(Boolean).join(' / ') || 'Sin teléfono';

            // KPIs nuevos.
            const top = json.kpis?.articulo_top;
            if (top) {
                document.getElementById('kpiClienteArticuloTop').textContent =
                    `${top.ean} — ${top.descripcion}`;
                document.getElementById('kpiClienteArticuloTopCant').textContent =
                    `${Number(top.cantidad).toFixed(0)} unidades · ${formatearMonto(top.importe)}`;
            } else {
                document.getElementById('kpiClienteArticuloTop').textContent = '—';
                document.getElementById('kpiClienteArticuloTopCant').textContent = '';
            }

            document.getElementById('kpiClienteImporteTotal').textContent =
                formatearMonto(json.resumen?.importe_total);
            document.getElementById('kpiClienteTickets').textContent =
                `${json.resumen?.total_tickets ?? 0} ticket(s) · ${json.resumen?.total_lineas ?? 0} artículo(s) vendido(s)`;

            // Resumen existente.
            document.getElementById('resumenTickets').textContent = json.resumen?.total_tickets ?? 0;
            document.getElementById('resumenLineas').textContent = json.resumen?.total_lineas ?? 0;
            document.getElementById('resumenImporte').textContent = formatearMonto(json.resumen?.importe_total);

            renderGraficaGruposMadre(json.grafica_grupos_madre || []);

            // Guardar raw y aplicar orden por defecto.
            articulosRaw = json.articulos || [];
            ordenArticulosState.key = 'repeticiones';
            ordenArticulosState.dir = 'desc';
            articulosRaw.sort((a, b) => (Number(b.repeticiones) || 0) - (Number(a.repeticiones) || 0));

            ticketsRaw = json.tickets || [];
            ordenTicketsState.key = 'fecha';
            ordenTicketsState.dir = 'desc';
            ticketsRaw.sort((a, b) => {
                const fa = a.FECHA_DT ? new Date(a.FECHA_DT).getTime() : 0;
                const fb = b.FECHA_DT ? new Date(b.FECHA_DT).getTime() : 0;
                return fb - fa;
            });

            renderTablaArticulos(articulosRaw);
            renderTablaTickets(ticketsRaw);
            actualizarIndicadoresArticulos();
            actualizarIndicadoresTickets();
            actualizarBotonExportTab2();
        }

        function renderGraficaGruposMadre(grupos) {
            const canvas = document.getElementById('graficaGruposMadre');
            if (!canvas) return;

            if (typeof Chart === 'undefined') {
                canvas.parentElement.innerHTML =
                    '<div class="text-muted text-center py-4">Chart.js no disponible.</div>';
                return;
            }

            if (state.chartGrupos) {
                state.chartGrupos.destroy();
                state.chartGrupos = null;
            }

            const labels = grupos.map((g) => g.descripciongrupomadre || '—');
            const data = grupos.map((g) => Number(g.importe) || 0);

            state.chartGrupos = new Chart(canvas, {
                type: 'bar',
                data: {
                    labels,
                    datasets: [{
                        label: 'Importe',
                        data,
                        backgroundColor: 'rgba(13, 110, 253, 0.6)',
                        borderColor: 'rgba(13, 110, 253, 1)',
                        borderWidth: 1,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: (ctx) => formatearMonto(ctx.parsed.y),
                            },
                        },
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: (v) => formatearMonto(v),
                            },
                        },
                    },
                },
            });
        }

        function renderTablaArticulos(articulos) {
            const tbody = document.getElementById('tablaArticulosClienteBody');
            if (!tbody) return;

            if (!articulos || articulos.length === 0) {
                tbody.innerHTML = `<tr><td colspan="4" class="text-center text-muted py-3">Sin artículos en el período.</td></tr>`;
                return;
            }

            tbody.innerHTML = articulos.map((a) => `
                <tr>
                    <td class="small">${escapeHtml(a.ean)}</td>
                    <td class="small">${escapeHtml(a.descripcion || '—')}</td>
                    <td class="small text-end">${escapeHtml(a.repeticiones)}</td>
                    <td class="small text-end">${escapeHtml(formatearMonto(a.importe))}</td>
                </tr>`).join('');
        }

        function renderTablaTickets(tickets) {
            const tbody = document.getElementById('tablaTicketsClienteBody');
            if (!tbody) return;

            if (!tickets || tickets.length === 0) {
                tbody.innerHTML = `<tr><td colspan="3" class="text-center text-muted py-3">Sin tickets en el período.</td></tr>`;
                return;
            }

            tbody.innerHTML = tickets.map((t) => `
                <tr>
                    <td class="small">${escapeHtml(t.F_NUMTICKE)}</td>
                    <td class="small">${escapeHtml(formatearFechaLocal(t.FECHA_DT))}</td>
                    <td class="text-end">
                        <button type="button"
                                class="btn btn-sm btn-outline-primary btn-ver-ticket"
                                data-ticket="${escapeHtml(t.F_NUMTICKE)}">
                            <i class="bi bi-eye"></i> Ver
                        </button>
                    </td>
                </tr>`).join('');

            tbody.querySelectorAll('.btn-ver-ticket').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const ticket = btn.getAttribute('data-ticket');
                    abrirModalTicket(ticket);
                });
            });
        }

        // =================================================================
        // Ordenamiento por clic — tabla artículos del cliente
        // =================================================================

        const ordenArticulosState = { key: 'repeticiones', dir: 'desc' };
        const ordenTicketsState = { key: 'fecha', dir: 'desc' };
        let articulosRaw = [];
        let ticketsRaw = [];

        function ordenarArticulos(clave, direccion) {
            if (!articulosRaw || articulosRaw.length === 0) return;

            articulosRaw.sort((a, b) => {
                let va, vb;
                switch (clave) {
                    case 'ean':
                        va = String(a.ean || '').toLowerCase();
                        vb = String(b.ean || '').toLowerCase();
                        break;
                    case 'descripcion':
                        va = String(a.descripcion || '').toLowerCase();
                        vb = String(b.descripcion || '').toLowerCase();
                        break;
                    case 'repeticiones':
                        va = Number(a.repeticiones) || 0;
                        vb = Number(b.repeticiones) || 0;
                        break;
                    case 'importe':
                        va = Number(a.importe) || 0;
                        vb = Number(b.importe) || 0;
                        break;
                    default:
                        return 0;
                }
                if (va < vb) return direccion === 'asc' ? -1 : 1;
                if (va > vb) return direccion === 'asc' ? 1 : -1;
                return 0;
            });

            ordenArticulosState.key = clave;
            ordenArticulosState.dir = direccion;

            renderTablaArticulos(articulosRaw);
            actualizarIndicadoresArticulos();
        }

        function actualizarIndicadoresArticulos() {
            document.querySelectorAll('#tablaArticulosCliente th.sortable-cli-articulos').forEach((th) => {
                const key = th.getAttribute('data-sort-key');
                const ind = th.querySelector('.sort-indicator-cli-art');
                if (!ind) return;
                if (key === ordenArticulosState.key) {
                    ind.textContent = ordenArticulosState.dir === 'asc' ? '▲' : '▼';
                    th.classList.add('table-active');
                } else {
                    ind.textContent = '';
                    th.classList.remove('table-active');
                }
            });
        }

        function bindOrdenamientoArticulos() {
            document.querySelectorAll('#tablaArticulosCliente th.sortable-cli-articulos').forEach((th) => {
                th.addEventListener('click', () => {
                    const key = th.getAttribute('data-sort-key');
                    if (!key) return;
                    const nuevaDir = (ordenArticulosState.key === key && ordenArticulosState.dir === 'desc') ? 'asc' : 'desc';
                    ordenarArticulos(key, nuevaDir);
                });
            });
        }

        // =================================================================
        // Ordenamiento por clic — tabla tickets del cliente
        // =================================================================

        function ordenarTickets(clave, direccion) {
            if (!ticketsRaw || ticketsRaw.length === 0) return;

            ticketsRaw.sort((a, b) => {
                let va, vb;
                switch (clave) {
                    case 'ticket':
                        va = String(a.F_NUMTICKE || '').toLowerCase();
                        vb = String(b.F_NUMTICKE || '').toLowerCase();
                        break;
                    case 'fecha':
                        va = a.FECHA_DT ? new Date(a.FECHA_DT).getTime() : 0;
                        vb = b.FECHA_DT ? new Date(b.FECHA_DT).getTime() : 0;
                        break;
                    default:
                        return 0;
                }
                if (va < vb) return direccion === 'asc' ? -1 : 1;
                if (va > vb) return direccion === 'asc' ? 1 : -1;
                return 0;
            });

            ordenTicketsState.key = clave;
            ordenTicketsState.dir = direccion;

            renderTablaTickets(ticketsRaw);
            actualizarIndicadoresTickets();
        }

        function actualizarIndicadoresTickets() {
            document.querySelectorAll('#tablaTicketsCliente th.sortable-cli-tickets').forEach((th) => {
                const key = th.getAttribute('data-sort-key');
                const ind = th.querySelector('.sort-indicator-cli-tk');
                if (!ind) return;
                if (key === ordenTicketsState.key) {
                    ind.textContent = ordenTicketsState.dir === 'asc' ? '▲' : '▼';
                    th.classList.add('table-active');
                } else {
                    ind.textContent = '';
                    th.classList.remove('table-active');
                }
            });
        }

        function bindOrdenamientoTickets() {
            document.querySelectorAll('#tablaTicketsCliente th.sortable-cli-tickets').forEach((th) => {
                th.addEventListener('click', () => {
                    const key = th.getAttribute('data-sort-key');
                    if (!key) return;
                    const nuevaDir = (ordenTicketsState.key === key && ordenTicketsState.dir === 'desc') ? 'asc' : 'desc';
                    ordenarTickets(key, nuevaDir);
                });
            });
        }

        async function abrirModalTicket(ticket) {
            const modalEl = document.getElementById('modalTicketCliente');
            if (!modalEl || !window.bootstrap) return;

            document.getElementById('modalTicketNumero').textContent = ticket;
            const tbody = document.getElementById('modalTicketArticulosBody');
            const loading = document.getElementById('modalTicketLoading');
            if (tbody) tbody.innerHTML = '';
            if (loading) loading.classList.remove('d-none');

            const modal = window.bootstrap.Modal.getOrCreateInstance(modalEl);
            modal.show();

            try {
                const params = new URLSearchParams({
                ...alcanceSucursal(),
                    fecha_inicio: state.filtros.fecha_inicio,
                    fecha_fin: state.filtros.fecha_fin,
                });
                const url = RUTAS.detalleTicket
                    .replace('__ID__', String(state.clienteId))
                    .replace('__TICKET__', encodeURIComponent(ticket))
                    + '?' + params.toString();

                const json = await fetchJson(url);
                if (!json.success) {
                    mostrarErrorGenerico('clienteErrorContainer', 'clienteErrorMessage', json.message || 'No se pudo cargar el ticket.');
                    return;
                }

                if (tbody) {
                    tbody.innerHTML = (json.articulos || []).map((a) => `
                        <tr>
                            <td class="small">${escapeHtml(a.ean)}</td>
                            <td class="small">${escapeHtml(a.descripcion || '—')}</td>
                            <td class="small text-end">${escapeHtml(formatearMonto(a.monto))}</td>
                        </tr>`).join('') ||
                        `<tr><td colspan="3" class="text-center text-muted py-2">Sin artículos.</td></tr>`;
                }
            } catch (err) {
                mostrarErrorGenerico('clienteErrorContainer', 'clienteErrorMessage', detectarMensajeError(err));
            } finally {
                if (loading) loading.classList.add('d-none');
            }
        }

        // =================================================================
        // Limpiar tab 2
        // =================================================================

        function limpiarTab2() {
            state.clienteId = null;
            state.clienteNombre = null;
            state.clienteTelefono = null;
            state.ultimaBusqueda = '';
            state.filtros.fecha_inicio = '';
            state.filtros.fecha_fin = '';

            if (inputBuscar) inputBuscar.value = '';
            const fi = document.getElementById('inputFechaInicioCli');
            const ff = document.getElementById('inputFechaFinCli');
            if (fi) fi.value = '';
            if (ff) ff.value = '';

            ocultarSugerencias();
            document.getElementById('clienteSeleccionadoWrap')?.classList.add('d-none');
            document.getElementById('clienteErrorContainer')?.classList.add('d-none');
            document.getElementById('clienteResultado')?.classList.add('d-none');
            document.getElementById('clientePlaceholder')?.classList.remove('d-none');
            document.getElementById('btnExportarTab2')?.classList.add('d-none');

            if (state.chartGrupos) {
                state.chartGrupos.destroy();
                state.chartGrupos = null;
            }
        }

        // =================================================================
        // Bind eventos
        // =================================================================

        if (inputBuscar) {
            inputBuscar.addEventListener('input', onInputCliente);
        }

        // Click fuera del dropdown → ocultar.
        document.addEventListener('click', (ev) => {
            if (!dropdown) return;
            if (dropdown.contains(ev.target)) return;
            if (inputBuscar && inputBuscar.contains(ev.target)) return;
            ocultarSugerencias();
        });

        document.getElementById('btnBuscarCliente')?.addEventListener('click', cargarDataCliente);
        document.getElementById('btnLimpiarCliente')?.addEventListener('click', limpiarTab2);
        document.getElementById('btnQuitarCliente')?.addEventListener('click', quitarCliente);
        document.getElementById('btnReintentarCliente')?.addEventListener('click', () => {
            if (state.clienteId) cargarDataCliente();
        });

        bindOrdenamientoArticulos();
        bindOrdenamientoTickets();
    }

    // =================================================================
    // Bootstrap del módulo
    // =================================================================

    document.addEventListener('DOMContentLoaded', () => {
        initTab1();
        initTab2();
    });
})();
