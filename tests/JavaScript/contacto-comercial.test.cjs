const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

class Elemento {
    constructor() {
        this.value = ''; this.hidden = false; this.disabled = false;
        this.children = []; this.listeners = new Map(); this.elementos = new Map();
        this.options = [{}]; this.textContent = '';
    }
    querySelector(selector) {
        if (!this.elementos.has(selector)) this.elementos.set(selector, new Elemento());
        return this.elementos.get(selector);
    }
    addEventListener(tipo, fn, opciones = {}) {
        const lista = this.listeners.get(tipo) || [];
        lista.push({fn, once: opciones.once}); this.listeners.set(tipo, lista);
    }
    removeEventListener(tipo, fn) {
        this.listeners.set(tipo, (this.listeners.get(tipo) || []).filter(evento => evento.fn !== fn));
    }
    async emitir(tipo) {
        for (const evento of [...(this.listeners.get(tipo) || [])]) {
            if (evento.once) this.removeEventListener(tipo, evento.fn);
            await evento.fn({preventDefault() {}});
        }
    }
    append(...hijos) { this.children.push(...hijos); }
    get childNodes() { return this.children; }
    setAttribute() {}
    replaceChildren(...nodos) { this.children = nodos; }
    focus() {}
    blur() {}
}

function editor({texto = '', borrador = false, pie = null, firmaServidor = '', esCRM = false, plantillaSucursal = null, masComprados = [], articulosIniciales = []} = {}) {
    const root = new Elemento(), modal = new Elemento();
    const plantillas = {
        general: {id: 1, nombre: 'General', texto: '¡Hola, {cliente}!\n\n{articulos}\n\nGracias.'},
        recompra: {id: 2, nombre: 'Recompra', texto: '¡Hola, {cliente}! Tenemos {articulo}.'},
    };
    if (plantillaSucursal) plantillas.recompra.texto = plantillaSucursal;
    root.dataset = {plantillas: JSON.stringify(plantillas), articulos: JSON.stringify(articulosIniciales), masComprados: JSON.stringify(masComprados), version: '0', nombre: 'ANA MARIA',
        preparado: borrador ? '1' : '0', plantillaId: borrador ? '1' : '', buscarUrl: '/articulos', guardarUrl: '/guardar', csrf: 'prueba',
        masCompradosUrl: '/frecuentes', esCrm: esCRM ? '1' : '0', pie: JSON.stringify(pie || {}), colaborador: 'OPERADOR PRUEBA',
        sucursalId: esCRM ? '' : '2', sucursalNombre: esCRM ? '' : 'MERCADO', configurarPieUrl: '/pie'};
    const el = selector => root.querySelector(selector);
    el('#mensajeContactoComercial').value = texto;
    el('#tipoContactoComercial').value = borrador ? 'general' : '';
    el('#telefonoContactoComercial').value = 'telefono1';
    const timers = new Map(), envios = [], ventanas = [];
    let timer = 0, articuloActual;
    const instanciaModal = {show() {}, hide() { modal.emitir('hidden.bs.modal'); }};
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/js/estados-guardado.js'), 'utf8') + '\n' + fs.readFileSync(path.join(__dirname, '../../public/js/contacto-comercial.js'), 'utf8'), {
        document: {querySelector: selector => selector === '[data-contacto-editor]' ? root : null,
            getElementById: () => modal, createTextNode: texto => Object.assign(new Elemento(), {textContent: texto}), createElement: () => new Elemento()},
        window: {mostrarToast() {}, open(url) { if (url && url !== 'about:blank') ventanas.push(url); return {closed: false, close() {}, location: {replace: url => ventanas.push(url)}}; }},
        bootstrap: {Modal: {getInstance: () => instanciaModal, getOrCreateInstance: () => instanciaModal}},
        setTimeout: (fn, ms) => { timers.set(++timer, {fn, ms}); return timer; },
        clearTimeout: id => timers.delete(id), AbortController, URL,
        location: {href: 'http://localhost/contacto', assign(url) { ventanas.push(url); }},
        fetch: async (url, opciones) => {
            let datos;
            if (opciones.method === 'POST') {
                const cuerpo = JSON.parse(opciones.body); envios.push(cuerpo);
                if (url === '/pie') datos = {configuracion: {...pie, activo: cuerpo.activo}, message: 'Pie actualizado.'};
                else datos = {version: 1, mensaje_base: cuerpo.mensaje_base, pie_mensaje: firmaServidor,
                    mensaje: cuerpo.mensaje_base + (firmaServidor ? '\n\n' + firmaServidor : ''), telefono: '524831234567'};
            } else datos = {articulos: String(url).includes('/frecuentes') ? masComprados : [articuloActual]};
            return {ok: true, status: 200, headers: {get: () => 'application/json'}, json: async () => datos};
        },
    });
    return {el, modal, envios, ventanas,
        async sucursal(id, nombre) {
            const campo = el('#sucursalMensajeContacto'); campo.value = String(id);
            campo.selectedOptions = [{dataset: {nombre}}]; await campo.emitir('change');
        },
        async tipo(valor) { el('#tipoContactoComercial').value = valor; await el('#tipoContactoComercial').emitir('change'); },
        async agregar(articulo) {
            articuloActual = articulo; el('#buscarArticuloContacto').value = 'buscar';
            await el('#buscarArticuloContacto').emitir('input');
            for (const [id, tarea] of [...timers]) {
                if (tarea.ms === 300) { timers.delete(id); await tarea.fn(); }
            }
            await el('[data-resultados-articulos]').children[0].emitir('click');
        },
        async escribir(texto) { el('#mensajeContactoComercial').value = texto; await el('#mensajeContactoComercial').emitir('input'); },
    };
}

