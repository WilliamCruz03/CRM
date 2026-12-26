(() => {
    'use strict';

    window.inicializarTelefonoPedidoDirecto = ({formulario, solicitar, url, seleccionar}) => {
        if (!formulario) return null;
        const telefono = formulario.elements.telefono1;
        const panel = formulario.querySelector('[data-coincidencias-telefono]');
        const lista = panel.querySelector('[data-clientes-telefono]');
        const estado = panel.querySelector('[data-estado-telefono]');
        const aviso = panel.querySelector('[data-aviso-telefono]');
        const sugerir = panel.querySelector('[data-usar-telefono-compartido]');
        const cargando = panel.querySelector('[data-telefono-cargando]');
        const reintentar = panel.querySelector('[data-reintentar-telefono]');
        let control, demora, version = 0, sugerido = '';
        // Solo memoria de esta ventana: nunca usar esta caché para guardar clientes.
        const cache = new Map();
        const vigenciaCache = 15000;
        const numeroBase = () => telefono.value.split('*')[0];

        function recordar(numero, datos) {
            cache.delete(numero);
            cache.set(numero, {datos, hasta: Date.now() + vigenciaCache});
            if (cache.size > 20) cache.delete(cache.keys().next().value);
        }

        function cancelar() {
            clearTimeout(demora); control?.abort(); version++;
            cargando.hidden = true;
        }
        function reiniciar() {
            cancelar(); panel.hidden = true; lista.replaceChildren();
            telefono.setCustomValidity(''); sugerido = '';
            cache.clear();
        }
        function validar() {
            telefono.setCustomValidity(telefono.value && !/^[0-9]{10}\**$/.test(telefono.value)
                ? 'Ingresa exactamente 10 dígitos; los asteriscos solo pueden ir al final.' : '');
        }
        function mostrar(datos) {
            panel.hidden = false; lista.replaceChildren();
            reintentar.hidden = true; sugerir.hidden = true;
            const clientes = datos.clientes || [];
            estado.textContent = clientes.length
                ? 'Revisa si el cliente ya está registrado. Puedes seleccionarlo para usar sus datos en el pedido.'
                : 'No se encontraron clientes con este teléfono.';
            for (const cliente of clientes) {
                const boton = document.createElement('button');
                boton.type = 'button'; boton.className = 'list-group-item list-group-item-action';
                boton.disabled = !cliente.seleccionable;
                const nombre = document.createElement('strong'); nombre.className = 'd-block';
                nombre.textContent = cliente.nombre;
                const detalle = document.createElement('small'); detalle.className = 'text-muted';
                detalle.textContent = [cliente.telefono1, cliente.telefono2].filter(Boolean).join(' · ')
                    + ' · ' + cliente.estado + (!cliente.seleccionable ? ' · No seleccionable' : '');
                boton.append(nombre, detalle);
                boton.addEventListener('click', () => {
                    if (!cliente.seleccionable) return;
                    cancelar(); seleccionar(cliente);
                });
                lista.append(boton);
            }
            if (datos.total > clientes.length) {
                const mas = document.createElement('p'); mas.className = 'form-text mb-0';
                mas.textContent = `Se muestran ${clientes.length} de ${datos.total} coincidencias. Puedes buscar por nombre en el buscador principal.`;
                lista.append(mas);
            }
            sugerido = datos.telefono_sugerido || '';
            if (datos.limite_alcanzado) {
                aviso.textContent = 'El número alcanzó el límite de asteriscos del catálogo. Revisa los clientes existentes.';
            } else if (sugerido && datos.total > 0) {
                aviso.textContent = 'Este teléfono ya existe. Si corresponde a otra persona, el nuevo registro debe usar ' + sugerido + '.';
                sugerir.textContent = 'Usar ' + sugerido + ' para otra persona';
                sugerir.hidden = telefono.value === sugerido;
            } else {
                aviso.textContent = telefono.value.length < 10
                    ? 'Completa los 10 dígitos para verificar el teléfono antes de guardar.' : '';
            }
            aviso.hidden = !aviso.textContent;
        }
        async function consultar() {
            cancelar();
            if (!/^[0-9]{7,10}\**$/.test(telefono.value)) { panel.hidden = true; return; }
            const actual = ++version;
            const captura = telefono.value;
            control = new AbortController();
            const peticion = control;
            const timeout = setTimeout(() => peticion.abort('timeout'), 20000);
            panel.hidden = false; lista.replaceChildren(); cargando.hidden = false;
            aviso.hidden = true; sugerir.hidden = true; reintentar.hidden = true; estado.textContent = '';
            try {
                const destino = new URL(url, window.location.href);
                // Los asteriscos no cambian los clientes asociados a estos dígitos.
                destino.searchParams.set('telefono', numeroBase());
                const datos = await solicitar(destino, {signal: peticion.signal});
                if (actual !== version || peticion.signal.aborted || telefono.value !== captura) return;
                if (!Array.isArray(datos.clientes)) throw new Error('Respuesta no válida.');
                recordar(captura.split('*')[0], datos);
                mostrar(datos);
            } catch (error) {
                if (actual !== version || (peticion.signal.aborted && peticion.signal.reason !== 'timeout')) return;
                estado.textContent = peticion.signal.reason === 'timeout'
                    ? 'La consulta tardó demasiado. Puedes reintentar.' : 'No se pudo consultar el teléfono. Puedes reintentar.';
                reintentar.hidden = false;
            } finally {
                clearTimeout(timeout);
                if (actual === version) cargando.hidden = true;
            }
        }
        telefono.addEventListener('input', () => {
            cancelar(); validar(); panel.hidden = true;
            if (!/^[0-9]{7,10}\**$/.test(telefono.value)) return;
            const anterior = cache.get(numeroBase());
            if (anterior && anterior.hasta > Date.now()) {
                mostrar(anterior.datos);
                return;
            }
            demora = setTimeout(consultar, 300);
        });
        formulario.addEventListener('submit', validar);
        formulario.addEventListener('reset', reiniciar);
        reintentar.addEventListener('click', consultar);
        sugerir.addEventListener('click', () => {
            if (!sugerido) return;
            telefono.value = sugerido;
            telefono.dispatchEvent(new Event('input', {bubbles:true})); telefono.focus();
        });
        return {cancelar, reiniciar, mostrarConflicto(datos) {
            // El usuario puede seguir escribiendo mientras se procesa el guardado.
            // No asociar una respuesta del número anterior con la captura nueva.
            if (datos.telefono_base && datos.telefono_base !== numeroBase()) return;
            cancelar(); recordar(numeroBase(), datos); mostrar(datos); telefono.focus();
        }};
    };
})();
