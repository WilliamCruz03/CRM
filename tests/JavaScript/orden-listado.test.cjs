const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function entorno(refrescar) {
    const contenedor = {setAttribute() {}}, temporizadores = new Map(), consultas = [], errores = [];
    let manejador, numero = 0;
    const window = {location: {href: 'http://localhost/clientes?q=ANA&per_page=20&page=3&inactivos=1'},
        history: {replaceState(a, b, url) { window.location.href = String(url); }},
        crmGuardado: {consultaFallida: (...args) => errores.push(args)},
    };
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/js/orden-listado.js'), 'utf8'), {
        window, URL,
        document: {getElementById: id => id === 'tabla' ? contenedor : null, addEventListener: (tipo, fn) => { manejador = fn; }},
        setTimeout: (fn, ms) => { temporizadores.set(++numero, {fn, ms}); return numero; }, clearTimeout: id => temporizadores.delete(id),
    });
    window.crmOrdenListado.registrar('tabla', async () => {
        consultas.push(window.location.href);
        if (refrescar) await refrescar();
    });
    return {window, consultas, errores,
        click(clave, direccion = 'asc', opciones = {}) {
            const enlace = {dataset: {ordenListado: clave}, href: 'http://localhost/clientes?orden='+clave+'&direccion='+direccion,
                closest: () => opciones.fuera ? null : contenedor};
            const evento = {button: 0, target: {closest: () => enlace}, preventDefault() { this.defaultPrevented = true; }, ...opciones};
            manejador(evento); return evento;
        },
        async resolverDemora() {
            const actuales = [...temporizadores];
            for (const [id, t] of actuales) { temporizadores.delete(id); t.fn(); }
            await new Promise(resolve => setImmediate(resolve));
        },
    };
}

test('registrar un listado no hace consultas ni agrega polling', async () => {
    const e = entorno(); await e.resolverDemora();
    assert.equal(e.consultas.length, 0);
});

test('varios clics rápidos envían únicamente el último orden conservando los filtros', async () => {
    const e = entorno();
    e.click('id'); e.click('cliente'); e.click('cliente');
    assert.equal(e.consultas.length, 0);
    await e.resolverDemora();
    assert.equal(e.consultas.length, 1);
    const url = new URL(e.consultas[0]);
    assert.equal(url.searchParams.get('orden'), 'cliente');
    assert.equal(url.searchParams.get('direccion'), 'desc');
    assert.equal(url.searchParams.get('q'), 'ANA');
    assert.equal(url.searchParams.get('per_page'), '20');
    assert.equal(url.searchParams.get('inactivos'), '1');
    assert.equal(url.searchParams.has('page'), false);
});

test('mientras una lectura está pendiente no dispara otras en paralelo', async () => {
    const resoluciones = []; let activas = 0, maximo = 0;
    const e = entorno(async () => {
        activas++; maximo = Math.max(maximo, activas);
        await new Promise(resolve => resoluciones.push(resolve));
        activas--;
    });
    e.click('id'); await e.resolverDemora();
    e.click('cliente'); e.click('estado'); await e.resolverDemora();
    assert.equal(e.consultas.length, 1);
    resoluciones.shift()(); await new Promise(resolve => setImmediate(resolve));
    assert.equal(e.consultas.length, 2);
    assert.equal(new URL(e.consultas[1]).searchParams.get('orden'), 'estado');
    assert.equal(maximo, 1);
    resoluciones.shift()(); await new Promise(resolve => setImmediate(resolve));
});

test('respeta la dirección ofrecida por el encabezado activo y alterna después', async () => {
    const e = entorno();
    e.click('cliente', 'desc'); await e.resolverDemora();
    e.click('cliente', 'desc'); await e.resolverDemora();
    assert.equal(new URL(e.consultas[0]).searchParams.get('direccion'), 'desc');
    assert.equal(new URL(e.consultas[1]).searchParams.get('direccion'), 'asc');
});

test('un error ofrece reintento de consulta sin repetir automáticamente la lectura', async () => {
    const e = entorno(async () => { throw new Error('Sin conexión'); });
    e.click('id'); await e.resolverDemora(); await e.resolverDemora();
    assert.equal(e.consultas.length, 1);
    assert.equal(e.errores.length, 1);
    assert.equal(typeof e.errores[0][1], 'function');
});

test('respeta abrir en otra pestaña y no intercepta tablas sin registrar', async () => {
    const e = entorno();
    for (const opcion of [{ctrlKey: true}, {metaKey: true}, {shiftKey: true}, {button: 1}, {defaultPrevented: true}, {fuera: true}]) {
        const evento = e.click('id', 'asc', opcion);
        if (!opcion.defaultPrevented) assert.equal(evento.defaultPrevented, undefined);
    }
    await e.resolverDemora(); assert.equal(e.consultas.length, 0);
});
