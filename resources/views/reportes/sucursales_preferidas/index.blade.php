@extends('layouts.app')

@section('title', 'Sucursales Preferidas')
@section('page-title', 'Generación de Reportes')

@section('content')
<div class="container-fluid crm-report">
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h3 class="card-title mb-0">
                <i class="bi bi-house-heart"></i> Sucursales Preferidas
            </h3>
            <div class="btn-group" id="botonesExportacion" style="display: none;">
                <button type="button" class="btn btn-success btn-sm" onclick="exportarReporte('excel')">
                    <i class="bi bi-filetype-xls"></i> Excel
                </button>
                <button type="button" class="btn btn-danger btn-sm" onclick="exportarReporte('pdf')">
                    <i class="bi bi-filetype-pdf"></i> PDF
                </button>
            </div>
        </div>
        <div class="card-body">
            <!-- Filtros de ordenamiento -->
            <div class="row mt-3">
                <div class="col-md-3">
                    <label>Ordenar por <span class="text-danger">*</span></label>
                    <select class="form-select" id="sortBySelect">
                        <option value="">-- Seleccione --</option>
                        <option value="ventas">Más Visitada</option>
                        <option value="ventas_asc">Menos Visitada</option>
                        <option value="monto">Mayor Monto</option>
                        <option value="monto_asc">Menor Monto</option>
                        <option value="ticket">Mayor Ticket Promedio</option>
                        <option value="ticket_asc">Menor Ticket Promedio</option>
                    </select>
                </div>
            </div>

            <!-- Filtros de Fecha -->
            <div class="row mt-3">
                <div class="col-md-12">
                    <div class="card card-secondary">
                        <div class="card-header">
                            <h5 class="card-title">Filtros de Fecha <span class="text-danger">*</span></h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-3">
                                    <label>Fecha:</label>
                                    <select class="form-select" id="filtroFecha">
                                        <option value="">-- Seleccione --</option>
                                        <option value="esta_semana">Esta semana</option>
                                        <option value="este_mes">Este mes</option>
                                        <option value="este_ano">Este año</option>
                                        <option value="personalizado">Personalizado</option>
                                    </select>
                                </div>
                                <div class="col-md-3" id="fechaInicioDiv" style="display: none;">
                                    <label>Fecha Inicio:</label>
                                    <input type="date" class="form-control" id="fechaInicio">
                                </div>
                                <div class="col-md-3" id="fechaFinDiv" style="display: none;">
                                    <label>Fecha Fin:</label>
                                    <input type="date" class="form-control" id="fechaFin">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-2">
                    <label>&nbsp;</label>
                    <button type="button" class="btn btn-primary btn-block" id="btnAplicarFiltros">
                        <i class="bi bi-funnel"></i> Aplicar
                    </button>
                    <button type="button" class="btn btn-secondary" id="btnLimpiarFiltros">
                        <i class="bi bi-eraser"></i> Limpiar
                    </button>
                </div>
            </div>

            <!-- KPIs -->
            <div class="row mt-4" id="kpisContainer" style="display: none;">
                <div class="col-md-3">
                    <div class="small-box">
                        <div class="inner">
                            <h3 id="kpiTotalSucursales">0</h3>
                            <p><i class="bi bi-building text-info"></i> Sucursales Activas</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="small-box">
                        <div class="inner">
                            <h3 id="kpiTotalVentasNumero">0</h3>
                            <p><i class="bi bi-cart text-success"></i> Ventas Totales</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="small-box">
                        <div class="inner">
                            <h3 id="kpiTotalMonto">$0</h3>
                            <p><i class="bi bi-currency-dollar text-success"></i> Monto Total</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="small-box">
                        <div class="inner">
                            <h3 id="kpiTopSucursal">-</h3>
                            <p><i class="bi bi-trophy text-warning"></i> Sucursal Más Visitada</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Gráficos -->
            <div class="row mt-4" id="graficosContainer" style="display: none;">
                <div class="col-md-6 mb-3">
                    <div class="card h-100">
                        <div class="card-header">
                            <h5 class="mb-0">Top Sucursales por Ventas</h5>
                        </div>
                        <div class="card-body">
                            <div class="chart-wrapper">
                                <canvas id="topSucursalesChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-6 mb-3">
                    <div class="card h-100">
                        <div class="card-header">
                            <h5 class="mb-0">Distribución de Ventas</h5>
                        </div>
                        <div class="card-body">
                            <div class="chart-wrapper-tall">
                                <canvas id="distribucionChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Loading -->
            <div id="loadingIndicator" class="crm-loading-state text-center my-4" style="display: none;">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Cargando...</span>
                </div>
                <p class="mt-2">Consultando información, espera un momento...</p>
            </div>

            <!-- Resultados -->
            <div id="resultadosContainer" class="mt-4">
                <div class="crm-empty-state">
                    <i class="bi bi-funnel"></i> 
                    Seleccione los filtros y presione <strong>"Aplicar"</strong> para ver los resultados.
                </div>
            </div>
        </div>
    </div>