test('los más comprados se seleccionan sin buscar y respetan recompra y texto editado', async () => {
    const e = editor({masComprados: [
        {EAN: '1', descripcion: 'PAÑALES', cantidad: 5, dias_compra: 3, disponible: true},
        {EAN: '2', descripcion: 'BIBERON', cantidad: 2, dias_compra: 1, disponible: true},
    ]});
    assert.equal(e.el('[data-mas-comprados]').children[0].disabled, false);
    assert.equal(e.el('[data-mas-comprados]').children[0].children[2].textContent, 'Agregar artículo');
    await e.el('[data-mas-comprados]').children[0].emitir('click');
    assert.equal(e.el('[data-total-articulos]').textContent, 0);
    await e.tipo('recompra');
    await e.el('[data-mas-comprados]').children[0].emitir('click');
    assert.match(e.el('#mensajeContactoComercial').value, /PAÑALES/);
    assert.equal(e.el('[data-mas-comprados]').children[1].disabled, true);
    await e.el('[data-mas-comprados]').children[1].emitir('click');
    assert.equal(e.el('[data-seleccion-articulos]').children.length, 1);
    await e.escribir('Texto personalizado');
    await e.el('[data-seleccion-articulos]').children[0].children[1].emitir('click');
    await e.el('[data-mas-comprados]').children[1].emitir('click');
    assert.equal(e.el('#mensajeContactoComercial').value, 'Texto personalizado');
    assert.equal(e.el('[data-aviso-articulos-mensaje]').hidden, false);
});

test('los comprados sin inventario se pueden seleccionar y conservan el aviso', async () => {
    const e = editor({masComprados: [
        {EAN: '1', descripcion: 'AGOTADO', cantidad: 8, dias_compra: 3, disponible: true, con_inventario: false, en_catalogo: true},
        {EAN: '2', descripcion: 'DISPONIBLE', cantidad: 2, dias_compra: 1, disponible: true, con_inventario: true, en_catalogo: true},
    ]});
    await e.tipo('general');
    const filas = e.el('[data-mas-comprados]').children;
    assert.equal(filas.length, 2);
    assert.equal(filas[0].children[2].textContent, 'Sin inventario');
    assert.equal(filas[0].disabled, false);
    await filas[0].emitir('click');
    assert.equal(e.el('[data-total-articulos]').textContent, 1);
    assert.equal(e.el('[data-mas-comprados]').children[0].children[2].textContent, 'Sin inventario');
    await filas[1].emitir('click');
    assert.match(e.el('#mensajeContactoComercial').value, /DISPONIBLE/);
    assert.match(e.el('#mensajeContactoComercial').value, /AGOTADO/);
});

