(() => {
    'use strict';
    const toast = (mensaje, tipo = 'warning') => window.mostrarToast?.(mensaje, tipo);

    async function solicitar(url, opciones = {}) {
        const control = new AbortController();
        const temporizador = setTimeout(() => control.abort('timeout'), 30000);
        try {
            const respuesta = await fetch(url, {
                ...opciones, signal: control.signal, credentials: 'same-origin',
                headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...opciones.headers},
            });
            if ([401, 419].includes(respuesta.status) || respuesta.redirected) {
                const error = new Error('Tu sesión ha expirado. Inicia sesión de nuevo antes de continuar.');
                error.status = respuesta.status;
                throw error;
            }
            if (!respuesta.headers.get('content-type')?.includes('application/json')) {
                throw new Error('El servidor no pudo completar la consulta. Intenta nuevamente.');
            }
            const datos = await respuesta.json();
            if (!respuesta.ok) {
                // Solo exponer errores de validación, no excepciones ni SQL del servidor.
                if (respuesta.status === 422) {
                    const error = new Error(Object.values(datos.errors || {}).flat()[0] || 'Revisa los campos de la captura.');
                    error.status = 422; error.errors = datos.errors;
                    throw error;
                }
                throw new Error('No se pudo completar la solicitud. Reintenta; si estabas confirmando, revisa la ficha antes de volver a enviar.');
            }
            return datos;
        } catch (error) {
            if (control.signal.aborted) throw new Error('La solicitud tardó demasiado. Revisa la ficha antes de repetir una confirmación.');
            if (error instanceof TypeError || error instanceof SyntaxError) throw new Error('No se pudo conectar con el servidor o la respuesta no es válida. Intenta nuevamente.');
            throw error;
        } finally {
            clearTimeout(temporizador);
        }
    }

    const listadoAnotaciones = document.querySelector('[data-listado-anotaciones]');
    const formAnotacion = document.querySelector('[data-form-anotacion]');
    if (listadoAnotaciones) {
        let versionListado = 0;
        const guardar = formAnotacion?.querySelector('[data-guardar-anotacion]');
        formAnotacion?.addEventListener('submit', async evento => {
            evento.preventDefault();
            if (guardar.disabled) return;
            const datos = Object.fromEntries(new FormData(formAnotacion));
            if (datos.anotacion.trim().length < 3) { toast('Escribe una anotación de al menos 3 caracteres.'); return; }
            const estadoGuardado = window.crmGuardado.iniciar(guardar);
            if (!estadoGuardado) return;
            try {
                const respuesta = await solicitar(formAnotacion.action, {
                    method: 'POST', headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': datos._token},
                    body: JSON.stringify({anotacion: datos.anotacion}),
                });
                estadoGuardado.confirmar();
                // El parcial Blade escapa el texto de las anotaciones y los nombres.
                versionListado++;
                listadoAnotaciones.innerHTML = respuesta.html;
                formAnotacion.reset();
                bootstrap.Modal.getInstance(document.getElementById('modalAnotacionContacto'))?.hide();
                toast(respuesta.message, 'success');
            } catch (error) { estadoGuardado.fallo(error); }
            finally { estadoGuardado.terminar(); }
        });
        const cargando = document.querySelector('[data-anotaciones-cargando]');
        const reintentar = document.querySelector('[data-reintentar-anotaciones]');
        let ultimaPagina;
        let consultando = false;
        async function cargarPagina(url) {
            if (consultando) return;
            consultando = true; ultimaPagina = url;
            const version = ++versionListado;
            cargando.hidden = false; reintentar.hidden = true;
            try {
                const respuesta = await solicitar(url);
                if (version === versionListado) listadoAnotaciones.innerHTML = respuesta.html;
            } catch (error) {
                if (version === versionListado) { toast(error.message); reintentar.hidden = false; }
            }
            finally { cargando.hidden = true; consultando = false; }
        }
        listadoAnotaciones.addEventListener('click', evento => {
            const enlace = evento.target.closest('.pagination a');
            if (!enlace) return;
            evento.preventDefault();
            const url = new URL(listadoAnotaciones.dataset.url, location.href);
            url.search = new URL(enlace.href, location.href).search;
            cargarPagina(url.href);
        });
        reintentar.addEventListener('click', () => { if (ultimaPagina) cargarPagina(ultimaPagina); });
    }

    const resultadoForm = document.querySelector('[data-form-resultado]');
    if (resultadoForm) {
        resultadoForm.addEventListener('submit', async evento => {
            evento.preventDefault();
            const boton = document.querySelector('[data-guardar-resultado]');
            const datos = Object.fromEntries(new FormData(resultadoForm));
            if (boton.disabled) return;
            const estadoGuardado = window.crmGuardado.iniciar(boton);
            if (!estadoGuardado) return;
            try {
                const respuesta = await solicitar(resultadoForm.action, {
                    method: 'POST', headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': datos._token},
                    body: JSON.stringify(datos),
                });
                estadoGuardado.confirmar();
                toast(respuesta.message, 'success');
                location.assign(respuesta.url);
            } catch (error) { estadoGuardado.fallo(error); }
            finally { estadoGuardado.terminar(); }
        });
    }

    const root = document.querySelector('[data-contacto-editor]');
    if (!root) return;
    const tipo = root.querySelector('#tipoContactoComercial');
    const telefono = root.querySelector('#telefonoContactoComercial');
    const mensaje = root.querySelector('#mensajeContactoComercial');
    const preferencia = root.querySelector('#preferenciaContactoComercial');
    const buscador = root.querySelector('#buscarArticuloContacto');
    const resultados = root.querySelector('[data-resultados-articulos]');
    const seleccion = root.querySelector('[data-seleccion-articulos]');
    const cargando = root.querySelector('[data-busqueda-cargando]');
    const errorBusqueda = root.querySelector('[data-busqueda-error]');
    const confirmar = root.querySelector('[data-confirmar-envio]');
    const abrir = root.querySelector('[data-abrir-whatsapp]');
    const aviso = root.querySelector('[data-aviso-plantilla]');
    const estado = root.querySelector('[data-estado-borrador]');
    const regenerar = root.querySelector('[data-regenerar-mensaje]');
    const avisoArticulos = root.querySelector('[data-aviso-articulos-mensaje]');
    const plantillas = JSON.parse(root.dataset.plantillas);
    const esCRM = root.dataset.esCrm === '1';
    const sucursalMensaje = esCRM ? root.querySelector('#sucursalMensajeContacto') : null;
    const activarPie = esCRM ? root.querySelector('#activarPieContacto') : null;
    let configPie = JSON.parse(root.dataset.pie || '{}');
    let articulos = JSON.parse(root.dataset.articulos);
    let version = Number(root.dataset.version);
    let plantillaId = root.dataset.plantillaId || null;
    let tipoActual = tipo.value;
    let preparado = root.dataset.preparado === '1';
    let whatsappPreparado = '';
    let whatsappEscritorio = '';
    let ocupado = false;
    // Al reabrir se parte de la plantilla activa y de los artículos guardados.
    // Solo las ediciones hechas en esta captura detienen la actualización automática.
    let editadoManualmente = mensaje.value !== '' && !plantillas[tipo.value]?.texto;
    let busquedaControl;
    let debounce;
    let ultimaBusqueda = '';
    let resultadoBusqueda = [];
    let frecuentes = JSON.parse(root.dataset.masComprados || '[]');
    let versionFrecuentes = 0;

    function idSucursalMensaje() {
        return sucursalMensaje ? sucursalMensaje.value : root.dataset.sucursalId;
    }

    async function cargarMasComprados() {
        const version = ++versionFrecuentes;
        frecuentes = [];
        renderMasComprados();
        const cargandoFrecuentes = root.querySelector('[data-frecuentes-cargando]');
        const errorFrecuentes = root.querySelector('[data-frecuentes-error]');
        errorFrecuentes.hidden = true;
        cargandoFrecuentes.hidden = false;
        try {
            if (!idSucursalMensaje()) return;
            const url = new URL(root.dataset.masCompradosUrl, location.href);
            url.searchParams.set('id_sucursal_mensaje', idSucursalMensaje());
            const datos = await solicitar(url);
            if (version !== versionFrecuentes) return;
            frecuentes = datos.articulos || [];
            renderMasComprados();
        } catch (error) {
            if (version !== versionFrecuentes) return;
            errorFrecuentes.querySelector('span').textContent = error.message;
            errorFrecuentes.hidden = false;
        } finally {
            if (version === versionFrecuentes) cargandoFrecuentes.hidden = true;
        }
    }
    root.querySelector('[data-reintentar-frecuentes]').addEventListener('click', cargarMasComprados);

    const modalEl = document.getElementById('modalConfirmacionContactoComercial');
    let dialogoAbierto = false;
    async function preguntar(texto, accion) {
        if (dialogoAbierto) return false;
        dialogoAbierto = true;
        root.querySelector('[data-texto-confirmacion]').textContent = texto;
        const aceptar = root.querySelector('[data-aceptar-confirmacion]');
        aceptar.textContent = accion;
        return new Promise(resolve => {
            let aceptado = false;
            const click = () => { aceptado = true; bootstrap.Modal.getInstance(modalEl).hide(); };
            aceptar.addEventListener('click', click, {once: true});
            modalEl.addEventListener('hidden.bs.modal', () => {
                aceptar.removeEventListener('click', click);
                dialogoAbierto = false;
                resolve(aceptado);
            }, {once: true});
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        });
    }

    function nombreSucursal() {
        return sucursalMensaje ? (sucursalMensaje.selectedOptions?.[0]?.dataset.nombre || '') : (root.dataset.sucursalNombre || '');
    }

    function textoPie() {
        if (!configPie.activo || !nombreSucursal()) return '';
        const variables = {'{nombre}': root.dataset.colaborador || '', '{sucursal}': nombreSucursal()};
        return (configPie.mensaje || '').replace(/\{nombre\}|\{sucursal\}/g, variable => variables[variable]).trim();
    }

    function mensajeCompleto() {
        const pie = textoPie();
        return mensaje.value + (pie ? '\n\n' + pie : '');
    }

    function actualizarPie() {
        root.querySelector('[data-pie-contenedor]').hidden = !configPie.activo;
        root.querySelector('[data-pie-mensaje]').textContent = configPie.activo
            ? (textoPie() || 'Selecciona la sucursal para mostrar el pie del mensaje.') : '';
    }

    function actualizarContador() {
        root.querySelector('[data-contador-mensaje]').textContent = `${Array.from(mensajeCompleto()).length} / 3000 (mensaje y pie)`;
    }

    function generarMensaje() {
        const base = plantillas[tipo.value]?.texto || '';
        const lista = articulos.map(a => '- ' + a.descripcion.trim()).join('\n');
        const variables = {'{cliente}': root.dataset.nombre, '{articulo}': articulos[0]?.descripcion.trim() || '', '{articulos}': lista, '{sucursal}': nombreSucursal()};
        let texto = base.replace(/\r\n?/g, '\n')
            .replace(/\{cliente\}|\{articulo\}|\{articulos\}|\{sucursal\}/g, variable => variables[variable]).trim();
        if (base && lista && !base.includes('{articulos}') && !base.includes('{articulo}')) texto += '\n\n' + lista;
        mensaje.value = texto.replace(/\n{3,}/g, '\n\n').trim();
        plantillaId = plantillas[tipo.value]?.id || null;
        editadoManualmente = false;
        avisoArticulos.hidden = true;
        actualizarContador();
    }

    function actualizarArticulos() {
        if (editadoManualmente) avisoArticulos.hidden = false;
        else generarMensaje();
        renderSeleccion();
        invalidar();
    }

    function invalidar() {
        preparado = false;
        confirmar.disabled = true;
        whatsappPreparado = '';
        whatsappEscritorio = '';
        estado.textContent = 'Los cambios se guardarán al preparar de nuevo el mensaje.';
        actualizarContador();
    }

    function renderSeleccion() {
        renderMasComprados();
        seleccion.replaceChildren();
        root.querySelector('[data-total-articulos]').textContent = articulos.length;
        if (!articulos.length) {
            const vacio = document.createElement('li');
            vacio.className = 'list-group-item text-muted';
            vacio.textContent = 'Sin artículos seleccionados.';
            seleccion.append(vacio);
        }
        articulos.forEach(articulo => {
            const fila = document.createElement('li');
            fila.className = 'list-group-item d-flex justify-content-between align-items-start gap-3';
            const datos = document.createElement('div');
            const nombre = document.createElement('strong');
            nombre.textContent = articulo.descripcion;
            const codigo = document.createElement('div');
            codigo.className = 'text-muted small';
            codigo.textContent = articulo.EAN;
            datos.append(nombre, codigo);
            const quitar = document.createElement('button');
            quitar.type = 'button'; quitar.className = 'btn btn-sm btn-outline-danger'; quitar.textContent = 'Quitar';
            quitar.addEventListener('click', () => {
                if (ocupado) return;
                articulos = articulos.filter(a => a.EAN !== articulo.EAN);
                actualizarArticulos();
            });
            fila.append(datos, quitar); seleccion.append(fila);
        });
        actualizarContador();
    }

    function avisarPlantilla() {
        const plantilla = plantillas[tipo.value];
        aviso.textContent = plantilla
            ? 'Plantilla disponible: ' + plantilla.nombre + '. Puedes personalizar el texto.'
            : 'No hay una plantilla activa para este tipo. Redacta el mensaje antes de continuar.';
    }

    function configurarTipo() {
        buscador.disabled = !tipo.value || !idSucursalMensaje();
        mensaje.disabled = !tipo.value;
        regenerar.disabled = ocupado || !plantillas[tipo.value];
        avisarPlantilla();
        renderMasComprados();
        const ayudas = {recompra: 'Selecciona exactamente un artículo para ofrecer su recompra.', complementarios: 'Selecciona los artículos que consideres complementarios.', general: 'Puedes preparar un mensaje general sin artículos o seleccionar los que deseas ofrecer.'};
        root.querySelector('[data-ayuda-tipo]').textContent = ayudas[tipo.value] || 'Selecciona el tipo de contacto para comenzar.';
    }

    tipo.addEventListener('change', async () => {
        const nuevo = tipo.value;
        if (ocupado) { tipo.value = tipoActual; return; }
        if ((mensaje.value.trim() || articulos.length) && nuevo !== tipoActual) {
            tipo.disabled = true;
            const aceptado = await preguntar('Cambiar el tipo reemplazará el texto y quitará los artículos seleccionados. ¿Deseas continuar?', 'Cambiar tipo');
            tipo.disabled = false;
            if (!aceptado) { tipo.value = tipoActual; return; }
        }
        tipoActual = nuevo;
        articulos = []; buscador.value = ''; resultados.replaceChildren();
        clearTimeout(debounce); busquedaControl?.abort();
        generarMensaje();
        configurarTipo(); renderSeleccion(); invalidar();
    });
    regenerar.addEventListener('click', async () => {
        if (ocupado || !plantillas[tipo.value]) return;
        if (!await preguntar('Se regenerará el mensaje con la plantilla y los artículos seleccionados. Se reemplazarán tus cambios manuales. ¿Deseas continuar?', 'Regenerar mensaje')) return;
        generarMensaje();
        invalidar();
    });
    sucursalMensaje?.addEventListener('change', () => {
        if (ocupado) return;
        clearTimeout(debounce); busquedaControl?.abort();
        resultados.replaceChildren(); cargando.hidden = true; errorBusqueda.hidden = true;
        configurarTipo();
        cargarMasComprados();
        if (buscador.value.trim().length >= 3 && idSucursalMensaje()) buscarArticulos();
        actualizarPie();
        if (editadoManualmente) avisoArticulos.hidden = false;
        else generarMensaje();
        invalidar();
    });
    activarPie?.addEventListener('change', async () => {
        const activo = activarPie.checked;
        activarPie.checked = !!configPie.activo;
        if (ocupado || !configPie.disponible) return;
        activarPie.disabled = true;
        try {
            if (!await preguntar('Este cambio afecta el pie de los mensajes de todas las sucursales. ¿Deseas continuar?', activo ? 'Activar pie' : 'Desactivar pie')) return;
            const respuesta = await solicitar(root.dataset.configurarPieUrl, {
                method: 'POST', headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': root.dataset.csrf}, body: JSON.stringify({activo}),
            });
            configPie = respuesta.configuracion;
            activarPie.checked = !!configPie.activo;
            actualizarPie(); invalidar(); toast(respuesta.message, 'success');
        } catch (error) { toast(error.message); }
        finally { activarPie.disabled = !configPie.disponible; }
    });
    mensaje.addEventListener('input', () => { editadoManualmente = true; invalidar(); });
    [telefono, preferencia].forEach(campo => campo.addEventListener('input', invalidar));

    function seleccionarArticulo(articulo) {
        if (ocupado || !idSucursalMensaje() || articulo.disponible === false) return;
        if (!tipo.value) {
            toast('Selecciona el tipo de contacto antes de agregar un artículo.');
            tipo.focus();
            return;
        }
        if (articulos.some(a => a.EAN === articulo.EAN)) { toast('El artículo ya está seleccionado.'); return; }
        if (tipo.value === 'recompra' && articulos.length >= 1) { toast('Recompra permite un solo artículo. Quita el seleccionado para cambiarlo.'); return; }
        articulos.push({EAN: articulo.EAN, descripcion: articulo.descripcion || 'Sin descripción'});
        clearTimeout(debounce);
        busquedaControl?.abort();
        buscador.value = '';
        ultimaBusqueda = '';
        resultados.replaceChildren();
        resultados.hidden = true;
        cargando.hidden = true;
        errorBusqueda.hidden = true;
        actualizarArticulos();
        if (tipo.value === 'recompra') buscador.blur();
        else buscador.focus();
    }

    function renderMasComprados() {
        const listado = root.querySelector('[data-mas-comprados]');
        listado.replaceChildren();
        if (!frecuentes.length) {
            const vacio = document.createElement('p');
            vacio.className = 'text-muted small mb-0';
            vacio.textContent = idSucursalMensaje()
                ? 'No hay artículos comprados desde 2025 para mostrar.'
                : 'Selecciona la sucursal del mensaje para consultar las existencias de los artículos comprados.';
            listado.append(vacio);
        }
        frecuentes.forEach(articulo => {
            const boton = document.createElement('button');
            boton.type = 'button';
            boton.className = 'list-group-item list-group-item-action';
            const agregado = articulos.some(a => a.EAN === articulo.EAN);
            boton.disabled = ocupado || !idSucursalMensaje() || !articulo.disponible || agregado || (tipo.value === 'recompra' && articulos.length >= 1);
            const nombre = document.createElement('strong');
            nombre.className = 'd-block'; nombre.textContent = articulo.descripcion;
            const detalle = document.createElement('small'); detalle.className = 'text-muted d-block';
            detalle.textContent = articulo.EAN + ' · ' + articulo.cantidad + ' unidades · ' + articulo.dias_compra + ' fechas de compra' + (agregado ? ' · Seleccionado' : '') + (articulo.en_catalogo === false ? ' · No disponible en catálogo' : '');
            boton.append(nombre, detalle);
            if (articulo.con_inventario === false && idSucursalMensaje()) {
                const agotado = document.createElement('span');
                agotado.className = 'badge bg-warning text-dark mt-1';
                agotado.textContent = 'Sin inventario';
                boton.append(agotado);
            } else if (articulo.disponible && !agregado) {
                const agregar = document.createElement('span');
                agregar.className = 'badge bg-success mt-1';
                agregar.textContent = 'Agregar artículo';
                boton.append(agregar);
            }
            boton.addEventListener('click', () => seleccionarArticulo(articulo));
            listado.append(boton);
        });
    }

    async function buscarArticulos() {
        const termino = buscador.value.trim();
        if (termino.length < 3 || !tipo.value || !idSucursalMensaje()) return;
        busquedaControl?.abort();
        const control = new AbortController();
        busquedaControl = control;
        const timeout = setTimeout(() => control.abort('timeout'), 20000);
        ultimaBusqueda = termino;
        cargando.hidden = false; errorBusqueda.hidden = true;
        try {
            const url = new URL(root.dataset.buscarUrl, location.href); url.searchParams.set('q', termino);
            url.searchParams.set('id_sucursal_mensaje', idSucursalMensaje());
            const respuesta = await fetch(url, {signal: control.signal, credentials: 'same-origin', headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
            if (!respuesta.ok || respuesta.redirected || !respuesta.headers.get('content-type')?.includes('application/json')) throw new Error();
            const datos = await respuesta.json();
            if (control !== busquedaControl || control.signal.aborted) return;
            resultadoBusqueda = datos.articulos || [];
            resultados.replaceChildren();
            resultados.hidden = false;
            if (!resultadoBusqueda.length) { const p = document.createElement('p'); p.className = 'text-muted'; p.textContent = 'No se encontraron artículos.'; resultados.append(p); }
            resultadoBusqueda.forEach(articulo => {
                const boton = document.createElement('button');
                boton.type = 'button'; boton.className = 'list-group-item list-group-item-action';
                const nombre = document.createElement('strong'); nombre.className = 'd-block'; nombre.textContent = articulo.descripcion || 'Sin descripción';
                const codigo = document.createElement('small'); codigo.className = 'text-muted'; codigo.textContent = articulo.EAN;
                boton.append(nombre, codigo);
                boton.addEventListener('click', () => seleccionarArticulo(articulo));
                resultados.append(boton);
            });
        } catch (_) {
            if (control !== busquedaControl || (control.signal.aborted && control.signal.reason !== 'timeout')) return;
            errorBusqueda.querySelector('span').textContent = 'No se pudo consultar el catálogo. Intenta nuevamente.';
            errorBusqueda.hidden = false;
        } finally {
            clearTimeout(timeout);
            if (control === busquedaControl) cargando.hidden = true;
        }
    }
    buscador.addEventListener('input', () => {
        clearTimeout(debounce); busquedaControl?.abort(); resultados.replaceChildren();
        if (buscador.value.trim().length >= 3) debounce = setTimeout(buscarArticulos, 300);
    });
    root.querySelector('[data-reintentar-articulos]').addEventListener('click', () => { buscador.value = ultimaBusqueda; buscarArticulos(); });

    function bloquear(valor) {
        ocupado = valor;
        renderMasComprados();
        [tipo, telefono, mensaje, preferencia, buscador, abrir, regenerar, sucursalMensaje, activarPie].filter(Boolean).forEach(campo => { campo.disabled = valor || (campo === abrir && !telefono.options.length); });
        if (!valor) { configurarTipo(); if (activarPie) activarPie.disabled = !configPie.disponible; }
        confirmar.disabled = valor || !preparado;
    }

    const modalWhatsApp = document.getElementById('modalAbrirWhatsAppContacto');
    function elegirWhatsApp() {
        bootstrap.Modal.getOrCreateInstance(modalWhatsApp).show();
    }
    root.querySelector('[data-whatsapp-web]').addEventListener('click', () => {
        if (!preparado || !whatsappPreparado) return;
        const ventana = window.open(whatsappPreparado, '_blank');
        if (ventana) ventana.opener = null;
        else toast('El navegador bloqueó la ventana. Permite las ventanas emergentes y vuelve a intentarlo.');
    });
    root.querySelector('[data-whatsapp-escritorio]').addEventListener('click', () => {
        if (!preparado || !whatsappEscritorio) return;
        // Abrir el protocolo desde el clic permite al navegador solicitar permiso
        // para iniciar la aplicación, sin redirecciones que alteren los emojis.
        location.assign(whatsappEscritorio);
    });

    root.querySelector('[data-form-contacto]').addEventListener('submit', async evento => {
        evento.preventDefault();
        if (ocupado) return;
        if (preparado && whatsappPreparado) {
            elegirWhatsApp();
            return;
        }
        if (!tipo.value) { toast('Selecciona el tipo de contacto.'); return; }
        if (sucursalMensaje && !sucursalMensaje.value) { toast('Selecciona la sucursal para el mensaje.'); return; }
        if (!telefono.value) { toast('Selecciona un teléfono válido para WhatsApp.'); return; }
        if (tipo.value === 'recompra' && articulos.length !== 1) { toast('Selecciona exactamente un artículo para recompra.'); return; }
        if (tipo.value === 'complementarios' && !articulos.length) { toast('Selecciona al menos un artículo complementario.'); return; }
        if (!mensaje.value.trim()) { toast('Escribe el mensaje para el cliente.'); return; }
        if (Array.from(mensajeCompleto()).length > 3000) { toast('El mensaje final no puede superar los 3000 caracteres.'); return; }
        const estadoGuardado = window.crmGuardado.iniciar(abrir);
        if (!estadoGuardado) return;
        bloquear(true);
        try {
            const respuesta = await solicitar(root.dataset.guardarUrl, {method: 'POST', headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': root.dataset.csrf}, body: JSON.stringify({
                tipo: tipo.value, telefono_campo: telefono.value, mensaje_base: mensaje.value,
                id_sucursal_mensaje: sucursalMensaje ? (sucursalMensaje.value || null) : (root.dataset.sucursalId || null),
                pie_version: configPie.version || null,
                id_preferencia: preferencia.value || null,
                id_plantilla: plantillaId, articulos: articulos.map(a => a.EAN), version,
            })});
            estadoGuardado.confirmar();
            version = respuesta.version; preparado = true;
            mensaje.value = respuesta.mensaje_base ?? mensaje.value;
            root.querySelector('[data-pie-mensaje]').textContent = respuesta.pie_mensaje || '';
            root.querySelector('[data-pie-contenedor]').hidden = !respuesta.pie_mensaje;
            actualizarContador();
            const parametros = `phone=${encodeURIComponent(respuesta.telefono)}&text=${encodeURIComponent(respuesta.mensaje)}`;
            whatsappPreparado = 'https://web.whatsapp.com/send?' + parametros;
            whatsappEscritorio = 'whatsapp://send?' + parametros;
            elegirWhatsApp();
            estado.textContent = 'Borrador guardado. El cliente aún no está marcado como contactado. Confirma solo después de enviar el mensaje.';
        } catch (error) { estadoGuardado.fallo(error); }
        finally { estadoGuardado.terminar(); bloquear(false); }
    });

    confirmar.addEventListener('click', async () => {
        if (ocupado || !preparado) return;
        if (!await preguntar('¿Confirmas que ya enviaste este mensaje por WhatsApp? El envío quedará registrado en el historial y el cliente aparecerá como contactado.', 'Confirmar envío')) return;
        const estadoGuardado = window.crmGuardado.iniciar(confirmar);
        if (!estadoGuardado) return;
        bloquear(true);
        try {
            const respuesta = await solicitar(root.dataset.confirmarUrl, {method: 'POST', headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': root.dataset.csrf}, body: JSON.stringify({version})});
            estadoGuardado.confirmar();
            toast(respuesta.message, 'success'); location.assign(respuesta.url);
        } catch (error) { estadoGuardado.fallo(error); }
        finally { estadoGuardado.terminar(); bloquear(false); }
    });
    actualizarPie();
    if (!editadoManualmente && tipo.value) {
        const textoGuardado = mensaje.value;
        const plantillaGuardada = plantillaId;
        generarMensaje();
        // Si la plantilla cambió, guardar el nuevo texto antes de confirmar:
        // nunca confirmar un borrador distinto del mensaje visible.
        if (preparado && (mensaje.value !== textoGuardado || String(plantillaId) !== String(plantillaGuardada))) invalidar();
    }
    configurarTipo(); renderSeleccion(); confirmar.disabled = !preparado;
    if (preparado) estado.textContent = 'Hay un borrador guardado. Si ya enviaste el mensaje puedes confirmar el envío; abrir esta página no marca al cliente como contactado.';
})();
