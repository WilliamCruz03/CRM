// Estados explícitos de escritura y consulta. Este helper nunca repite escrituras.
(() => {
    'use strict';
    const botones = new WeakSet();
    const listados = new WeakMap();
    const obtener = destino => typeof destino === 'string' ? document.getElementById(destino) : destino;

    function estadoListado(destino) {
        const contenedor = obtener(destino);
        if (!contenedor) return null;
        if (!listados.has(contenedor)) listados.set(contenedor, {guardado: false, aviso: null});
        return {contenedor, estado: listados.get(contenedor)};
    }

    window.crmGuardado = {
        enCurso(boton) { return !!boton && botones.has(boton); },
        async leerRespuesta(respuesta) {
            if (!respuesta?.headers.get('content-type')?.includes('application/json')) {
                const error = new Error('Respuesta inesperada del servidor.');
                error.status = respuesta?.status;
                throw error;
            }
            const datos = await respuesta.json();
            if (!respuesta.ok) {
                const error = new Error('No se pudo completar la solicitud.');
                error.status = respuesta.status;
                // Solo los errores de validación contienen mensajes para mostrar al usuario.
                if (respuesta.status === 422) {
                    error.errors = datos.errors;
                    error.message = datos.message || 'Revisa los campos de la captura.';
                }
                throw error;
            }
            return datos;
        },
        iniciar(boton) {
            if (!boton || botones.has(boton)) return null;
            botones.add(boton);
            const nodos = Array.from(boton.childNodes);
            const spinner = document.createElement('span');
            spinner.className = 'spinner-border spinner-border-sm me-2';
            spinner.setAttribute('aria-hidden', 'true');
            boton.disabled = true;
            boton.replaceChildren(spinner, document.createTextNode('Guardando…'));
            let confirmado = false;
            let terminado = false;
            return {
                confirmar(destino) {
                    confirmado = true;
                    const listado = estadoListado(destino);
                    if (listado) listado.estado.guardado = true;
                },
                fallo(error) {
                    const mensaje = confirmado
                        ? 'Los cambios se guardaron. Revisa el listado antes de realizar otra acción.'
                        : error?.status === 422 || error?.errors
                            ? Object.values(error.errors || {}).flat()[0] || error.message || 'Revisa los campos de la captura.'
                            : [401, 403, 419].includes(error?.status)
                                ? 'No se pudo autorizar la solicitud. Revisa tu sesión antes de continuar.'
                                : 'No pudimos confirmar el guardado. Revisa el registro antes de volver a enviarlo. Tus datos se conservan.';
                    window.mostrarToast?.(mensaje, 'warning');
                },
                terminar() {
                    if (terminado) return;
                    terminado = true;
                    boton.replaceChildren(...nodos);
                    boton.disabled = false;
                    botones.delete(boton);
                },
            };
        },
        consultaCorrecta(destino) {
            const listado = estadoListado(destino);
            if (!listado) return;
            listado.estado.guardado = false;
            listado.estado.aviso?.remove();
            listado.estado.aviso = null;
        },
        consultaFallida(destino, consultar) {
            const listado = estadoListado(destino);
            if (!listado) return;
            const {contenedor, estado} = listado;
            estado.aviso?.remove();
            const aviso = document.createElement('div');
            aviso.className = 'alert alert-warning d-flex flex-wrap align-items-center gap-2';
            aviso.setAttribute('role', 'status');
            const texto = document.createElement('span');
            texto.className = 'flex-grow-1';
            texto.textContent = estado.guardado
                ? 'Los cambios se guardaron, pero no se pudo actualizar el listado.'
                : 'No se pudo actualizar el listado. Los datos visibles corresponden a la última consulta.';
            const boton = document.createElement('button');
            boton.type = 'button';
            boton.className = 'btn btn-sm btn-outline-primary';
            boton.textContent = 'Reintentar consulta';
            boton.addEventListener('click', async () => {
                if (boton.disabled) return;
                boton.disabled = true;
                boton.textContent = 'Consultando…';
                try { await consultar(); }
                catch { /* La consulta conserva el aviso, sin volver a enviar el guardado. */ }
                finally { boton.disabled = false; boton.textContent = 'Reintentar consulta'; }
            });
            aviso.append(texto, boton);
            contenedor.before(aviso);
            estado.aviso = aviso;
        },
    };
})();
