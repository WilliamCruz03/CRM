const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

class Elemento {
    constructor(texto = '') { this.textContent = texto; this.childNodes = []; this.disabled = false; this.listeners = {}; this.avisos = []; }
    replaceChildren(...nodos) { this.childNodes = nodos; }
    append(...nodos) { this.childNodes.push(...nodos); }
    setAttribute() {}
    removeAttribute() {}
    addEventListener(tipo, funcion) { this.listeners[tipo] = funcion; }
    before(nodo) { this.avisos.push(nodo); }
    remove() { this.eliminado = true; }
}

function entorno(idsListado = ['listado']) {
    const listado = new Elemento(), boton = new Elemento(), icono = new Elemento('icono');
    boton.childNodes = [icono, new Elemento('Guardar')];
    const avisos = [], window = {mostrarToast: (...args) => avisos.push(args)};
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/js/estados-guardado.js'), 'utf8'), {
        window, document: {getElementById: id => idsListado.includes(id) ? listado : null,
            createElement: () => new Elemento(), createTextNode: texto => new Elemento(texto)},
    });
    return {api: window.crmGuardado, listado, boton, icono, avisos};
}

test('bloquea el doble envío y restaura los mismos nodos e iconos al terminar', () => {
    const {api, boton, icono} = entorno();
    const estado = api.iniciar(boton);
    assert.equal(boton.disabled, true);
    assert.equal(boton.childNodes[1].textContent, 'Guardando…');
    assert.equal(api.iniciar(boton), null);
    assert.equal(api.enCurso(boton), true);
    estado.terminar(); estado.terminar();
    assert.equal(boton.disabled, false);
    assert.equal(boton.childNodes[0], icono);
    assert.equal(api.enCurso(boton), false);
    assert.ok(api.iniciar(boton));
});

test('tras guardar conserva el listado y reintenta exclusivamente la consulta indicada', async () => {
    const {api, listado, boton} = entorno();
    const filas = [new Elemento('Pedido registrado')];
    listado.childNodes = filas;
    const estado = api.iniciar(boton);
    let consultas = 0;
    estado.confirmar('listado'); estado.terminar();
    api.consultaFallida('listado', async () => { consultas++; api.consultaCorrecta('listado'); });
    const aviso = listado.avisos.at(-1);
    assert.match(aviso.childNodes[0].textContent, /Los cambios se guardaron/);
    assert.equal(listado.childNodes, filas);
    await aviso.childNodes[1].listeners.click();
    assert.equal(consultas, 1);
    assert.equal(aviso.eliminado, true);
});

test('un reintento fallido mantiene el aviso y no permite dos consultas simultáneas', async () => {
    const {api, listado} = entorno();
    let terminar, consultas = 0;
    api.consultaFallida(listado, () => { consultas++; return new Promise(resolve => { terminar = resolve; }); });
    const aviso = listado.avisos.at(-1), boton = aviso.childNodes[1];
    const pendiente = boton.listeners.click();
    await boton.listeners.click();
    assert.equal(consultas, 1);
    assert.equal(boton.textContent, 'Consultando…');
    terminar(); await pendiente;
    assert.equal(boton.disabled, false);
    assert.equal(aviso.eliminado, undefined);
});

test('distingue un guardado incierto de un fallo posterior a su confirmación', () => {
    const {api, boton, avisos} = entorno();
    const estado = api.iniciar(boton);
    estado.fallo(new Error('SQLSTATE: detalle privado'));
    assert.match(avisos.at(-1)[0], /No pudimos confirmar/);
    assert.doesNotMatch(avisos.at(-1)[0], /SQLSTATE/);
    estado.confirmar(); estado.fallo(new Error('falló la interfaz'));
    assert.match(avisos.at(-1)[0], /Los cambios se guardaron/);
});

