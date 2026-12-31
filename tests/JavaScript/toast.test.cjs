const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const fuente = fs.readFileSync(path.join(__dirname, '../../public/js/layout_app.js'), 'utf8');
const codigo = fuente.slice(fuente.indexOf('// Toasts compartidos:'), fuente.indexOf('// Fin de toasts compartidos'));

function entorno() {
    let ahora = 0, secuencia = 0;
    const tareas = new Map(), instancias = [];
    class Elemento {
        constructor() { this.children = []; this.listeners = {}; this.style = {}; this.hidden = false; this.hover = false; }
        set innerHTML(html) {
            this.html = html;
            this.nodos = new Map();
            for (const selector of ['.crm-toast-mensaje', '.crm-toast-repeticiones', '.btn-close',
                ...(html.includes('class="progress-bar"') ? ['.progress-bar'] : ['[data-confirmar-toast]', '.crm-toast-acciones [data-bs-dismiss]'])]) {
                const hijo = new Elemento();
                hijo.parent = this;
                this.nodos.set(selector, hijo);
            }
            this.nodos.get('.crm-toast-mensaje').textContent = html.match(/class="crm-toast-mensaje">([\s\S]*?)<\/div>/)[1].replace(/<[^>]*>/g, '');
            this.nodos.get('.crm-toast-repeticiones').hidden = true;
        }
        get childElementCount() { return this.children.length; }
        get offsetWidth() { return 400; }
        setAttribute(nombre, valor) { this[nombre] = valor; }
        appendChild(hijo) { this.children.push(hijo); hijo.parent = this; }
        querySelector(selector) { return selector === ':scope > .toast-container-center'
            ? this.children.find(e => e.className === 'toast-container-center') : this.nodos?.get(selector); }
        contains(elemento) { return elemento === this || elemento?.parent === this; }
        matches() { return this.hover; }
        focus() { documento.activeElement = this; }
        addEventListener(tipo, fn, opciones = {}) { (this.listeners[tipo] ||= []).push({fn, once: opciones.once}); }
        emitir(tipo, datos = {}) {
            for (const evento of [...(this.listeners[tipo] || [])]) {
                if (evento.once) this.listeners[tipo] = this.listeners[tipo].filter(x => x !== evento);
                evento.fn(datos);
            }
        }
        remove() { if (this.parent) this.parent.children = this.parent.children.filter(e => e !== this); }
    }
    const documento = {body: new Elemento(), activeElement: null, createElement: () => new Elemento()};
    const setTimeout = (fn, demora) => { tareas.set(++secuencia, {fn, momento: ahora + demora}); return secuencia; };
    class Toast {
        constructor(elemento, opciones) { this.elemento = elemento; this.opciones = opciones; instancias.push(this); }
        show() { this.elemento.emitir('shown.bs.toast'); }
        hide() {
            if (this.cerrando) return;
            this.cerrando = true;
            this.elemento.emitir('hide.bs.toast');
            setTimeout(() => this.elemento.emitir('hidden.bs.toast'), 10);
        }
        dispose() { this.liberado = true; }
    }
    const window = {};
    vm.runInNewContext(codigo, {window, document: documento, bootstrap: {Toast}, performance: {now: () => ahora},
        setTimeout, clearTimeout: id => tareas.delete(id), console});
    function avanzar(ms) {
        const fin = ahora + ms;
        while (true) {
            const siguiente = [...tareas].filter(([, t]) => t.momento <= fin).sort((a, b) => a[1].momento - b[1].momento)[0];
            if (!siguiente) break;
            const [id, tarea] = siguiente;
            tareas.delete(id); ahora = tarea.momento; tarea.fn();
        }
        ahora = fin;
    }
    return {window, documento, instancias, avanzar, Elemento, tareas,
        avisar: (...args) => window.mostrarToast(...args),
        visibles: () => documento.body.querySelector(':scope > .toast-container-center')?.children || [],
    };
}

test('conserva mostrarToast y presenta info con su propio título e icono', () => {
    const e = entorno();
    e.avisar('Consulta disponible.', 'info');
    const aviso = e.visibles()[0];
    assert.match(aviso.className, /crm-toast-info/);
    assert.match(aviso.html, /Información/);
    assert.match(aviso.html, /bi-info-circle/);
    assert.equal(aviso.role, 'status');
    assert.equal(e.instancias[0].opciones.autohide, false);
});