test('el mensaje incorpora nombre y artículos, y se actualiza al quitar mientras no se edita', async () => {
    const e = editor(); await e.tipo('general');
    assert.equal(e.el('#mensajeContactoComercial').value, '¡Hola, ANA MARIA!\n\nGracias.');
    await e.agregar({EAN: '1', descripcion: 'PAÑALES'});
    await e.agregar({EAN: '2', descripcion: 'BIBERON'});
    assert.equal(e.el('#mensajeContactoComercial').value, '¡Hola, ANA MARIA!\n\n- PAÑALES\n- BIBERON\n\nGracias.');
    await e.el('[data-seleccion-articulos]').children[0].children[1].emitir('click');
    assert.equal(e.el('#mensajeContactoComercial').value, '¡Hola, ANA MARIA!\n\n- BIBERON\n\nGracias.');
});

test('recompra incorpora una descripción sin duplicarla al final', async () => {
    const e = editor(); await e.tipo('recompra');
    await e.agregar({EAN: '1', descripcion: 'PAÑALES'});
    assert.equal(e.el('#mensajeContactoComercial').value, '¡Hola, ANA MARIA! Tenemos PAÑALES.');
});

test('conserva las ediciones al cambiar artículos y solo regenera tras confirmar', async () => {
    const e = editor(); await e.tipo('general'); await e.escribir('Oferta personalizada.');
    await e.agregar({EAN: '1', descripcion: 'PAÑALES'});
    assert.equal(e.el('#mensajeContactoComercial').value, 'Oferta personalizada.');
    assert.equal(e.el('[data-aviso-articulos-mensaje]').hidden, false);
    let regeneracion = e.el('[data-regenerar-mensaje]').emitir('click');
    await e.modal.emitir('hidden.bs.modal'); await regeneracion;
    assert.equal(e.el('#mensajeContactoComercial').value, 'Oferta personalizada.');
    regeneracion = e.el('[data-regenerar-mensaje]').emitir('click');
    await e.el('[data-aceptar-confirmacion]').emitir('click'); await regeneracion;
    assert.equal(e.el('#mensajeContactoComercial').value, '¡Hola, ANA MARIA!\n\n- PAÑALES\n\nGracias.');
    assert.equal(e.el('[data-aviso-articulos-mensaje]').hidden, true);
    assert.equal(e.el('[data-confirmar-envio]').disabled, true);
});

test('reabrir carga la plantilla con artículos guardados y permite agregar y quitar dinámicamente', async () => {
    const e = editor({texto: 'Mensaje anterior con otra descripción.', borrador: true,
        articulosIniciales: [{EAN: '1', descripcion: 'PAÑALES'}]});
    assert.equal(e.el('#mensajeContactoComercial').value, '¡Hola, ANA MARIA!\n\n- PAÑALES\n\nGracias.');
    assert.equal(e.el('[data-confirmar-envio]').disabled, true);
    await e.agregar({EAN: '2', descripcion: 'BIBERON'});
    assert.match(e.el('#mensajeContactoComercial').value, /- PAÑALES\n- BIBERON/);
    await e.el('[data-seleccion-articulos]').children[0].children[1].emitir('click');
    assert.equal(e.el('#mensajeContactoComercial').value, '¡Hola, ANA MARIA!\n\n- BIBERON\n\nGracias.');
    await e.escribir('Edición manual actual.');
    await e.agregar({EAN: '3', descripcion: 'TALCO'});
    assert.equal(e.el('#mensajeContactoComercial').value, 'Edición manual actual.');
    assert.equal(e.el('[data-confirmar-envio]').disabled, true);
});

