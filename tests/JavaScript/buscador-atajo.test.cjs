const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

const archivo = fs.readFileSync(path.join(__dirname, '../../public/js/layout_app.js'), 'utf8');
const codigo = archivo.slice(archivo.indexOf('// Atajo reutilizable:'), archivo.indexOf('// Fin del atajo reutilizable'));

function escenario({escribiendo = false, modal = false, oculto = false, deshabilitado = false, readonly = false, marcado = true} = {}) {
    let keydown, documento;
    const input = {type: 'text', value: 'WILLIAM CRUZ ', readOnly: readonly, enfocado: false, eventos: [],
        matches: selector => selector === ':disabled' ? deshabilitado : marcado,
        closest: () => null, getClientRects: () => oculto ? [] : [{}],
        focus() { this.enfocado = true; documento.activeElement = this; },
        blur() { this.enfocado = false; documento.activeElement = activo; },
        dispatchEvent(evento) { this.eventos.push(evento); },
        setSelectionRange(inicio, fin) { this.rango = [inicio, fin]; }};
    const activo = {closest: () => escribiendo ? {} : null};
    documento = {activeElement: activo,
        addEventListener: (tipo, fn) => { keydown = fn; }, querySelector: () => modal ? {} : null,
        querySelectorAll: () => marcado ? [input] : []};
    vm.runInNewContext(codigo, {document: documento, Event, getComputedStyle: () => ({visibility: 'visible'})});
    return {input, pulsar(opciones = {}) {
        const evento = {key: '/', target: activo, cancelado: false, preventDefault() { this.cancelado = true; }, ...opciones};
        keydown(evento); return evento;
    }};
}

test('/ enfoca el buscador marcado, conserva texto y coloca el cursor al final sin buscar', () => {
    const e = escenario(); assert.equal(e.pulsar().cancelado, true);
    assert.equal(e.input.enfocado, true);
    assert.equal(e.input.value, 'WILLIAM CRUZ ');
    assert.deepEqual(e.input.rango, [13, 13]);
});

test('no intercepta / mientras se escribe, hay modal o el buscador no está disponible', () => {
    for (const opciones of [{escribiendo:true}, {modal:true}, {oculto:true}, {deshabilitado:true}, {readonly:true}, {marcado:false}]) {
        const e = escenario(opciones);
        assert.equal(e.pulsar().cancelado, false); assert.equal(e.input.enfocado, false);
    }
});

test('respeta modificadores, composición de texto y eventos ya procesados', () => {
    for (const opciones of [{ctrlKey:true}, {altKey:true}, {metaKey:true}, {isComposing:true}, {repeat:true}, {defaultPrevented:true}, {key:'a'}]) {
        const e = escenario(); assert.equal(e.pulsar(opciones).cancelado, false);
    }
});

test('acepta / con Shift para teclados que lo requieren', () => {
    const e = escenario(); assert.equal(e.pulsar({shiftKey:true}).cancelado, true);
});

test('primer Esc limpia con input delegado y mantiene foco; segundo Esc lo quita', () => {
    const e = escenario(); e.pulsar();
    assert.equal(e.pulsar({key:'Escape'}).cancelado, true);
    assert.equal(e.input.enfocado, true);
    assert.equal(e.input.value, '');
    assert.equal(e.input.eventos.length, 1);
    assert.equal(e.input.eventos[0].type, 'input');
    assert.equal(e.input.eventos[0].bubbles, true);
    assert.equal(e.pulsar({key:'Escape'}).cancelado, true);
    assert.equal(e.input.enfocado, false);
    assert.equal(e.input.eventos.length, 1);
    e.pulsar(); assert.equal(e.input.enfocado, true);
});

test('Esc no se intercepta fuera del buscador marcado ni con un modal abierto', () => {
    for (const opciones of [{}, {escribiendo:true}, {marcado:false}, {modal:true}]) {
        const e = escenario(opciones);
        assert.equal(e.pulsar({key:'Escape'}).cancelado, false);
        assert.equal(e.input.value, 'WILLIAM CRUZ ');
        assert.equal(e.input.eventos.length, 0);
    }
});

test('Esc respeta modales y campos de solo lectura incluso si el buscador conserva el foco', () => {
    for (const opciones of [{modal:true}, {readonly:true}, {deshabilitado:true}]) {
        const e = escenario(opciones); e.input.focus();
        assert.equal(e.pulsar({key:'Escape'}).cancelado, false);
        assert.equal(e.input.value, 'WILLIAM CRUZ ');
        assert.equal(e.input.eventos.length, 0);
    }
});

test('Esc con solo espacios también limpia antes de quitar foco', () => {
    const e = escenario(); e.input.value = '   '; e.input.focus();
    e.pulsar({key:'Escape'});
    assert.equal(e.input.value, ''); assert.equal(e.input.enfocado, true);
    e.pulsar({key:'Escape'}); assert.equal(e.input.enfocado, false);
});
