# Design

## Context

- El registro abre sesión de inmediato: `src/Identity/Http/RegistrationHandler.php:36` regenera la sesión y `:45` responde 201 con `user` y `session`.
- El login (`src/Identity/Application/LoginUser.php`) ya tiene límite por correo e IP con una llave HMAC (`:19`) y un hash señuelo para que el tiempo no revele cuentas; reutilizamos ambos patrones.
- Cada ruta corre dentro de `$transaction` (`config/routes.php:40-62`), que carga `AppSettings` en cada solicitud y responde 503 a todo si la configuración es inválida (`:52`).
- `public/index.php:11` llama a `$app->run()` y nada más.
- No hay mailer ni dependencias HTTP; `composer.json` no incluye Guzzle ni Symfony Mailer, y `deploy/ansible/flow-balance.yml` no instala extensiones de PHP (el PHP 8.3 del VPS lo instaló el sitio de monoforms), así que no se puede contar con `ext-curl`.
- Los handlers nuevos son `src/Identity/Http/AccountEmailHandler.php` (una clase con cuatro operaciones), `AccountResponses.php` y el servicio `src/Identity/Application/AccountAccess.php`; `RegisterUser.php` no cambia.
- El service worker (`frontend/src/service-worker.ts`) no cachea navegaciones ni `/api/*`, así que las páginas nuevas no quedan en caché.

## Goals / Non-Goals

**Goals:** confirmación obligatoria del correo, recuperación de contraseña, envío con Mailjet sin secretos en el repo, sin revelar qué correos tienen cuenta.

**Non-Goals:** cambio de correo, cambio de contraseña con sesión, CAPTCHA, cola persistente de correos, plantillas en Mailjet.

## Decisions

### D1. Esquema
- `users.email_verified_at DATETIME(6) NULL`. La migración hace `UPDATE users SET email_verified_at = created_at`.
- `account_tokens (token_hash CHAR(64) PK, user_id BIGINT FK→users, purpose VARCHAR(32) CHECK IN ('email_verification','password_reset'), created_at, expires_at, used_at NULL)`, con índice `(user_id, purpose, created_at)`. El límite por correo se calcula contando filas de esta tabla, sin otra tabla.
- `mail_throttles (key_hash CHAR(64) PK, sent_at JSON, updated_at)` para el límite por IP, con el mismo formato que `login_throttles` (`db/migrations/20261118000200_create_authentication_state.php`).
- Alternativa descartada: una columna de token en `users`. No permite varios propósitos ni auditar.

### D2. Tokens
32 bytes de `random_bytes` en hexadecimal; se guarda `sha256`. El enlace es `{APP_ORIGIN}/verify-email#token=…` o `/reset-password#token=…`. Al ir en el fragmento, el token no llega a Nginx, Cloudflare ni a la cabecera `Referer`. La página lo lee, lo borra con `history.replaceState` y lo manda por POST. Así, los escáneres de correo que abren enlaces con GET no lo consumen. Cada token nuevo de un propósito marca como usados los anteriores de la cuenta con ese propósito.

### D3. Tiempo
Todo se mide con `Clock` (`src/Shared/Clock/Clock.php`) y se escribe con `FROM_UNIXTIME(?)`, como en `LoginUser.php`. Las pruebas pueden así cubrir las 24 horas y los 60 minutos con un reloj fijo.

### D4. Límites
- Por correo: un envío por minuto y cinco por hora por propósito, contando `account_tokens`. Si se supera, la respuesta es el mismo 202 sin enviar nada. Un 429 solo para cuentas existentes revelaría cuáles existen.
- Por IP: diez solicitudes de correo por hora entre registro, reenvío y recuperación. El límite vive en `src/Identity/Application/MailThrottle.php` y el de correo en `AccountTokens.php:15-16` (60 s y 5 por hora). La llave es `hash_hmac('sha256', 'mail' . "\0" . ip, APP_SECRET)` y la IP sale de `ClientIpResolver`, como en el login. Si se supera, responde 429 con `Retry-After`, que no depende de que exista la cuenta.

### D5. Bandeja de salida después de responder
`FlowBalance\Shared\Mail\Outbox` es una cola en memoria del proceso:
- Los servicios encolan los mensajes.
- `$transaction` vacía la cola si la transacción falla (`config/routes.php:59,65,72`).
- `public/index.php:14-17` llama a `fastcgi_finish_request()` (si existe) después de `$app->run()` y entonces envía.
- `AppClient` de las pruebas la vacía después de cada `handle()`.

Así, un rollback no envía enlaces y el tiempo de respuesta de la recuperación no depende de que la cuenta exista. Si un envío falla, se registra con `error_log` sin token ni llaves. Alternativa descartada: enviar dentro de la transacción, porque revela cuentas por el tiempo y puede enviar tokens que se revierten.

### D6. Transportes y configuración
`Mailer` es una interfaz con dos implementaciones:
- `MailjetMailer` usa el flujo HTTPS propio de PHP (`file_get_contents` con contexto, sin extensiones extra) contra `https://api.mailjet.com/v3.1/send` con Basic auth, timeout de 10 s, verificación TLS, `TrackClicks`/`TrackOpens` en `disabled`, y `TextPart` y `HTMLPart`.
- `FileMailer` escribe JSON en `data/mail/`.