test('WhatsApp recibe exactamente el mensaje editado sin anexos ni sustituciones', async () => {
    const e = editor(); await e.tipo('general');
    const texto = '  Hola ANA, oferta $5 {texto literal}.\n\n\nGracias.  ';
    await e.escribir(texto);
    await e.el('[data-form-contacto]').emitir('submit');
    await e.el('[data-whatsapp-web]').emitir('click');
    assert.equal(e.envios[0].mensaje_base, texto);
    assert.equal(new URL(e.ventanas[0]).searchParams.get('text'), texto);
    assert.equal(e.el('#mensajeContactoComercial').value, texto);
});

test('el enlace de WhatsApp permite elegir aplicación o web y codifica emojis y espacios', async () => {
    const e = editor(); await e.tipo('general');
    const texto = '¡Hola! 😊\n\n💊 Artículo + precio & cotización.\n👩‍⚕️ 🎄 ¡Felices fiestas!';
    await e.escribir(texto); await e.el('[data-form-contacto]').emitir('submit');
    await e.el('[data-whatsapp-web]').emitir('click');
    const enlace = new URL(e.ventanas[0]);
    assert.equal(enlace.origin, 'https://web.whatsapp.com');
    assert.equal(enlace.pathname, '/send');
    assert.equal(enlace.searchParams.get('phone'), '524831234567');
    assert.equal(enlace.searchParams.get('text'), texto);
    assert.match(enlace.href, /%F0%9F%98%8A/);
    assert.match(enlace.href, /%F0%9F%8E%84/);
    assert.match(enlace.href, /%20/);
    assert.doesNotMatch(enlace.href, /%EF%BF%BD|wa\.me|api\.whatsapp|\+/);
    await e.el('[data-whatsapp-escritorio]').emitir('click');
    const escritorio = new URL(e.ventanas[1]);
    assert.equal(escritorio.protocol, 'whatsapp:');
    assert.equal(escritorio.searchParams.get('text'), texto);
    assert.equal(escritorio.searchParams.get('phone'), '524831234567');
    assert.equal(e.envios.length, 1);
});

test('guardar una anotación envía solo la nota y actualiza su listado sin recargar la ficha', async () => {
    const form = new Elemento(), listado = new Elemento(), cargando = new Elemento(), reintentar = new Elemento();
    form.action = 'http://localhost/cliente/1/anotaciones';
    listado.dataset = {url: form.action};
    let oculto = false, recargado = false, cuerpo;
    form.reset = () => {};
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/js/estados-guardado.js'), 'utf8') + '\n' + fs.readFileSync(path.join(__dirname, '../../public/js/contacto-comercial.js'), 'utf8'), {
        document: {
            querySelector: selector => ({'[data-form-anotacion]': form, '[data-listado-anotaciones]': listado,
                '[data-anotaciones-cargando]': cargando, '[data-reintentar-anotaciones]': reintentar}[selector] || null),
            getElementById: () => new Elemento(),
            createElement: () => new Elemento(),
            createTextNode: texto => Object.assign(new Elemento(), {textContent: texto}),
        },
        FormData: class { constructor() { return [['_token', 'csrf'], ['anotacion', 'Nota independiente.']]; } },
        window: {mostrarToast() {}}, bootstrap: {Modal: {getInstance: () => ({hide() { oculto = true; }})}},
        setTimeout, clearTimeout, AbortController, URL,
        location: {href: 'http://localhost/cliente/1', assign() { recargado = true; }},
        fetch: async (url, opciones) => {
            cuerpo = JSON.parse(opciones.body);
            return {ok: true, status: 200, headers: {get: () => 'application/json'},
                json: async () => ({message: 'Anotación guardada.', html: '<table>Nota independiente.</table>'})};
        },
    });
    await form.emitir('submit');
    assert.deepEqual(cuerpo, {anotacion: 'Nota independiente.'});
    assert.equal(listado.innerHTML, '<table>Nota independiente.</table>');
    assert.equal(oculto, true); assert.equal(recargado, false);
    assert.equal(form.querySelector('[data-guardar-anotacion]').disabled, false);
});

