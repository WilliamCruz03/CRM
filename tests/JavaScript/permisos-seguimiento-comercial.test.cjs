const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

const fuente = fs.readFileSync(path.join(__dirname, '../../resources/views/seguridad/permisos/partials/modal-editar-permisos.blade.php'), 'utf8');
// Comprobar también la sintaxis de todo el script real del modal.
for (const [,script] of fuente.matchAll(/<script\b[^>]*>([\s\S]*?)<\/script>/g)) new vm.Script(script);
const mostrar = fuente.slice(fuente.indexOf('function setupMostrarDependencia('), fuente.indexOf('// ACTUALIZAR INFORMACIÓN DE PERFILES'));
const seguimiento = fuente.slice(fuente.indexOf('function setupSeguimientoComercialDependencias('), fuente.indexOf('function actualizarInfoPerfilesPermisos('));

function configurar() {
    const elementos = new Map();
    for (const accion of ['mostrar','ver','crear']) elementos.set(`permiso_ventas_seguimiento_comercial_${accion}`, {
        checked:false, dataset:{}, eventos:[],
        addEventListener(tipo, fn) { this.eventos.push(fn); },
        dispatchEvent() { for (const fn of this.eventos) fn.call(this); },
    });
    const contexto = {document:{getElementById:id=>elementos.get(id)}, Event};
    vm.createContext(contexto); vm.runInContext(mostrar + seguimiento, contexto);
    contexto.setupSeguimientoComercialDependencias();
    return {contexto, elemento:accion=>elementos.get(`permiso_ventas_seguimiento_comercial_${accion}`),
        cambiar(accion, valor) { const el=this.elemento(accion); el.checked=valor; el.dispatchEvent(new Event('change')); }};
}

test('Contactar activa Ver y Mostrar; quitar Ver quita Contactar', () => {
    const e = configurar(); e.cambiar('crear',true);
    assert.equal(e.elemento('ver').checked,true); assert.equal(e.elemento('mostrar').checked,true);
    e.cambiar('ver',false);
    assert.equal(e.elemento('crear').checked,false); assert.equal(e.elemento('mostrar').checked,false);
});

test('Mostrar/Ocultar desactivado limpia las acciones y abrir varias veces no duplica listeners', () => {
    const e = configurar(); e.cambiar('crear',true);
    const total = e.elemento('crear').eventos.length;
    e.contexto.setupSeguimientoComercialDependencias();
    assert.equal(e.elemento('crear').eventos.length,total);
    e.cambiar('mostrar',false);
    assert.equal(e.elemento('ver').checked,false); assert.equal(e.elemento('crear').checked,false);
});