`AppSettings::mailer()` (`src/Shared/Configuration/AppSettings.php:77`) gana `mailTransport` (`mailjet` en producción, `file` en los demás entornos, sobrescribible con `MAIL_TRANSPORT`), las llaves, el remitente y el nombre. La configuración de correo incompleta **no** lanza `InvalidConfiguration`, que tumbaría toda la API por `config/routes.php:52`. En su lugar, `AppSettings::mailer()` devuelve `null` y solo las rutas que envían responden 503 `mail_unavailable`. Producción nunca acepta `file`.

### D7. Contratos de la API
| Ruta | Éxito | Errores |
|---|---|---|
| `POST /api/auth/register` | 201 `{verification:"pending", email}` | 422 actuales, 429, 503 `mail_unavailable` |
| `POST /api/auth/login` | sin cambio | nuevo 403 `email_not_verified` (solo con contraseña correcta) |
| `POST /api/auth/email-verification` `{token}` | 200 `{verified:true}` | 422 `invalid_token` |
| `POST /api/auth/email-verification/resend` `{email}` | 202 `{message}` | 422 formato, 429, 503 |
| `POST /api/auth/password-reset` `{email}` | 202 `{message}` | 422 formato, 429, 503 |
| `POST /api/auth/password-reset/confirm` `{token,password,passwordConfirmation}` | 200 `{passwordChanged:true}` | 422 `validation_failed`/`invalid_token` |

- Todas pasan por `AuthRequestMiddleware` (`src/Identity/Http/AuthRequestMiddleware.php`).
- El registro sigue con `requireAnonymous`. Las demás usan `requireAnonymous: false` (`config/routes.php:86-100`), para que el enlace funcione aunque haya una sesión abierta en el navegador.
- La confirmación no abre sesión. Después de confirmar, se inicia sesión con contraseña, que es más simple y no deja que un enlace reenviado abra la cuenta de otra persona.
- El login con cuenta sin confirmar cuenta como intento correcto para el límite (limpia fallos), porque la contraseña fue correcta.

### D8. Efectos del cambio de contraseña
En una sola transacción:
- guarda el nuevo hash Argon2id;
- `email_verified_at = COALESCE(email_verified_at, ahora)`;
- marca como usados todos los `account_tokens` pendientes de la cuenta;
- revoca `server_sessions` del usuario (`revoked_at`, `payload = '{}'`, como `LogoutHandler`);
- encola el aviso.

Que la recuperación confirme el correo evita que alguien que registró un correo ajeno deje fuera a la persona dueña.

### D9. Pruebas
- `AppClient::register()` conserva su firma y su tupla `[status, {user, session}, cookie]`: registra, lee el token del `FileMailer`, confirma e inicia sesión. Así no cambian las ~45 llamadas existentes.
- `AppClient::signUp()` expone el registro crudo para las pruebas del propio registro.
- La caracterización graba los pasos nuevos y se regraba `golden/auth.json` revisando el diff.
- En Playwright, un helper `frontend/tests/helpers/account-mail.ts` (`createAccount`, `mailedLink`) hace el registro, lee el último correo de `data/mail/`, abre el enlace e inicia sesión. Todas las pruebas que hacían «Crear cuenta → Tablero» lo usan.

### D10. Textos de los correos (es-MX)
Los textos viven en `src/Identity/Application/AccountEmails.php`: saludo con el nombre, un párrafo, el enlace como botón y como texto, la vigencia y «Si no fuiste tú, ignora este correo». El aviso de cambio incluye la fecha en `America/Mexico_City` y pide recuperar la contraseña si no fue la persona. El HTML lleva estilos en línea y escapa el nombre.

## Risks / Trade-offs

- **Correo perdido o en spam** → la persona usa «Reenviar enlace»; SPF y DKIM ya están verificados.
- **Un fallo de Mailjet después de responder no se ve** → `error_log`. Sin cola persistente (fuera de alcance), la persona reintenta.
- **`duplicate_email` sigue revelando cuentas** → deuda anotada; se cambia en otro cambio.
- **El despliegue llega antes que las llaves** → el registro responde 503 hasta que se agregan; el login sigue. `deploy/README.md` indica agregar las llaves primero.
- **La cola en memoria se pierde si PHP-FPM muere justo después de responder** → la persona reenvía.

## Migration Plan

1. Peter agrega `MAILJET_API_KEY` y `MAILJET_API_SECRET` a `shared/.env` y recarga PHP-FPM.
2. El despliegue normal corre la migración: columnas, tablas y cuentas existentes confirmadas.
3. Rollback: `down()` elimina las tablas y la columna solo si `account_tokens` está vacía; si no, se niega, igual que las demás migraciones.

## Open Questions

- Nombres definitivos con los que Peter guardó las llaves de Mailjet; se asume `MAILJET_API_KEY` y `MAILJET_API_SECRET`.
- `MAIL_IP_HOURLY_LIMIT` (por omisión 10 en producción y 1000 en desarrollo y pruebas, que registran muchas cuentas desde 127.0.0.1) permite ajustar el límite por IP sin desplegar.
