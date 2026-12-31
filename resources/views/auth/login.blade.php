<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar Sesión - CRM</title>
    <script>
        try { sessionStorage.removeItem('crm_solicitud_reintentos'); } catch {}
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        body {
            background-color: #005697;
            min-height: 100vh;
            min-height: 100dvh;
            margin: 0;
            padding: 24px 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .login-shell { width: 100%; max-width: 480px; }
        .login-card {
            width: 100%;
            padding: 44px;
            background: #fff;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, .1);
        }
        .login-header { text-align: center; margin-bottom: 32px; }
        .login-logo { display: block; width: 100%; max-width: 260px; height: auto; margin: 0 auto 24px; }
        .login-header h1 { margin: 0 0 8px; color: #243447; font-size: 1.625rem; font-weight: 600; }
        .login-header p { margin: 0; color: #53677b; font-size: .9rem; line-height: 1.5; }
        .login-input { position: relative; }
        .login-input-icon { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #58728a; font-size: 1.125rem; pointer-events: none; }
        .login-card .login-input .form-control { padding-left: 44px; }
        .login-card .form-label {
            color: #243447;
            font-size: .9rem;
            font-weight: 600;
            margin-bottom: 8px;
        }
        .login-card .form-control {
            min-height: 50px;
            border-radius: 8px;
            padding: 12px 14px;
            border: 1px solid #b8c7d5;
            color: #243447;
            font-size: 1rem;
        }
        .login-card .form-control::placeholder { color: #63758a; opacity: 1; }
        .login-card .form-control:focus {
            border-color: #005baa;
            box-shadow: 0 0 0 3px rgba(0, 91, 170, .16);
        }
        .login-password { position: relative; }
        .login-password .form-control { padding-right: 60px; }
        .login-password-toggle {
            position: absolute;
            top: 3px;
            right: 3px;
            bottom: 3px;
            width: 44px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0;
            border: 0;
            border-radius: 6px;
            background: #f1f5f9;
            color: #36536c;
            cursor: pointer;
        }
        .login-password-toggle:hover { background: #e5edf5; color: #005baa; }
        .login-password-toggle:focus-visible { outline: 2px solid #005baa; outline-offset: -2px; }
        .btn-login {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 50px;
            background: #005baa;
            border: none;
            border-radius: 8px;
            padding: 12px;
            color: white;
            font-weight: 600;
            width: 100%;
            cursor: pointer;
            transition: background-color .15s;
        }
        .btn-login:hover:not(:disabled) { background: #004d89; }
        .btn-login:focus-visible { outline: 2px solid #005baa; outline-offset: 3px; }
        .btn-login:disabled { background: #315f87; }
        @media (max-width: 575.98px) {
            .login-shell { max-width: 400px; }
            .login-card { padding: 28px 24px; }
            .login-logo { max-width: 210px; margin-bottom: 20px; }
            .login-header { margin-bottom: 24px; }
            .login-header h1 { font-size: 1.5rem; }
        }
        @media (prefers-reduced-motion: reduce) {
            .btn-login { transition: none; }
        }
        .error-message {
            color: #dc3545;
            font-size: 0.85rem;
            margin-top: 5px;
        }
    </style>
</head>
<body>
    <main class="login-shell">
        <div class="login-card">
            <div class="login-header">
                <img src="{{ asset('images/logo-fp-normal.png') }}" class="login-logo" width="796" height="251" alt="Farmapronto La Botica del Pueblo">
                <h1>CRM Sistema - LBP</h1>
                <p>Inicia sesión para continuar</p>
            </div>

        @if($errors->any())
            <div class="alert alert-danger">
                {{ $errors->first('usuario') }}
            </div>
        @endif

        @if(request()->has('expired') || session('error'))
        <div class="alert alert-danger">
            {{ session('error') ?: 'Tu sesión ha caducado. Inicia sesión nuevamente. Si el problema continúa, comunícate con el área de TICS.' }}
        </div>
    @endif
    

        <form id="formLogin" method="POST" action="{{ route('login', [], false) }}">
            @csrf
            <div class="mb-3">
                <label for="usuario" class="form-label">Usuario</label>
                <div class="login-input">
                    <i class="bi bi-person login-input-icon" aria-hidden="true"></i>
                    <input type="text" class="form-control" id="usuario" name="usuario" autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="Ingresa tu usuario" value="{{ old('usuario') }}" required autofocus>
                </div>
            </div>

            <div class="mb-3">
                <label for="password" class="form-label">Contraseña</label>
                <div class="login-input login-password">
                    <i class="bi bi-lock login-input-icon" aria-hidden="true"></i>
                    <input type="password" class="form-control" id="password" name="password" autocomplete="current-password" placeholder="Ingresa tu contraseña" required>
                    <button type="button" id="togglePasswordBtn" class="login-password-toggle" title="Mostrar contraseña" aria-pressed="false">
                        <i class="bi bi-eye" aria-hidden="true"></i>
                    </button>
                </div>
            </div>

            <button type="submit" class="btn-login" id="btnIngresar">
                <i class="bi bi-box-arrow-in-right me-1"></i> Ingresar
            </button>
        </form>
        </div>
    </main>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const botonMostrar = document.getElementById('togglePasswordBtn');
        const password = document.getElementById('password');
        const formulario = document.getElementById('formLogin');
        const ingresar = document.getElementById('btnIngresar');

        botonMostrar?.addEventListener('click', function() {
            const visible = password.type === 'password';
            password.type = visible ? 'text' : 'password';
            this.title = visible ? 'Ocultar contraseña' : 'Mostrar contraseña';
            this.setAttribute('aria-pressed', String(visible));
            this.querySelector('i').className = visible ? 'bi bi-eye-slash' : 'bi bi-eye';
        });

        if (!formulario || !ingresar) return;
        const contenidoOriginal = Array.from(ingresar.childNodes);
        let enviando = false;
        formulario.addEventListener('submit', function(evento) {
            if (enviando) {
                evento.preventDefault();
                return;
            }
            if (evento.defaultPrevented || !formulario.checkValidity()) return;
            enviando = true;
            const spinner = document.createElement('span');
            spinner.className = 'spinner-border spinner-border-sm';
            spinner.setAttribute('aria-hidden', 'true');
            ingresar.disabled = true;
            ingresar.replaceChildren(spinner, document.createTextNode('Ingresando…'));
            // Mantener el POST nativo y sus campos habilitados: no reenviar ni interceptar el login.
        });
        window.addEventListener('pageshow', function(evento) {
            if (!evento.persisted) return;
            enviando = false;
            ingresar.disabled = false;
            ingresar.replaceChildren(...contenidoOriginal);
        });
    });
</script>
</body>
</html>
