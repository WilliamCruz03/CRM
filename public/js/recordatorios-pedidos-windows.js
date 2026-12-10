(() => {
    const panel = document.getElementById('recordatoriosPedidosWindows');
    if (!panel) return;

    const clave = `crm_sobre_pedido_windows_${panel.dataset.usuario}_${panel.dataset.sucursal}`;
    const estado = panel.querySelector('[data-estado-notificaciones]');
    const activar = panel.querySelector('[data-activar-notificaciones]');
    const probar = panel.querySelector('[data-probar-notificaciones]');
    const desactivar = panel.querySelector('[data-desactivar-notificaciones]');
    const intervalo = 30 * 60 * 1000;
    let consultando = false;
    let aviso;

    const compatible = () => window.isSecureContext && 'Notification' in window && !!navigator.locks;
    const habilitado = () => localStorage.getItem(clave) === '1';

    function actualizarEstado() {
        try {
            const disponible = compatible();
            const activo = disponible && habilitado() && Notification.permission === 'granted';
            activar.disabled = !disponible || activo || Notification.permission === 'denied';
            probar.disabled = !activo;
            desactivar.disabled = !habilitado();
            estado.textContent = !window.isSecureContext
                ? 'Para activar los avisos, accede mediante HTTPS con un certificado válido (localhost permite pruebas locales).'
                : !disponible ? 'Este navegador no admite los recordatorios. Utiliza una versión actual de Chrome, Edge o Brave.'
                : Notification.permission === 'denied' ? 'Notificaciones bloqueadas. Revisa los permisos de este sitio en tu navegador.'
                : activo ? 'Avisos activados: consulta de inventario cada 30 minutos en tu sucursal.'
                : 'Recordatorios desactivados. Pulsa Activar notificaciones para permitirlos.';
        } catch {
            activar.disabled = probar.disabled = desactivar.disabled = true;
            estado.textContent = 'El navegador no permite guardar la configuración. Revisa el almacenamiento de este sitio.';
        }
    }

    function mostrarAviso(mensaje, etiqueta) {
        const notificacion = new Notification('CRM · Pedidos con anticipo', {
            body: mensaje, icon: panel.dataset.icono, tag: etiqueta, renotify: true,
        });
        aviso = notificacion;
        notificacion.onclick = () => {
            window.focus();
            window.location.assign(panel.dataset.destino);
            notificacion.close();
        };
    }

    async function comprobarPendientes() {
        if (consultando || !compatible() || Notification.permission !== 'granted') return;
        try {
            if (!habilitado()) return;
            if (Number(panel.dataset.sucursal) <= 0) return;
            const consultaReciente = () => Date.now() - Number(localStorage.getItem(`${clave}_inventario_consulta`) || 0) < intervalo;
            if (consultaReciente()) return;
            consultando = true;
            await navigator.locks.request(clave, { ifAvailable: true }, async bloqueo => {
                if (!bloqueo || consultaReciente() || !habilitado()) return;
                localStorage.setItem(`${clave}_inventario_consulta`, String(Date.now()));
                const respuesta = await fetch(panel.dataset.consulta, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    cache: 'no-store', signal: AbortSignal.timeout(15000),
                });
                if (!respuesta?.ok) return;
                const datos = await respuesta.json();
                if (!Number.isInteger(datos.pendientes)
                    || datos.pendientes < 0 || !habilitado() || Notification.permission !== 'granted') return;
                if (datos.pendientes > 0) {
                    const detalle = datos.pendientes <= 2 && Array.isArray(datos.folios) && datos.folios.length
                        ? datos.folios.join('\n')
                        : `PEDIDOS CON INVENTARIO: ${datos.por_entregar} por entregar y ${datos.parciales} por entregar parcialmente.`;
                    mostrarAviso(`${detalle}\nRevisa los pedidos y completa la venta.`, `${clave}_inventario`);
                }
            });
        } catch {
            // Una consulta fallida se reintenta tras el intervalo, sin interrumpir el trabajo del usuario.
        } finally {
            consultando = false;
        }
    }

    activar.addEventListener('click', async () => {
        if (!compatible()) return;
        activar.disabled = true;
        try {
            const permiso = await Notification.requestPermission();
            if (permiso === 'granted') {
                localStorage.setItem(clave, '1');
                window.mostrarToast?.('Notificaciones de Windows activadas en este navegador.', 'success');
                comprobarPendientes();
            }
        } catch {
            window.mostrarToast?.('No se pudieron activar las notificaciones. Revisa los permisos del navegador.', 'warning');
        } finally {
            actualizarEstado();
        }
    });

    desactivar.addEventListener('click', () => {
        try {
            localStorage.removeItem(clave);
            aviso?.close();
            window.mostrarToast?.('Recordatorios desactivados en este navegador.', 'success');
        } catch {
            window.mostrarToast?.('No se pudo guardar la configuración.', 'warning');
        }
        actualizarEstado();
    });

    probar.addEventListener('click', () => {
        try {
            if (compatible() && habilitado() && Notification.permission === 'granted') {
                mostrarAviso('Los recordatorios están activados. Pulsa este aviso para abrir el modulo Sobre pedido.', `${clave}_prueba`);
            }
        } catch {
            window.mostrarToast?.('No se pudo mostrar el aviso. Revisa la configuración de notificaciones de Windows.', 'warning');
        }
    });

    document.getElementById('configuracionNotificacionesWindows').addEventListener('show.bs.modal', actualizarEstado);
    window.addEventListener('storage', evento => {
        if (evento.key === clave) actualizarEstado();
    });
    window.addEventListener('focus', comprobarPendientes);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) comprobarPendientes(); });
    actualizarEstado();
    comprobarPendientes();
    setInterval(comprobarPendientes, intervalo);
})();
