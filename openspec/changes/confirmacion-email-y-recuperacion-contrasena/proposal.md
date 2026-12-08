# Proposal

## Why

Hoy cualquiera puede registrarse en flow.monoforms.com con un correo que no le pertenece y entrar de inmediato, porque el registro abre sesión sin comprobar el correo. Además, quien olvida su contraseña no tiene forma de recuperarla. Con la app en producción y Mailjet ya configurado en monoforms.com (SPF y DKIM verificados), podemos cerrar ambos huecos.

## What Changes

- **BREAKING** `POST /api/auth/register` ya no abre sesión: crea la cuenta sin confirmar, envía un enlace de confirmación y responde 201 con `{"verification": "pending", "email": …}` sin `user` ni `session`.
- **BREAKING** `POST /api/auth/login` responde 403 `email_not_verified` cuando la contraseña es correcta pero el correo no está confirmado. El acceso queda bloqueado hasta confirmar.
- Las cuentas que ya existen quedan confirmadas por la migración (`email_verified_at = created_at`).
- Rutas nuevas, todas con CSRF, origen y JSON como las de autenticación actuales:
  - `POST /api/auth/email-verification`: confirma el correo con el token del enlace. El enlace dura 24 horas.
  - `POST /api/auth/email-verification/resend`: reenvía el enlace. Responde siempre igual.
  - `POST /api/auth/password-reset`: pide el enlace de recuperación. Responde siempre igual, exista o no el correo.
  - `POST /api/auth/password-reset/confirm`: fija una contraseña nueva con el token. El enlace dura 60 minutos.
- Tokens: solo se guarda su hash SHA-256, expiran y sirven una vez. Van en el fragmento del enlace (`#token=…`) y se consumen con POST, nunca con GET.
- Límites: por correo, en silencio (misma respuesta, sin envío); por IP, con 429.
- Al cambiar la contraseña: se confirman el correo, se cierran todas las sesiones de la cuenta, se invalidan los demás enlaces y se envía un aviso.
- Correo transaccional con Mailjet (API v3.1, remitente `no-reply@monoforms.com`, nombre «Flow Balance», sin rastreo de clics ni aperturas), con textos en es-MX. Se envía después de confirmar la transacción y de entregar la respuesta.
- Pantallas nuevas: `/verify-email`, `/forgot-password`, `/reset-password`; «Revisa tu correo» tras el registro; enlace «¿Olvidaste tu contraseña?» y reenvío desde `/login`.
- Configuración: `MAILJET_API_KEY`, `MAILJET_API_SECRET`, `MAIL_TRANSPORT`, `MAIL_FROM_EMAIL`, `MAIL_FROM_NAME` y, opcional, `MAIL_IP_HOURLY_LIMIT` (por omisión 10 en producción y 1000 en los demás entornos), solo en `shared/.env` del servidor. Sin ellas, solo las rutas que envían correo responden 503; el resto de la API sigue funcionando.

Fuera de alcance: cambiar el correo de una cuenta, cambiar la contraseña desde la configuración con sesión abierta, borrar cuentas sin confirmar, CAPTCHA o protección anti-bots, plantillas de Mailjet, cola de correo persistente y reintentos, y la respuesta `duplicate_email` del registro, que ya revela si un correo tiene cuenta (se deja como está y se anota como deuda).

## Capabilities

### New Capabilities
- `email-verification`: confirmación del correo al registrarse, bloqueo de acceso sin confirmar, reenvío del enlace y confirmación de cuentas existentes.
- `password-recovery`: solicitud y uso del enlace de recuperación, aviso de cambio de contraseña y cierre de sesiones.
- `transactional-email`: envío de correos de cuenta con Mailjet, textos en es-MX, privacidad de los enlaces y comportamiento sin configuración.

### Modified Capabilities
Ninguna: no hay una especificación vigente de autenticación en `openspec/specs/`; el contrato anterior vive en `specs/001…` (Spec Kit) y en `tests/Characterization/golden/auth.json`.

## Impact

- Esquema: columna `users.email_verified_at`, tablas `account_tokens` y `mail_throttles` (una migración Phinx nueva).
- Backend: `src/Identity/` (registro, login, servicios nuevos), `src/Shared/Mail/` nuevo, `src/Shared/Configuration/AppSettings.php`, `config/routes.php`, `public/index.php` (envío tras la respuesta).
- API: 4 rutas nuevas y cambio de contrato en registro y login; `RouteTableTest` y el golden `auth.json` se actualizan a propósito.
- Frontend: `RegisterForm`, `LoginForm`, `auth-api.ts`, 3 páginas nuevas.
- Pruebas: PHPUnit (unidad, integración y migración), Playwright (helper compartido de alta con confirmación; todas las pruebas que se registran lo usan).
- Despliegue: Peter agrega las variables de Mailjet a `shared/.env` **antes** de desplegar; la migración corre en el release.