test('muestra validaciones sin tratar una respuesta rechazada como un guardado confirmado', async () => {
    const {api, boton, avisos} = entorno();
    const estado = api.iniciar(boton);
    try {
        await api.leerRespuesta({ok: false, status: 422, headers: {get: () => 'application/json'},
            json: async () => ({errors: {nombre: ['Ingresa el nombre.']}})});
        assert.fail('Debió rechazar la validación');
    } catch (error) { estado.fallo(error); }
    assert.equal(avisos.at(-1)[0], 'Ingresa el nombre.');
});

test('rechaza respuestas no JSON y no expone excepciones de errores 500', async () => {
    const {api, boton, avisos} = entorno();
    for (const tipo of ['text/html', 'application/json']) {
        await assert.rejects(api.leerRespuesta({ok: false, status: 500, headers: {get: () => tipo},
            json: async () => ({message: 'SQLSTATE: servidor privado'})}), error => {
            api.iniciar(boton)?.fallo(error);
            assert.doesNotMatch(avisos.at(-1)[0], /SQLSTATE|servidor privado/);
            return true;
        });
    }
});

test('una nueva consulta fallida reemplaza el aviso anterior y una lectura exitosa lo limpia', () => {
    const {api, listado} = entorno();
    api.consultaFallida(listado, () => {});
    const primero = listado.avisos.at(-1);
    assert.match(primero.childNodes[0].textContent, /última consulta/);
    api.consultaFallida(listado, () => {});
    assert.equal(primero.eliminado, true);
    const segundo = listado.avisos.at(-1);
    api.consultaCorrecta(listado);
    assert.equal(segundo.eliminado, true);
});

test('integración de Intereses: guarda una vez, conserva las filas al fallar y reintenta solo GET', async () => {
    const {api, boton, listado} = entorno(['intereses-table-container']);
    const texto = {value: 'SALUD'}, busqueda = {value: ''};
    listado.innerHTML = 'Listado anterior';
    const window = {crmGuardado: api, location: {href: 'http://localhost/intereses'}, mostrarToast() {}, inicializarSelectorPerPage() {}};
    let escrituras = 0, lecturas = 0, cierres = 0;
    const contexto = vm.createContext({window, URL, console,
        document: {querySelector: () => boton, getElementById: id => ({
            nuevo_interes_descripcion: texto, buscarInteres: busqueda, 'intereses-table-container': listado,
        }[id] || {})},
        bootstrap: {Modal: {getInstance: () => ({hide() { cierres++; }})}},
        fetch: async (url, opciones) => {
            if (opciones.method === 'POST') {
                escrituras++;
                return {ok: true, headers: {get: () => 'application/json'}, json: async () => ({success: true})};
            }
            lecturas++;
            if (lecturas === 1) throw new TypeError('Sin conexión');
            return {ok: true, json: async () => ({html: 'Listado actualizado'})};
        },
    });
    const leerFuncion = (archivo, inicio) => {
        const fuente = fs.readFileSync(path.join(__dirname, '../../', archivo), 'utf8').replace(/\r\n/g, '\n');
        const a = fuente.indexOf(inicio), b = fuente.indexOf('\n};', a);
        return fuente.slice(a, b + 4).replace(/\{\{[\s\S]*?\}\}/g, 'csrf-prueba');
    };
    vm.runInContext('let versionIntereses = 0;\n' + leerFuncion('resources/views/clientes/intereses/index.blade.php', 'window.refrescarListadoIntereses ='), contexto);
    vm.runInContext(leerFuncion('resources/views/clientes/intereses/partials/modal-nuevo-interes.blade.php', 'window.guardarNuevoInteres ='), contexto);
    window.guardarNuevoInteres(); window.guardarNuevoInteres();
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(escrituras, 1);
    assert.equal(cierres, 1);
    assert.equal(listado.innerHTML, 'Listado anterior');
    const aviso = listado.avisos.at(-1);
    assert.match(aviso.childNodes[0].textContent, /Los cambios se guardaron/);
    await aviso.childNodes[1].listeners.click();
    assert.equal(escrituras, 1);
    assert.equal(lecturas, 2);
    assert.equal(listado.innerHTML, 'Listado actualizado');
    assert.equal(aviso.eliminado, true);
});
