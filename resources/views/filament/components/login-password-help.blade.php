@if (! config('auth.email_password_reset_enabled', false))
    <div style="margin-top: 0.75rem; padding: 0.7rem 0.9rem; border-radius: 0.6rem; border: 1px solid rgba(56, 109, 195, 0.3); background: rgba(56, 109, 195, 0.08); font-size: 0.78rem; line-height: 1.4; color: #334155; text-align: center;">
        <strong>¿Olvidaste tu contraseña?</strong><br>
        Solicita al <strong>Super Administrador</strong> el restablecimiento de tu acceso.
    </div>
@endif