test('el pie queda separado del texto editable y WhatsApp lo incorpora una sola vez', async () => {
    const firma = 'Con mucho gusto le atiende: OPERADOR PRUEBA\n\nSucursal MERCADO';
    const e = editor({pie: {activo: true, mensaje: 'Con mucho gusto le atiende: {nombre}\n\nSucursal {sucursal}'}, firmaServidor: firma});
    await e.tipo('general'); await e.escribir('¡Hola! 😊 Oferta de diciembre 🎄.');
    assert.equal(e.el('[data-pie-mensaje]').textContent, firma);
    await e.el('[data-form-contacto]').emitir('submit');
    await e.el('[data-whatsapp-web]').emitir('click');
    assert.equal(e.el('#mensajeContactoComercial').value, '¡Hola! 😊 Oferta de diciembre 🎄.');
    assert.equal(new URL(e.ventanas[0]).searchParams.get('text'), '¡Hola! 😊 Oferta de diciembre 🎄.\n\n' + firma);
    await e.el('[data-form-contacto]').emitir('submit');
    await e.el('[data-whatsapp-web]').emitir('click');
    assert.equal(new URL(e.ventanas[1]).searchParams.get('text').split('Con mucho gusto').length, 2);
    assert.equal(e.envios.length, 1, 'Reabrir no vuelve a guardar el borrador');
    await e.escribir('Mensaje actualizado.');
    await e.el('[data-form-contacto]').emitir('submit');
    await e.el('[data-whatsapp-web]').emitir('click');
    assert.equal(e.envios[1].mensaje_base, 'Mensaje actualizado.');
});

test('CRM selecciona sucursal para las variables y conserva las ediciones al cambiarla', async () => {
    const e = editor({esCRM: true, pie: {activo: true, mensaje: '{nombre}\nSucursal {sucursal}'},
        plantillaSucursal: '¡Hola, {cliente}! 😊 Hay {articulo} en {sucursal}.'});
    await e.tipo('recompra');
    assert.equal(e.el('#buscarArticuloContacto').disabled, true);
    await e.sucursal(1, 'JARDIN');
    await e.agregar({EAN: '1', descripcion: 'PAÑALES'});
    assert.equal(e.el('#mensajeContactoComercial').value, '¡Hola, ANA MARIA! 😊 Hay PAÑALES en JARDIN.');
    assert.equal(e.el('[data-pie-mensaje]').textContent, 'OPERADOR PRUEBA\nSucursal JARDIN');
    await e.escribir('Texto personalizado.'); await e.sucursal(2, 'MERCADO');
    assert.equal(e.el('#mensajeContactoComercial').value, 'Texto personalizado.');
    assert.equal(e.el('[data-aviso-articulos-mensaje]').hidden, false);
    assert.equal(e.el('[data-pie-mensaje]').textContent, 'OPERADOR PRUEBA\nSucursal MERCADO');
});

test('activar el pie global pide confirmación y no cambia el texto manual', async () => {
    const pie = {disponible: true, activo: false, mensaje: '{nombre}\nSucursal {sucursal}'};
    const e = editor({esCRM: true, pie}); await e.tipo('general'); await e.sucursal(2, 'MERCADO');
    await e.escribir('Mensaje editado.');
    const activar = e.el('#activarPieContacto'); activar.checked = true;
    const pendiente = activar.emitir('change');
    assert.equal(e.envios.length, 0);
    await e.el('[data-aceptar-confirmacion]').emitir('click'); await pendiente;
    assert.equal(e.envios[0].activo, true);
    assert.equal(e.el('[data-pie-contenedor]').hidden, false);
    assert.equal(e.el('#mensajeContactoComercial').value, 'Mensaje editado.');
});