</div>

<style>
/* Wrapper para las gráficas */
.chart-wrapper {
    position: relative;
    height: 380px;
    width: 100%;
}

.chart-wrapper-tall {
    height: 480px;
}

@media (max-width: 768px) {
    .chart-wrapper {
        height: 300px;
    }
    .chart-wrapper-tall {
        height: 360px;
    }
}
</style>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

@push('scripts')
<script>
    let chartTopSucursales = null;
    let chartDistribucion = null;

    function formatearFechaLocal(fecha) {
        const año = fecha.getFullYear();
        const mes = String(fecha.getMonth() + 1).padStart(2, '0');
        const dia = String(fecha.getDate()).padStart(2, '0');
        return `${año}-${mes}-${dia}`;
    }

    // Mostrar/ocultar fechas personalizadas
    document.getElementById('filtroFecha').addEventListener('change', function() {
        const fechaInicioDiv = document.getElementById('fechaInicioDiv');
        const fechaFinDiv = document.getElementById('fechaFinDiv');
        
        if (this.value === 'personalizado') {
            fechaInicioDiv.style.display = 'block';
            fechaFinDiv.style.display = 'block';
            const hoy = new Date();
            const inicioMes = new Date(hoy.getFullYear(), hoy.getMonth(), 1);
            // Usar formatearFechaLocal en lugar de toISOString
            document.getElementById('fechaInicio').value = formatearFechaLocal(inicioMes);
            document.getElementById('fechaFin').value = formatearFechaLocal(hoy);
        } else {
            fechaInicioDiv.style.display = 'none';
            fechaFinDiv.style.display = 'none';
            // Limpiar fechas personalizadas cuando no está seleccionado
            document.getElementById('fechaInicio').value = '';
            document.getElementById('fechaFin').value = '';
        }
    });

    // Función para obtener fecha inicio/fin según el filtro
    function getFechasByFiltro(filtro) {
        const hoy = new Date();
        let inicio, fin;
        
        switch(filtro) {
            case 'hoy':  // Para los filtros que lo usen.
                inicio = formatearFechaLocal(hoy);
                fin = formatearFechaLocal(hoy);
                break;
            case 'esta_semana':
                const dia = hoy.getDay(); // 0=Domingo, 1=Lunes...
                const diff = dia === 0 ? 6 : dia - 1; // Lunes como inicio
                const inicioSemana = new Date(hoy);
                inicioSemana.setDate(hoy.getDate() - diff);
                // FIN = HOY
                inicio = formatearFechaLocal(inicioSemana);
                fin = formatearFechaLocal(hoy);
                break;
            case 'este_mes':
                const inicioMes = new Date(hoy.getFullYear(), hoy.getMonth(), 1);
                // FIN = HOY
                inicio = formatearFechaLocal(inicioMes);
                fin = formatearFechaLocal(hoy);
                break;
            case 'este_ano':
                const inicioAno = new Date(hoy.getFullYear(), 0, 1);
                // FIN = HOY
                inicio = formatearFechaLocal(inicioAno);
                fin = formatearFechaLocal(hoy);
                break;
            default:
                return null;
        }
        
        return { inicio, fin };
    }

    function cargarFiltrosDesdeURL() {
        const urlParams = new URLSearchParams(window.location.search);
        
        if (urlParams.toString() === '') {
            return;
        }
        
        if (urlParams.has('sort_by')) {
            document.getElementById('sortBySelect').value = urlParams.get('sort_by');
        }
        if (urlParams.has('filtro_fecha')) {
            const filtroFecha = urlParams.get('filtro_fecha');
            document.getElementById('filtroFecha').value = filtroFecha;
            
            if (filtroFecha === 'personalizado') {
                document.getElementById('fechaInicioDiv').style.display = 'block';
                document.getElementById('fechaFinDiv').style.display = 'block';
                if (urlParams.has('fecha_inicio')) {
                    document.getElementById('fechaInicio').value = urlParams.get('fecha_inicio');
                }
                if (urlParams.has('fecha_fin')) {
                    document.getElementById('fechaFin').value = urlParams.get('fecha_fin');
                }
            }
        }
    }

    async function cargarDatos() {
        const sortBy = document.getElementById('sortBySelect').value;
        const filtroFecha = document.getElementById('filtroFecha').value;
        
        if (!sortBy) {
            if (window.mostrarToast) window.mostrarToast('Debe seleccionar un ordenamiento', 'warning');
            return false;
        }
        if (!filtroFecha) {
            if (window.mostrarToast) window.mostrarToast('Debe seleccionar un filtro de fecha', 'warning');
            document.getElementById('sortBySelect').focus();
            return false;
        }
        
        let fechaInicio, fechaFin;
        
        if (filtroFecha === 'personalizado') {
            fechaInicio = document.getElementById('fechaInicio').value;
            fechaFin = document.getElementById('fechaFin').value;
            if (!fechaInicio || !fechaFin) {
                if (window.mostrarToast) window.mostrarToast('Debe seleccionar ambas fechas para el filtro personalizado', 'warning');
                return;
            }
        } else {
            const fechas = getFechasByFiltro(filtroFecha);
            if (!fechas) return;
            fechaInicio = fechas.inicio;
            fechaFin = fechas.fin;
        }
        
        document.getElementById('loadingIndicator').style.display = 'block';
        document.getElementById('resultadosContainer').innerHTML = '';
        document.getElementById('botonesExportacion').style.display = 'none';
        document.getElementById('kpisContainer').style.display = 'none';
        document.getElementById('graficosContainer').style.display = 'none';
        
        try {
            const params = new URLSearchParams({
                sort_by: sortBy,
                fecha_inicio: fechaInicio,
                fecha_fin: fechaFin
            });
            
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            
            // USAR LA REFERENCIA ORIGINAL DE FETCH
            const originalFetch = window.originalFetch || window.fetch;
            const response = await originalFetch(`{{ route("reportes.sucursales-preferidas.data") }}?${params.toString()}`, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken || '',
                    'Cache-Control': 'no-cache'
                },
                cache: 'no-store',
                credentials: 'same-origin'
            });
            
            // Si la respuesta es 401 o 419, NO redirigir automáticamente
            if (response.status === 401 || response.status === 419) {
                console.warn('Sesión expirada, pero no redirigimos automáticamente');
                document.getElementById('resultadosContainer').innerHTML = `
                    <div class="alert alert-warning text-center">
                        <i class="bi bi-exclamation-triangle"></i> 
                        Tu sesión ha expirado. Por favor, recarga la página.
                        <br><br>
                        <button type="button" class="btn btn-primary btn-sm" onclick="location.reload()">
                            <i class="bi bi-arrow-repeat"></i> Recargar
                        </button>
                    </div>
                `;
                document.getElementById('loadingIndicator').style.display = 'none';
                return;
            }
            
            if (!response.ok) {
                throw new Error(`Error ${response.status}: ${response.statusText}`);
            }
            
            const data = await response.json();
            
            if (data.success && data.data && data.data.length > 0) {
                mostrarResultados(data);
                mostrarKPIs(data);
                mostrarGraficos(data);
                document.getElementById('botonesExportacion').style.display = 'inline-flex';
                document.getElementById('kpisContainer').style.display = 'flex';
                document.getElementById('graficosContainer').style.display = 'flex';
            } else {
                document.getElementById('resultadosContainer').innerHTML = `
                    <div class="alert alert-info text-center">
                        <i class="bi bi-info-circle"></i> 
                        No se encontraron ventas en el período seleccionado.
                    </div>
                `;
            }
        } catch (error) {
            console.error('Error:', error);
            // NO redirigir al login automáticamente
            document.getElementById('resultadosContainer').innerHTML = `
                <div class="alert alert-danger text-center">
                    <i class="bi bi-exclamation-triangle"></i> 
                    Error al cargar los datos: ${error.message}
                    <br><br>
                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="location.reload()">
                        <i class="bi bi-arrow-repeat"></i> Reintentar
                    </button>
                </div>
            `;
        } finally {
            document.getElementById('loadingIndicator').style.display = 'none';
        }
    }
    
    function mostrarResultados(data) {
        const sucursales = data.data;
        // Usar monto_total en lugar de total_ventas
        const totalMonto = sucursales.reduce((sum, s) => sum + s.monto_total, 0);
        
        // Guardar el estado actual en el historial
        const estado = {
            filtros: {
                sortBy: document.getElementById('sortBySelect').value,
                filtroFecha: document.getElementById('filtroFecha').value,
                fechaInicio: data.filtros.fecha_inicio || document.getElementById('fechaInicio').value,
                fechaFin: data.filtros.fecha_fin || document.getElementById('fechaFin').value
            },
            datos: data,
            desdeDetalle: true
        };
        
        sessionStorage.setItem('reporte_sucursales_preferidas_estado', JSON.stringify(estado));
        
        // Obtener los filtros actuales
        const sortBy = document.getElementById('sortBySelect').value;
        const filtroFecha = data.filtros.filtroFecha || document.getElementById('filtroFecha').value;
        
        let fechaInicio = data.filtros.fecha_inicio || document.getElementById('fechaInicio').value || '';
        let fechaFin = data.filtros.fecha_fin || document.getElementById('fechaFin').value || '';
        
        if (filtroFecha === 'personalizado') {
            fechaInicio = document.getElementById('fechaInicio').value || '';
            fechaFin = document.getElementById('fechaFin').value || '';
        }
        
        if (fechaInicio instanceof Date) {
            fechaInicio = fechaInicio.toISOString().split('T')[0];
        }
        if (fechaFin instanceof Date) {
            fechaFin = fechaFin.toISOString().split('T')[0];
        }
        
        let html = `
            <div class="alert alert-success">
                <i class="bi bi-check-circle"></i> 
                Mostrando <strong>${sucursales.length}</strong> sucursales
                <br><small>Período: ${fechaInicio} al ${fechaFin}</small>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered table-striped">
                    <thead>
                        <tr>
                            <th><button type="button" class="btn btn-sm btn-link text-reset text-decoration-none p-0" data-orden-sucursales="0"># <i class="bi bi-arrow-down-up" aria-hidden="true"></i></button></th>
                            <th><button type="button" class="btn btn-sm btn-link text-reset text-decoration-none p-0" data-orden-sucursales="1">Sucursal <i class="bi bi-arrow-down-up" aria-hidden="true"></i></button></th>
                            <th><button type="button" class="btn btn-sm btn-link text-reset text-decoration-none p-0" data-orden-sucursales="2">Ventas <i class="bi bi-arrow-down-up" aria-hidden="true"></i></button></th>
                            <th><button type="button" class="btn btn-sm btn-link text-reset text-decoration-none p-0" data-orden-sucursales="3">Monto Total <i class="bi bi-arrow-down-up" aria-hidden="true"></i></button></th>
                            <th><button type="button" class="btn btn-sm btn-link text-reset text-decoration-none p-0" data-orden-sucursales="4">Ticket Promedio <i class="bi bi-arrow-down-up" aria-hidden="true"></i></button></th>
                            <th><button type="button" class="btn btn-sm btn-link text-reset text-decoration-none p-0" data-orden-sucursales="5">Clientes Atendidos <i class="bi bi-arrow-down-up" aria-hidden="true"></i></button></th>
                            <th><button type="button" class="btn btn-sm btn-link text-reset text-decoration-none p-0" data-orden-sucursales="6">% del Monto Total de Ventas <i class="bi bi-arrow-down-up" aria-hidden="true"></i></button></th>
                        </tr>
                    </thead>
                    <tbody>
        `;
        
        sucursales.forEach((sucursal, index) => {
            // Calcular porcentaje basado en monto_total
            const porcentaje = totalMonto > 0 ? (sucursal.monto_total / totalMonto) * 100 : 0;
            
            html += `
                <tr>
                    <td class="text-center">${index + 1}</td>
                    <td><strong>${sucursal.nombre}</strong></td>
                    <td class="text-center" data-valor="${Number(sucursal.total_ventas)}">${Number(sucursal.total_ventas).toLocaleString('es-MX')}</td>
                    <td class="text-right" data-valor="${Number(sucursal.monto_total)}">${Number(sucursal.monto_total).toLocaleString('es-MX', {minimumFractionDigits: 2})}</td>
                    <td class="text-right" data-valor="${Number(sucursal.ticket_promedio)}">${Number(sucursal.ticket_promedio).toLocaleString('es-MX', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                    <td class="text-center" data-valor="${Number(sucursal.clientes_atendidos)}">${Number(sucursal.clientes_atendidos).toLocaleString()}</td>
                    <td style="text-align: center; min-width: 120px;" data-valor="${porcentaje}">
                        <div class="progress" style="height: 24px; background-color: #e9ecef; border-radius: 4px; position: relative;">
                            <div class="progress-bar" role="progressbar" 
                                style="width: ${porcentaje}%; 
                                        background-color: #0d6efd;
                                        border-radius: 4px;">
                            </div>
                            <span style="position: absolute;
                                        left: 0;
                                        right: 0;
                                        top: 0;
                                        bottom: 0;
                                        display: flex;
                                        align-items: center;
                                        justify-content: center;
                                        font-size: 12px;
                                        font-weight: 500;
                                        color: ${porcentaje > 40 ? 'white' : '#212529'};">
                                ${porcentaje.toFixed(1)}%
                            </span>
                        </div>
                    </td>
                </tr>
            `;
        });
        
        html += `
                    </tbody>
                </table>
            </div>
        `;
        
        document.getElementById('resultadosContainer').innerHTML = html;
    }

    document.getElementById('resultadosContainer').addEventListener('click', function(evento) {
        const control = evento.target.closest('[data-orden-sucursales]');
        if (!control) return;
        const columna = Number(control.dataset.ordenSucursales);
        const tabla = control.closest('table');
        const cabecera = control.closest('th');
        const descendente = cabecera.getAttribute('aria-sort') === 'ascending';
        for (const encabezado of tabla.tHead.rows[0].cells) {
            encabezado.removeAttribute('aria-sort');
            const icono = encabezado.querySelector('[data-orden-sucursales] i');
            if (icono) icono.className = 'bi bi-arrow-down-up';
        }
        cabecera.setAttribute('aria-sort', descendente ? 'descending' : 'ascending');
        control.querySelector('i').className = descendente ? 'bi bi-arrow-down' : 'bi bi-arrow-up';
        const cuerpo = tabla.tBodies[0];
        const valor = fila => fila.cells[columna].dataset.valor ?? fila.cells[columna].textContent.trim();
        const filas = Array.from(cuerpo.rows).sort((a, b) => (descendente ? -1 : 1) *
            ([0, 2, 3, 4, 5, 6].includes(columna)
                ? Number(valor(a)) - Number(valor(b))
                : valor(a).localeCompare(valor(b), 'es', {numeric: true})));
        for (const fila of filas) cuerpo.append(fila);
    });

    // Limpiar todos los filtros
    function limpiarFiltros() {
        // Limpiar selects
        const sortBySelect = document.getElementById('sortBySelect');
        if (sortBySelect) sortBySelect.value = '';
        
        const filtroFechaSelect = document.getElementById('filtroFecha');
        if (filtroFechaSelect) filtroFechaSelect.value = '';
        
        // Limpiar fechas personalizadas
        const fechaInicioInput = document.getElementById('fechaInicio');
        const fechaFinInput = document.getElementById('fechaFin');
        if (fechaInicioInput) fechaInicioInput.value = '';
        if (fechaFinInput) fechaFinInput.value = '';
        
        // Ocultar campos de fechas personalizadas
        const fechaInicioDiv = document.getElementById('fechaInicioDiv');
        const fechaFinDiv = document.getElementById('fechaFinDiv');
        if (fechaInicioDiv) fechaInicioDiv.style.display = 'none';
        if (fechaFinDiv) fechaFinDiv.style.display = 'none';
        
        // Limpiar sessionStorage
        sessionStorage.removeItem('reporte_sucursales_preferidas_estado');
        
        // Limpiar URL
        const url = new URL(window.location.href);
        url.search = '';
        window.history.pushState({}, '', url);
        
        // Mostrar mensaje de carga
        const resultadosContainer = document.getElementById('resultadosContainer');
        if (resultadosContainer) {
            resultadosContainer.innerHTML = `
                <div class="crm-empty-state">
                    <i class="bi bi-funnel"></i> 
                    Seleccione los filtros y presione <strong>"Aplicar Filtros"</strong> para ver los resultados.
                </div>
            `;
        }
        
        // Ocultar contenedores
        const kpisContainer = document.getElementById('kpisContainer');
        if (kpisContainer) kpisContainer.style.display = 'none';
        
        const graficosContainer = document.getElementById('graficosContainer');
        if (graficosContainer) graficosContainer.style.display = 'none';
        
        const botonesExportacion = document.getElementById('botonesExportacion');
        if (botonesExportacion) botonesExportacion.style.display = 'none';
        
        // Destruir gráficos
        if (window.chartTopSucursales) {
            window.chartTopSucursales.destroy();
            window.chartTopSucursales = null;
        }
        if (window.chartDistribucion) {
            window.chartDistribucion.destroy();
            window.chartDistribucion = null;
        }
        
        // Limpiar KPIs
        document.getElementById('kpiTotalSucursales').textContent = '0';
        document.getElementById('kpiTotalVentasNumero').textContent = '0';
        document.getElementById('kpiTotalMonto').textContent = '$0.00';
        document.getElementById('kpiTopSucursal').textContent = '-';
        
        if (window.mostrarToast) {
            window.mostrarToast('Filtros limpiados correctamente', 'success');
        }
    }
        
    function mostrarKPIs(data) {
        const sucursales = data.data;
        if (!sucursales || sucursales.length === 0) {
            document.getElementById('kpiTotalSucursales').textContent = '0';
            document.getElementById('kpiTotalVentasNumero').textContent = '0';
            document.getElementById('kpiTotalMonto').textContent = '$0.00';
            document.getElementById('kpiTopSucursal').textContent = '-';
            return;
        }
        
        const totalVentasNumero = sucursales.reduce((sum, s) => sum + s.total_ventas, 0);
        const montoTotal = sucursales.reduce((sum, s) => sum + s.monto_total, 0);
        
        // SUCURSAL MÁS VISITADA - LA DE MAYOR total_ventas
        const topSucursal = sucursales.reduce((max, s) => {
            return s.total_ventas > max.total_ventas ? s : max;
        }, sucursales[0]);
        
        document.getElementById('kpiTotalSucursales').textContent = sucursales.length;
        document.getElementById('kpiTotalVentasNumero').textContent = totalVentasNumero.toLocaleString('es-MX');
        document.getElementById('kpiTotalMonto').textContent = `$${montoTotal.toLocaleString('es-MX', {minimumFractionDigits: 2})}`;
        document.getElementById('kpiTopSucursal').textContent = topSucursal?.nombre || '-';
    }
    
    function mostrarGraficos(data) {
        const sucursales = data.data.slice(0, 10);
        const labels = sucursales.map(s => s.nombre);
        const ventasData = sucursales.map(s => s.total_ventas);
        const montoData = sucursales.map(s => s.monto_total);

        // GRÁFICO DE BARRAS - TOP SUCURSALES
        if (chartTopSucursales) chartTopSucursales.destroy();
        const ctx1 = document.getElementById('topSucursalesChart').getContext('2d');
        chartTopSucursales = new Chart(ctx1, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Número de Ventas',
                    data: ventasData,
                    backgroundColor: 'rgba(54, 162, 235, 0.5)',
                    borderColor: 'rgba(54, 162, 235, 1)',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: (value) => value.toLocaleString('es-MX')
                        }
                    },
                    x: {
                        ticks: {
                            autoSkip: false,
                            maxRotation: 45,
                            minRotation: 0,
                            font: { size: 11 }
                        }
                    }
                },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: (context) => `${context.dataset.label}: ${context.raw.toLocaleString('es-MX')}`
                        }
                    }
                }
            }
        });

        // GRÁFICO DE PASTEL - DISTRIBUCIÓN
        if (chartDistribucion) chartDistribucion.destroy();
        const ctx2 = document.getElementById('distribucionChart').getContext('2d');
        chartDistribucion = new Chart(ctx2, {
            type: 'pie',
            data: {
                labels: labels,
                datasets: [{
                    data: montoData,
                    backgroundColor: ['#FF6384', '#36A2EB', '#FFCE56', '#4BC0C0', '#9966FF', '#FF9F40', '#8BC34A', '#FF5722', '#9C27B0', '#00BCD4']
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'right',
                        labels: {
                            boxWidth: 12,
                            font: { size: 11 },
                            padding: 10
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: (context) => {
                                const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                const porcentaje = total > 0 ? ((context.raw / total) * 100).toFixed(1) : 0;
                                return `${context.label}: $${context.raw.toLocaleString('es-MX', { minimumFractionDigits: 2 })} (${porcentaje}%)`;
                            }
                        }
                    }
                }
            }
        });
    }     

    window.exportarReporte = function(tipo) {
        const sortBy = document.getElementById('sortBySelect').value;
        const filtroFecha = document.getElementById('filtroFecha').value;
        
        let fechaInicio, fechaFin;
        
        if (filtroFecha === 'personalizado') {
            fechaInicio = document.getElementById('fechaInicio').value;
            fechaFin = document.getElementById('fechaFin').value;
        } else {
            const fechas = getFechasByFiltro(filtroFecha);
            if (fechas) {
                fechaInicio = fechas.inicio;
                fechaFin = fechas.fin;
            }
        }
        
        const params = new URLSearchParams({
            sort_by: sortBy,
            filtro_fecha: filtroFecha,
            fecha_inicio: fechaInicio,
            fecha_fin: fechaFin
        });
        
        let url;
        if (tipo === 'excel') {
            url = `{{ route("reportes.sucursales-preferidas.exportar.excel") }}?${params.toString()}`;
        } else {
            url = `{{ route("reportes.sucursales-preferidas.exportar.pdf") }}?${params.toString()}`;
        }
        
        if (window.mostrarToast) window.mostrarToast(`Generando ${tipo.toUpperCase()}...`, 'warning');
        window.open(url, '_blank');
    };
    
    // Event Listeners
    document.getElementById('btnAplicarFiltros').addEventListener('click', cargarDatos);
    document.getElementById('btnLimpiarFiltros').addEventListener('click', limpiarFiltros);
    
    // Ejecutar al cargar la página
    document.addEventListener('DOMContentLoaded', function() {
        // ============================================
        // RASTREO DE PÁGINA Y LIMPIEZA DE ESTADO
        // ============================================
        const currentPath = window.location.pathname;
        const previousPath = sessionStorage.getItem('pagina_anterior');

        // Guardar la página actual para la próxima visita
        sessionStorage.setItem('pagina_anterior', currentPath);

        // Si venimos de OTRA página (no es una recarga de esta misma),
        // limpiar estado y filtros
        if (previousPath && previousPath !== currentPath) {
            sessionStorage.removeItem('reporte_sucursales_preferidas_estado');

            // Limpiar selects y fechas
            document.getElementById('sortBySelect').value = '';
            document.getElementById('filtroFecha').value = '';
            document.getElementById('fechaInicio').value = '';
            document.getElementById('fechaFin').value = '';
            document.getElementById('fechaInicioDiv').style.display = 'none';
            document.getElementById('fechaFinDiv').style.display = 'none';
            document.getElementById('botonesExportacion').style.display = 'none';
            document.getElementById('kpisContainer').style.display = 'none';
            document.getElementById('graficosContainer').style.display = 'none';

            // Mostrar mensaje inicial
            document.getElementById('resultadosContainer').innerHTML = `
                <div class="crm-empty-state">
                    <i class="bi bi-funnel"></i> 
                    Seleccione los filtros y presione <strong>"Aplicar"</strong> para ver los resultados.
                </div>
            `;

            // Destruir gráficos
            if (window.chartTopSucursales) {
                window.chartTopSucursales.destroy();
                window.chartTopSucursales = null;
            }
            if (window.chartDistribucion) {
                window.chartDistribucion.destroy();
                window.chartDistribucion = null;
            }

            // Limpiar KPIs
            document.getElementById('kpiTotalSucursales').textContent = '0';
            document.getElementById('kpiTotalVentasNumero').textContent = '0';
            document.getElementById('kpiTotalMonto').textContent = '$0.00';
            document.getElementById('kpiTopSucursal').textContent = '-';

            return;
        }

        // Limpiar el estado del reporte al abandonar la página
        window.addEventListener('pagehide', function() {
            sessionStorage.removeItem('reporte_sucursales_preferidas_estado');
        });

        // RESTAURAR ESTADO
        const estadoGuardado = sessionStorage.getItem('reporte_sucursales_preferidas_estado');
        
        if (estadoGuardado) {
            try {
                const estado = JSON.parse(estadoGuardado);
                
                if (estado.desdeDetalle === true) {
                    // Restaurar filtros
                    if (estado.filtros) {
                        const f = estado.filtros;
                        if (f.sortBy) document.getElementById('sortBySelect').value = f.sortBy;
                        if (f.filtroFecha) document.getElementById('filtroFecha').value = f.filtroFecha;
                        if (f.fechaInicio) document.getElementById('fechaInicio').value = f.fechaInicio;
                        if (f.fechaFin) document.getElementById('fechaFin').value = f.fechaFin;
                        
                        if (f.filtroFecha === 'personalizado') {
                            document.getElementById('fechaInicioDiv').style.display = 'block';
                            document.getElementById('fechaFinDiv').style.display = 'block';
                        }
                    }
                    
                    if (estado.datos) {
                        mostrarResultados(estado.datos);
                        mostrarKPIs(estado.datos);
                        mostrarGraficos(estado.datos);
                        document.getElementById('botonesExportacion').style.display = 'inline-flex';
                        document.getElementById('kpisContainer').style.display = 'flex';
                        document.getElementById('graficosContainer').style.display = 'flex';
                        sessionStorage.removeItem('reporte_sucursales_preferidas_estado');
                        return;
                    }
                } else {
                    sessionStorage.removeItem('reporte_sucursales_preferidas_estado');
                }
            } catch (e) {
                console.error('Error al restaurar estado:', e);
                sessionStorage.removeItem('reporte_sucursales_preferidas_estado');
            }
        }
    
    // Si no hay estado guardado, cargar desde URL
    cargarFiltrosDesdeURL();
    if (window.location.search.length > 0) {
        setTimeout(() => cargarDatos(), 300);
    }

    // RESIZE CON DEBOUNCE (para que las gráficas
    // se re-rendericen al cambiar el tamaño de la ventana)
    let resizeTimeoutSucursales = null;
    window.addEventListener('resize', function() {
        clearTimeout(resizeTimeoutSucursales);
        resizeTimeoutSucursales = setTimeout(() => {
            if (chartTopSucursales) chartTopSucursales.resize();
            if (chartDistribucion) chartDistribucion.resize();
        }, 150);
    });
});
</script>
@endpush
@endsection