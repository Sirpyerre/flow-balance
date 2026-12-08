# Spec Delta

## Purpose
Enviar los correos de cuenta de forma confiable y privada, sin dejar secretos en el repositorio.

## ADDED Requirements

### Requirement: Envío con Mailjet desde variables de entorno
En producción el sistema MUST enviar con la API v3.1 de Mailjet usando `MAILJET_API_KEY` y `MAILJET_API_SECRET` del entorno, con remitente `MAIL_FROM_EMAIL` (por omisión `no-reply@monoforms.com`) y nombre `MAIL_FROM_NAME` (por omisión «Flow Balance»). Cada mensaje MUST tener versión de texto y HTML, y MUST desactivar el rastreo de clics y aperturas. Las llaves MUST NOT aparecer en el repositorio, en registros ni en respuestas.

#### Scenario: Envío en producción
- **WHEN** se registra una cuenta en producción con las llaves configuradas
- **THEN** Mailjet recibe un mensaje con `TrackClicks` y `TrackOpens` en `disabled`

### Requirement: Fallo de configuración acotado
Si falta la configuración de correo, solo las rutas que envían correo (registro, reenvío y solicitud de recuperación) MUST responder 503 `mail_unavailable`. Las demás rutas, incluido el inicio de sesión, MUST seguir funcionando.

#### Scenario: Llaves ausentes
- **WHEN** producción arranca sin `MAILJET_API_KEY`
- **THEN** `POST /api/auth/register` responde 503 y `POST /api/auth/login` y `GET /api/health` siguen respondiendo como siempre

### Requirement: Envío después de confirmar y de responder
Los correos MUST enviarse solo si la transacción de la solicitud se confirmó y después de entregar la respuesta, para que una transacción revertida no envíe enlaces y el tiempo de respuesta no revele si una cuenta existe. Un fallo de envío MUST registrarse sin el token ni las llaves.

#### Scenario: Transacción revertida
- **WHEN** la solicitud falla después de crear un token
- **THEN** no se envía ningún correo

### Requirement: Enlaces privados y textos en es-MX
Los enlaces MUST construirse con `APP_ORIGIN`, nunca con la cabecera `Host`, y MUST llevar el token en el fragmento (`#token=…`). Los asuntos y textos MUST estar en es-MX: «Confirma tu correo en Flow Balance», «Restablece tu contraseña de Flow Balance» y «Tu contraseña de Flow Balance cambió», e indicar la vigencia del enlace (24 horas o 60 minutos).

#### Scenario: Enlace de confirmación
- **WHEN** se envía un correo de confirmación
- **THEN** el enlace empieza con `APP_ORIGIN` seguido de `/verify-email#token=` y el texto dice que vence en 24 horas

### Requirement: Buzón de archivos fuera de producción
Fuera de producción, el transporte por omisión MUST escribir cada mensaje como archivo JSON en `data/mail/` en lugar de enviarlo, para que las pruebas lean el enlace sin enviar correo real. Producción MUST NOT usar ese transporte.

#### Scenario: Pruebas
- **WHEN** las pruebas registran una cuenta en `testing` o `development`
- **THEN** el mensaje queda en `data/mail/` y no se contacta a Mailjet