test('agrupa avisos iguales recientes, incrementa el contador y renueva su tiempo', () => {
    const e = entorno();
    e.avisar('Cliente registrado.'); e.avanzar(2000); e.avisar('Cliente registrado.');
    assert.equal(e.visibles().length, 1);
    const contador = e.visibles()[0].querySelector('.crm-toast-repeticiones');
    assert.equal(contador.textContent, '×2'); assert.equal(contador.hidden, false);
    e.avanzar(3000); assert.equal(e.visibles().length, 1);
    e.avanzar(600); assert.equal(e.visibles().length, 0);
    assert.equal(e.instancias[0].liberado, true);
});

test('no agrupa mensajes distintos ni el mismo texto con diferente tipo', () => {
    const e = entorno();
    e.avisar('Revisa la captura.', 'warning'); e.avisar('Revisa la captura.', 'danger'); e.avisar('Otra captura.', 'warning');
    assert.equal(e.visibles().length, 3);
    assert.equal(new Set(e.visibles().map(x => x.id)).size, 3);
});

test('pausa barra y cierre al pasar el cursor y reanuda solo el tiempo pendiente', () => {
    const e = entorno(); e.avisar('Guardado.'); e.avanzar(1000);
    const aviso = e.visibles()[0], barra = aviso.querySelector('.progress-bar');
    aviso.emitir('mouseenter');
    assert.match(barra.style.transform, /^scaleX\(0\.714/);
    assert.equal(barra.style.transition, 'none');
    e.avanzar(20000); assert.equal(e.visibles().length, 1);
    aviso.emitir('mouseleave');
    assert.equal(barra.style.transition, 'transform 2500ms linear');
    e.avanzar(2400); assert.equal(e.visibles().length, 1);
    e.avanzar(120); assert.equal(e.visibles().length, 0);
});

test('el foco y el cursor mantienen pausas independientes; moverse dentro no reanuda', () => {
    const e = entorno(); e.avisar('Revisa los datos.', 'warning');
    const aviso = e.visibles()[0];
    aviso.emitir('mouseenter'); aviso.emitir('focusin'); aviso.emitir('mouseleave');
    aviso.emitir('focusout', {relatedTarget: aviso.querySelector('.btn-close')});
    e.avanzar(30000); assert.equal(e.visibles().length, 1);
    aviso.emitir('focusout', {relatedTarget: null});
    e.avanzar(7010); assert.equal(e.visibles().length, 0);
});

test('las confirmaciones no se agrupan ni se cierran solas, y conservan ambos callbacks', () => {
    const e = entorno(); let aceptados = 0, cerrados = 0;
    const confirmacion = {aceptar: () => aceptados++, cerrar: () => cerrados++};
    e.avisar('¿Confirmas?', 'warning', confirmacion); e.avisar('¿Confirmas?', 'warning', confirmacion);
    assert.equal(e.visibles().length, 2);
    e.avanzar(60000); assert.equal(cerrados, 0);
    const aceptar = e.visibles()[0].querySelector('[data-confirmar-toast]');
    aceptar.emitir('click'); aceptar.emitir('click');
    assert.equal(aceptados, 1);
    e.avanzar(10); assert.equal(cerrados, 1);
    e.instancias[1].hide(); e.avanzar(10);
    assert.equal(aceptados, 1); assert.equal(cerrados, 2);
});

test('conserva el contenedor de la confirmación y no lo mezcla con avisos generales', () => {
    const e = entorno(), destino = new e.Elemento();
    e.avisar('Confirmación local', 'warning', {contenedor: destino, aceptar() {}, cerrar() {}});
    assert.equal(destino.children[0].children.length, 1);
    assert.equal(e.visibles().length, 0);
});

test('los errores duran más que los éxitos y los mensajes largos tienen un límite de 15 segundos', () => {
    const e = entorno();
    e.avisar('Guardado.'); e.avisar('Falló la consulta.', 'danger'); e.avisar('Texto '.repeat(1000), 'info');
    e.avanzar(3510); assert.equal(e.visibles().length, 2);
    e.avanzar(4500); assert.equal(e.visibles().length, 1);
    e.avanzar(7000); assert.equal(e.visibles().length, 0);
});

test('cerrar un aviso antiguo no elimina el grupo nuevo del mismo mensaje', () => {
    const e = entorno(); e.avisar('Error de consulta.', 'danger'); e.avanzar(6500);
    e.avisar('Error de consulta.', 'danger'); assert.equal(e.visibles().length, 2);
    e.avanzar(1600); assert.equal(e.visibles().length, 1);
    e.avisar('Error de consulta.', 'danger'); assert.equal(e.visibles().length, 1);
    assert.equal(e.visibles()[0].querySelector('.crm-toast-repeticiones').textContent, '×2');
});
