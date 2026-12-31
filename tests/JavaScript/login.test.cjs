const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const vista = fs.readFileSync(path.join(__dirname, '../../resources/views/auth/login.blade.php'), 'utf8');
const codigo = [...vista.matchAll(/<script>([\s\S]*?)<\/script>/g)].at(-1)[1];

function entorno() {
    class Elemento {
        constructor() { this.listeners = {}; this.disabled = false; this.childNodes = []; this.value = ''; }
        addEventListener(tipo, fn) { this.listeners[tipo] = fn; }
        setAttribute(nombre, valor) { this[nombre] = valor; }
        replaceChildren(...nodos) { this.childNodes = nodos; }
        querySelector() { return this.icono; }
        emitir(tipo, evento) { this.listeners[tipo]?.call(this, evento); }
    }
    const formulario = new Elemento(), usuario = new Elemento(), password = new Elemento();
    const ingresar = new Elemento(), mostrar = new Elemento(), eventosVentana = {};
    const original = [{className: 'bi bi-box-arrow-in-right'}, {textContent: 'Ingresar'}];
    ingresar.childNodes = original;
    mostrar.icono = {}; password.type = 'password';
    usuario.value = 'USUARIO PRUEBA'; password.value = 'TextoDePrueba123';
    formulario.valido = true; formulario.checkValidity = () => formulario.valido;
    vm.runInNewContext(codigo, {
        window: {addEventListener: (tipo, fn) => { eventosVentana[tipo] = fn; }},
        document: {
            addEventListener: (tipo, fn) => { if (tipo === 'DOMContentLoaded') fn(); },
            getElementById: id => ({formLogin: formulario, usuario, password, btnIngresar: ingresar, togglePasswordBtn: mostrar}[id]),
            createElement: () => new Elemento(), createTextNode: texto => ({textContent: texto}),
        },
    });
    function enviar(defaultPrevented = false) {
        const evento = {defaultPrevented, preventDefault() { this.defaultPrevented = true; }};
        formulario.emitir('submit', evento);
        return evento;
    }
    return {formulario, usuario, password, ingresar, mostrar, original, enviar, eventosVentana};
}

test('el primer envío conserva el POST nativo, muestra Ingresando y mantiene las credenciales habilitadas', () => {
    const e = entorno();
    assert.equal(e.enviar().defaultPrevented, false);
    assert.equal(e.ingresar.disabled, true);
    assert.equal(e.ingresar.childNodes[1].textContent, 'Ingresando…');
    assert.equal(e.usuario.disabled, false); assert.equal(e.password.disabled, false);
    assert.equal(e.usuario.value, 'USUARIO PRUEBA'); assert.equal(e.password.value, 'TextoDePrueba123');
});

test('bloquea un segundo envío mientras el primero sigue en curso', () => {
    const e = entorno(); e.enviar();
    assert.equal(e.enviar().defaultPrevented, true);
});

test('un formulario inválido o un envío cancelado no deja el botón bloqueado', () => {
    const e = entorno(); e.formulario.valido = false; e.enviar();
    assert.equal(e.ingresar.disabled, false);
    e.formulario.valido = true; e.enviar(true);
    assert.equal(e.ingresar.childNodes[0], e.original[0]);
    assert.equal(e.ingresar.disabled, false);
});

test('volver desde la caché del navegador restaura el botón y permite un nuevo envío', () => {
    const e = entorno(); e.enviar(); e.eventosVentana.pageshow({persisted: true});
    assert.equal(e.ingresar.disabled, false);
    assert.equal(e.ingresar.childNodes[0], e.original[0]);
    assert.equal(e.enviar().defaultPrevented, false);
});

test('la carga inicial no desbloquea un envío que ya esté en curso', () => {
    const e = entorno(); e.enviar(); e.eventosVentana.pageshow({persisted: false});
    assert.equal(e.ingresar.disabled, true);
});

test('mostrar y ocultar conserva la contraseña y actualiza el icono y el título', () => {
    const e = entorno(); e.mostrar.emitir('click');
    assert.equal(e.password.type, 'text'); assert.equal(e.mostrar.title, 'Ocultar contraseña');
    assert.equal(e.mostrar['aria-pressed'], 'true'); assert.equal(e.mostrar.icono.className, 'bi bi-eye-slash');
    e.mostrar.emitir('click');
    assert.equal(e.password.type, 'password'); assert.equal(e.mostrar.title, 'Mostrar contraseña');
    assert.equal(e.password.value, 'TextoDePrueba123');
});

test('conserva ruta relativa, POST, CSRF y los nombres originales de los campos', () => {
    assert.match(vista, /method="POST" action="\{\{ route\('login', \[\], false\) \}\}"/);
    assert.match(vista, /@csrf/);
    assert.match(vista, /name="usuario" autocomplete="username"/);
    assert.match(vista, /name="password" autocomplete="current-password"/);
    assert.match(vista, /id="togglePasswordBtn"/);
});
