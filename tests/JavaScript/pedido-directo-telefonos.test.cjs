const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');

class Elemento {
    constructor() { this.value=''; this.hidden=true; this.children=[]; this.listeners={}; this.nodos=new Map(); this.textContent=''; this.disabled=false; }
    querySelector(clave) { if(!this.nodos.has(clave)) this.nodos.set(clave,new Elemento()); return this.nodos.get(clave); }
    addEventListener(nombre,fn) { (this.listeners[nombre] ||= []).push(fn); }
    async dispatchEvent(evento) { for(const fn of this.listeners[evento.type] || []) await fn(evento); }
    setCustomValidity(texto) { this.error=texto; }
    focus() { this.enfocado=true; }
    replaceChildren() { this.children=[]; }
    append(...nodos) { this.children.push(...nodos); }
}

function preparar(solicitarEspecial) {
    const formulario=new Elemento(), telefono=new Elemento(), consultas=[], seleccionados=[], timers=new Map();
    formulario.elements={telefono1:telefono};
    let contador=0, ahora=1000, respuesta={clientes:[],total:0,telefono_sugerido:null};
    const window={location:{href:'http://localhost/pedido'}};
    vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../../public/js/pedido-directo-telefonos.js'),'utf8'),{
        window, document:{createElement:()=>new Elemento()}, URL, AbortController, Event, Date:{now:()=>ahora},
        setTimeout(fn,ms) { timers.set(++contador,{fn,ms});return contador; },clearTimeout:id=>timers.delete(id),
    });
    const api=window.inicializarTelefonoPedidoDirecto({formulario,url:'/clientes/telefonos',seleccionar:c=>seleccionados.push(c),
        solicitar:async(url,opciones)=>{consultas.push(String(url));return solicitarEspecial ? solicitarEspecial(url,opciones) : respuesta;}});
    const panel=formulario.querySelector('[data-coincidencias-telefono]');
    return {api,formulario,telefono,panel,consultas,seleccionados,
        el:selector=>panel.querySelector(selector), respuesta:datos=>{respuesta=datos;}, avanzar:ms=>{ahora+=ms;},
        async escribir(valor) { telefono.value=valor;await telefono.dispatchEvent(new Event('input')); },
        async consultar() { for(const [id,t] of [...timers]) if(t.ms===300){timers.delete(id);await t.fn();} },
    };
}

const cliente={id:1,nombre:'ANA PEREZ LOPEZ',telefono1:'4831109033',telefono2:null,estado:'CLIENTE',seleccionable:true};

test('consulta desde siete dígitos con debounce y muestra nombre completo seleccionable',async()=>{
    const e=preparar();e.respuesta({clientes:[cliente],total:1,telefono_sugerido:null});
    await e.escribir('483110');await e.consultar();assert.equal(e.consultas.length,0);
    await e.escribir('4831109');assert.equal(e.consultas.length,0);await e.consultar();
    assert.equal(e.consultas.length,1);assert.match(e.consultas[0],/telefono=4831109/);
    const fila=e.el('[data-clientes-telefono]').children[0];
    assert.equal(fila.children[0].textContent,'ANA PEREZ LOPEZ');
    await fila.dispatchEvent(new Event('click'));assert.equal(e.seleccionados[0].id,1);
});

test('valida diez dígitos nacionales y solo permite asteriscos al final',async()=>{
    const e=preparar();
    for(const valor of ['4831109','524831109033','+524831109033','48311*9033']) {
        await e.escribir(valor);assert.notEqual(e.telefono.error,'');
    }
    for(const valor of ['4831109033','4831109033*','4831109033***']) {
        await e.escribir(valor);assert.equal(e.telefono.error,'');
    }
});

test('conflicto de guardado conserva campos y ofrece el sufijo consecutivo sin guardar automáticamente',async()=>{
    const e=preparar();await e.escribir('4831109033*');
    e.api.mostrarConflicto({clientes:[cliente],total:1,telefono_sugerido:'4831109033**',limite_alcanzado:false});
    assert.equal(e.telefono.value,'4831109033*');assert.equal(e.panel.hidden,false);
    assert.match(e.el('[data-aviso-telefono]').textContent,/4831109033\*\*/);
    await e.el('[data-usar-telefono-compartido]').dispatchEvent(new Event('click'));
    assert.equal(e.telefono.value,'4831109033**');assert.equal(e.telefono.error,'');
    assert.equal(e.seleccionados.length,0);
});

test('clientes inactivos no se seleccionan y reset retira las coincidencias',async()=>{
    const e=preparar();e.api.mostrarConflicto({clientes:[{...cliente,estado:'BAJA',seleccionable:false}],total:1,telefono_sugerido:'4831109033*'});
    const fila=e.el('[data-clientes-telefono]').children[0];assert.equal(fila.disabled,true);
    await fila.dispatchEvent(new Event('click'));assert.equal(e.seleccionados.length,0);
    await e.formulario.dispatchEvent(new Event('reset'));assert.equal(e.panel.hidden,true);
    assert.equal(e.el('[data-clientes-telefono]').children.length,0);
});

test('una respuesta anterior no reaparece después de borrar el teléfono',async()=>{
    let resolver;
    const e=preparar(()=>new Promise(resolve=>{resolver=resolve;}));
    await e.escribir('4831109033');const pendiente=e.consultar();
    await e.escribir('');resolver({clientes:[cliente],total:1});await pendiente;
    assert.equal(e.panel.hidden,true);assert.equal(e.el('[data-clientes-telefono]').children.length,0);
});

test('error de conexión permite reintentar sin borrar el número',async()=>{
    let fallo=true;
    const e=preparar(()=>{if(fallo)throw Error('Sin conexión');return {clientes:[cliente],total:1};});
    await e.escribir('4831109033');await e.consultar();
    assert.equal(e.el('[data-reintentar-telefono]').hidden,false);
    fallo=false;await e.el('[data-reintentar-telefono]').dispatchEvent(new Event('click'));
    assert.equal(e.telefono.value,'4831109033');assert.equal(e.el('[data-reintentar-telefono]').hidden,true);
    assert.equal(e.el('[data-clientes-telefono]').children.length,1);
});

test('reutiliza coincidencias al agregar asteriscos y limpiar el formulario descarta la caché',async()=>{
    const e=preparar();
    e.respuesta({clientes:[cliente],total:1,telefono_sugerido:'4831109033*'});
    await e.escribir('4831109033');await e.consultar();assert.equal(e.consultas.length,1);
    await e.escribir('4831109033*');await e.consultar();
    assert.equal(e.consultas.length,1);assert.equal(e.panel.hidden,false);
    assert.equal(e.el('[data-usar-telefono-compartido]').hidden,true);
    await e.escribir('4831109033');await e.consultar();assert.equal(e.consultas.length,1);
    await e.formulario.dispatchEvent(new Event('reset'));
    await e.escribir('4831109033');await e.consultar();assert.equal(e.consultas.length,2);
});

test('la caché caduca y una respuesta de otro teléfono no contamina la captura actual',async()=>{
    const e=preparar();e.respuesta({clientes:[cliente],total:1,telefono_sugerido:'4831109033*'});
    await e.escribir('4831109033');await e.consultar();assert.equal(e.consultas.length,1);
    e.avanzar(16000);
    await e.escribir('4831109033*');await e.consultar();assert.equal(e.consultas.length,2);
    await e.escribir('7711234567');
    e.api.mostrarConflicto({telefono_base:'4831109033',clientes:[cliente],total:1,telefono_sugerido:'4831109033**'});
    assert.equal(e.panel.hidden,true);
    assert.equal(e.telefono.value,'7711234567');
});
