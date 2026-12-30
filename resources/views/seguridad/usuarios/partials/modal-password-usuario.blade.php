<div class="modal fade" id="modalCambiarPasswordUsuario" tabindex="-1"
    data-url="{{ route('seguridad.usuarios.password.edit', ['id' => '__ID__'], false) }}">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" novalidate>
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="bi bi-key me-2"></i>Cambiar contraseña</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" title="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="fw-semibold text-break" data-usuario-password></p>
                <div class="text-muted small mb-3" data-cargando-password hidden>
                    <span class="spinner-border spinner-border-sm text-primary me-2" role="status"></span>Cargando contraseña…
                </div>
                <label for="passwordUsuarioActual" class="form-label">Nueva contraseña</label>
                <div class="input-group">
                    <input id="passwordUsuarioActual" name="passw" type="password" class="form-control"
                        autocomplete="new-password" minlength="3" maxlength="30" required disabled>
                    <button type="button" class="btn btn-outline-secondary" data-mostrar-password="passwordUsuarioActual" title="Mostrar contraseña" disabled>
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
                <label for="passwordUsuarioConfirmacion" class="form-label mt-3">Confirmar contraseña</label>
                <div class="input-group">
                    <input id="passwordUsuarioConfirmacion" name="passw_confirmation" type="password" class="form-control"
                        autocomplete="new-password" minlength="3" maxlength="30" required disabled>
                    <button type="button" class="btn btn-outline-secondary" data-mostrar-password="passwordUsuarioConfirmacion" title="Mostrar contraseña" disabled>
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
                <button type="button" class="btn btn-sm btn-outline-primary mt-3" data-reintentar-password hidden>Reintentar consulta</button>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary" disabled>Guardar contraseña</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
(() => {
    const modal = document.getElementById('modalCambiarPasswordUsuario');
    if (!modal) return;
    const form = modal.querySelector('form');
    const campo = form.elements.passw;
    const confirmacion = form.elements.passw_confirmation;
    const guardar = form.querySelector('[type="submit"]');
    const botonesMostrar = form.querySelectorAll('[data-mostrar-password]');
    const cargando = form.querySelector('[data-cargando-password]');
    const reintentar = form.querySelector('[data-reintentar-password]');
    const usuario = form.querySelector('[data-usuario-password]');
    let url = '';
    let consulta;
    let version = 0;
    let guardando = false;

    function bloquearCampos(bloquear) {
        [campo, confirmacion, guardar, ...botonesMostrar].forEach(elemento => elemento.disabled = bloquear);
    }

    function limpiarContrasenas() {
        [campo, confirmacion].forEach(elemento => {
            elemento.value = '';
            elemento.type = 'password';
        });
        botonesMostrar.forEach(boton => {
            boton.title = 'Mostrar contraseña';
            boton.querySelector('i').className = 'bi bi-eye';
        });
        bloquearCampos(true);
    }

    async function solicitar(opciones = {}) {
        const respuesta = await fetch(url, {
            cache: 'no-store', ...opciones,
            headers: {
                Accept: 'application/json', 'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
        });
        if (!respuesta) throw new Error('No se recibió respuesta del servidor.');
        const datos = await respuesta.json().catch(() => null);
        if (!respuesta.ok || !datos) {
            const mensaje = respuesta.status < 500
                ? (Object.values(datos?.errors || {})[0]?.[0] || datos?.message) : null;
            const error = new Error(mensaje || 'No se pudo completar la solicitud. Intenta nuevamente.');
            error.status = respuesta.status;
            if (respuesta.status === 422) error.errors = datos?.errors;
            throw error;
        }
        return datos;
    }

    async function cargar() {
        const actual = ++version;
        consulta?.abort();
        consulta = new AbortController();
        limpiarContrasenas();
        usuario.textContent = '';
        reintentar.hidden = true;
        cargando.hidden = false;
        try {
            const datos = await solicitar({signal: consulta.signal});
            if (actual !== version) return;
            usuario.textContent = `${datos.nombre} (${datos.usuario})`;
            campo.value = datos.password ?? '';
            confirmacion.value = campo.value;
            bloquearCampos(false);
        } catch (error) {
            if (actual !== version || error.name === 'AbortError') return;
            reintentar.hidden = false;
            window.mostrarToast?.(error.message, 'warning');
        } finally {
            if (actual === version) cargando.hidden = true;
        }
    }

    modal.addEventListener('show.bs.modal', event => {
        const id = event.relatedTarget?.dataset.usuarioId;
        if (!id || !/^\d+$/.test(id)) {
            event.preventDefault();
            window.mostrarToast?.('No se encontró el usuario.', 'warning');
            return;
        }
        url = modal.dataset.url.replace('__ID__', encodeURIComponent(id));
        cargar();
    });
    modal.addEventListener('hide.bs.modal', event => {
        if (guardando) event.preventDefault();
    });
    modal.addEventListener('hidden.bs.modal', () => {
        ++version;
        consulta?.abort();
        limpiarContrasenas();
        usuario.textContent = '';
        url = '';
    });
    reintentar.addEventListener('click', cargar);
    botonesMostrar.forEach(boton => boton.addEventListener('click', () => {
        const elemento = document.getElementById(boton.dataset.mostrarPassword);
        const visible = elemento.type === 'password';
        elemento.type = visible ? 'text' : 'password';
        boton.title = visible ? 'Ocultar contraseña' : 'Mostrar contraseña';
        boton.querySelector('i').className = visible ? 'bi bi-eye-slash' : 'bi bi-eye';
    }));
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (guardar.disabled || guardando) return;
        if (campo.value.length < 3 || campo.value.length > 30) {
            window.mostrarToast?.('La contraseña debe tener entre 3 y 30 caracteres.', 'warning');
            campo.focus();
            return;
        }
        if (campo.value !== confirmacion.value) {
            window.mostrarToast?.('Las contraseñas no coinciden.', 'warning');
            confirmacion.focus();
            return;
        }
        const estadoGuardado = window.crmGuardado.iniciar(guardar);
        if (!estadoGuardado) return;
        guardando = true;
        bloquearCampos(true);
        form.querySelectorAll('[data-bs-dismiss]').forEach(boton => boton.disabled = true);
        try {
            const datos = await solicitar({method: 'PATCH', body: JSON.stringify({passw: campo.value, passw_confirmation: confirmacion.value})});
            estadoGuardado.confirmar();
            guardando = false;
            bootstrap.Modal.getOrCreateInstance(modal).hide();
            window.mostrarToast?.(datos.message, 'success');
        } catch (error) {
            estadoGuardado.fallo(error);
            bloquearCampos(false);
        } finally {
            guardando = false;
            estadoGuardado.terminar();
            form.querySelectorAll('[data-bs-dismiss]').forEach(boton => boton.disabled = false);
        }
    });
})();
</script>
@endpush
