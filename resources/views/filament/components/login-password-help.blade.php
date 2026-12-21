@if (! config('auth.email_password_reset_enabled', false))
    <div class="azur-login-help">
        <strong>¿Olvidaste tu contraseña?</strong><br>
        Solicita al <strong>Super Administrador</strong> el restablecimiento de tu acceso.
    </div>
@endif
