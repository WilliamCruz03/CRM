const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const fuente = fs.readFileSync(path.join(__dirname, '../../public/js/layout_app.js'), 'utf8');
const codigo = fuente.slice(fuente.indexOf('// Filtros compartidos de teclado'), fuente.indexOf('// Fin de filtros compartidos'));

function entorno() {
    const avisos = [], handlers = {}, window = {mostrarToast: (...args) => avisos.push(args)};
    vm.runInNewContext(codigo, {window, document: {addEventListener: (nombre, fn) => { handlers[nombre] = fn; }}});
    function campo(valor, funcion, atributo = 'onkeydown') {
        return {value: valor, selectionStart: valor.length, selectionEnd: valor.length, selectionDirection: 'none',
            matches: () => true, getAttribute: nombre => nombre === atributo ? `return window.${funcion}(event)` : null,
            setSelectionRange(inicio, fin) { this.selectionStart = inicio; this.selectionEnd = fin; }};
    }
    return {window, avisos, campo, contenido(input, opciones = {}) { handlers[opciones.type || 'input']({target: input, ...opciones}); }};
}

test('Ctrl/Meta V y un teléfono válido pegado no generan advertencias', () => {
    const e = entorno();
    for (const modificador of ['ctrlKey', 'metaKey']) {
        assert.equal(e.window.soloNumeros({key: 'v', [modificador]: true, preventDefault() { assert.fail(); }}), true);
    }
    const input = e.campo('4831109033', 'soloNumeros');
    e.contenido(input);
    assert.equal(input.value, '4831109033'); assert.equal(e.avisos.length, 0);
});

test('soloNumeros elimina letras pegadas y conserva signos permitidos y asterisco', () => {
    const e = entorno(), input = e.campo('+52 483-110.9033*abc', 'soloNumeros');
    e.contenido(input);
    assert.equal(input.value, '+52 483-110.9033*'); assert.equal(e.avisos.length, 1);
});

test('soloLetras elimina números pegados y conserva nombres con tildes, ñ y diéresis', () => {
    const e = entorno(), input = e.campo('William1 ÁNGEL2 Muñoz Ü.*', 'soloLetras', 'onkeypress');
    e.contenido(input);
    assert.equal(input.value, 'William ÁNGEL Muñoz Ü.*'); assert.equal(e.avisos.length, 1);
});

test('bloquea caracteres incorrectos al escribir y permite navegación y atajos', () => {
    const e = entorno();
    for (const [funcion, key] of [['soloLetras', '1'], ['soloNumeros', 'a']]) {
        let bloqueado = false;
        assert.equal(e.window[funcion]({key, preventDefault() { bloqueado = true; }}), false);
        assert.equal(bloqueado, true);
        for (const key of ['Backspace', 'Delete', 'ArrowLeft', 'Tab', 'Enter', 'Escape', 'Dead']) {
            assert.equal(e.window[funcion]({key, preventDefault() { assert.fail(); }}), true);
        }
        for (const key of ['a', 'c', 'v', 'x', 'z', 'y']) {
            assert.equal(e.window[funcion]({key, ctrlKey: true, preventDefault() { assert.fail(); }}), true);
        }
    }
});

test('restaura la posición del cursor después de limpiar una inserción intermedia', () => {
    const e = entorno(), input = e.campo('Wi1lliam', 'soloLetras');
    input.selectionStart = input.selectionEnd = 3;
    e.contenido(input);
    assert.equal(input.value, 'William'); assert.equal(input.selectionStart, 2);
});

test('respeta composición y filtra al terminar, sin modificar campos sin validador', () => {
    const e = entorno(), input = e.campo('Ángel1', 'soloLetras');
    e.contenido(input, {isComposing: true}); assert.equal(input.value, 'Ángel1');
    e.contenido(input, {type: 'compositionend'}); assert.equal(input.value, 'Ángel');
    const libre = e.campo('William1', 'otroHelper');
    e.contenido(libre); assert.equal(libre.value, 'William1');
});

test('autocompletado y campos con oninput usan el mismo filtro', () => {
    const e = entorno(), input = e.campo('483a1109033', 'soloNumeros', 'oninput');
    e.contenido(input, {type: 'change'}); assert.equal(input.value, '4831109033');
    input.value = '123b';
    e.window.soloNumeros({type: 'input', target: input}); assert.equal(input.value, '123');
});
