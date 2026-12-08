# Tasks

## 1. Esquema

- [x] 1.1 Crear la migración `db/migrations/20261208000100_add_email_verification_and_account_tokens.php`, que hace tres cosas: agrega `users.email_verified_at` y la llena con `created_at` en las cuentas que ya existen, crea `account_tokens` y crea `mail_throttles`. Verificación: `herd composer db:migrate` en local; una prueba de migración nueva en `tests/Integration/AccountTokensMigrationTest.php` (contra `MIGRATION_TEST_DB_*`) comprueba que un usuario previo queda confirmado.

## 2. Correo

- [x] 2.1 Crear `src/Shared/Mail/` con `MailMessage`, `Mailer`, `MailjetMailer` (flujo HTTPS de PHP a v3.1, rastreo desactivado, timeout), `FileMailer` (`data/mail/`) y `Outbox`. Añadir `data/mail/` a `.gitignore`. Verificación: `tests/Unit/AccountMailTest.php` comprueba la carga útil sin red.
- [x] 2.2 En `src/Shared/Configuration/AppSettings.php`, agregar `MAIL_TRANSPORT`, `MAILJET_API_KEY`, `MAILJET_API_SECRET`, `MAIL_FROM_EMAIL`, `MAIL_FROM_NAME` y `MAIL_IP_HOURLY_LIMIT` (10 en producción, 1000 en los demás entornos), con `mailer()` que devuelve null si falta algo y nunca `file` en producción. Documentarlos en `.env.example` y `deploy/env.production.example`. Verificación: `tests/Integration/AccountEmailTest.php::testWithoutMailSettingsOnlyTheMailRoutesAreUnavailable` cubre la configuración incompleta.
- [x] 2.4 Agregar a `tests/Unit/AppSettingsTest.php` casos para `mailer()` (null sin llaves, `file` fuera de producción, nunca `file` en producción) y para `MAIL_IP_HOURLY_LIMIT` (valor válido, inválido y valores por omisión). Verificación: `herd php vendor/bin/phpunit --filter AppSettingsTest`.
- [x] 2.3 Enviar después de responder: vaciar la `Outbox` si la transacción falla en `config/routes.php`, y enviar en `public/index.php` tras `fastcgi_finish_request()`. Verificación: `tests/Integration/AccountEmailTest.php` (rollback sin correo enviado).

## 3. Identidad y API

- [x] 3.1 Crear `src/Identity/Application/AccountTokens.php` (emitir y consumir, con límites por correo) y `MailThrottle.php` (límite por IP). Verificación: pruebas de integración de expiración a 24 h y 60 min con reloj fijo, un solo uso e invalidación de anteriores.
- [x] 3.2 Crear `src/Identity/Application/AccountEmails.php` con los tres correos en es-MX (texto y HTML). Verificación: `tests/Unit/AccountMailTest.php` comprueba el asunto, el enlace con fragmento, la vigencia y el escape del nombre.
- [x] 3.3 Cambiar el registro en `RegistrationHandler.php` y `RegistrationInput.php` (`RegisterUser.php` no cambia: sigue creando la cuenta): sin sesión, con token, correo y 201 `verification: pending`, más 429 y 503. Cambiar el login en `LoginUser.php` y `LoginHandler.php` para devolver 403 `email_not_verified`. Verificación: integración.
- [x] 3.4 Crear `AccountAccess.php` (casos de uso), `AccountEmailHandler.php` (un solo handler con las operaciones `CONFIRM_EMAIL`, `RESEND_VERIFICATION`, `REQUEST_RESET` y `RESET_PASSWORD`) y `AccountResponses.php` (422, 429 y 503 compartidos), y registrar las 4 rutas en `config/routes.php` con el envoltorio `$accountRoute`. Verificación: integración de cada escenario de las specs (respuestas idénticas, límites, efectos del cambio de contraseña, sesiones revocadas).
- [x] 3.5 Actualizar `tests/Unit/RouteTableTest.php` con las 4 rutas. En `tests/Support/AppClient.php`, hacer que `register()` registre, confirme e inicie sesión, y agregar `signUp()` y lectura del buzón. Actualizar la caracterización y regrabar `golden/auth.json` revisando el diff. Verificación: la suite completa en verde, sin pruebas saltadas.

## 4. Interfaz

- [x] 4.1 `RegisterForm.tsx`: tras el 201, mostrar «Revisa tu correo» con el correo usado y el botón «Reenviar enlace». Ampliar `auth-api.ts` para las rutas nuevas. Verificación: 360 y 1080 px en ambos temas.
- [x] 4.2 `LoginForm.tsx` y `login.astro`: enlace «¿Olvidaste tu contraseña?» y, ante `email_not_verified`, el botón «Reenviar enlace de confirmación». Verificación: 360 y 1080 px en ambos temas; no se cambian los nombres accesibles existentes.
- [x] 4.3 Crear las páginas `verify-email.astro`, `forgot-password.astro` y `reset-password.astro`, con islas React que leen el token del fragmento, lo borran y lo envían. Mostrar estados de éxito, enlace vencido y error. Usar los estilos `auth-*` existentes en `screens.css`. Verificación: `herd npm run build`; 360 y 1080 px en ambos temas.

## 5. Pruebas de extremo a extremo y cierre

- [x] 5.1 Crear `frontend/tests/helpers/account-mail.ts` (`createAccount`, `mailedLink`, `messagesTo`) y usarlo en todas las pruebas que se registran. Crear `frontend/tests/account-email.spec.ts` con alta, confirmación, bloqueo sin confirmar, recuperación y enlace vencido o usado. Verificación: pruebas afectadas de Playwright en verde.
- [x] 5.2 Ejecutar `herd php vendor/bin/phpunit` con `TEST_DB_*`, `MIGRATION_TEST_DB_*` y `TEST_APP_SECRET` exportadas, más `herd npm run build`. Verificación: todo en verde y 0 pruebas saltadas.
- [x] 5.3 Documentar en `deploy/README.md` cómo agregar las llaves de Mailjet a `shared/.env` antes de desplegar. El comando contra el servidor lo ejecuta el usuario.
