# Spec Delta

## Purpose
Asegurar que solo quien controla un correo pueda usar una cuenta de Flow Balance registrada con él.

## ADDED Requirements

### Requirement: El registro no abre sesión y pide confirmar el correo
Al registrarse, el sistema MUST crear la cuenta sin confirmar, MUST NOT abrir sesión y MUST enviar un correo con un enlace de confirmación válido por 24 horas. La respuesta MUST ser 201 con `verification: "pending"` y el correo registrado, sin datos de sesión. La interfaz MUST mostrar «Revisa tu correo» con el correo usado y la acción «Reenviar enlace», a 360 y 1080 px en tema claro y oscuro.

#### Scenario: Registro exitoso
- **WHEN** una persona sin sesión envía un registro válido
- **THEN** recibe 201 sin cookie de sesión autenticada, la base guarda `email_verified_at` vacío y se envía un correo de confirmación

#### Scenario: Pantalla tras el registro
- **WHEN** el registro termina bien en `/register`
- **THEN** el formulario se reemplaza por el encabezado «Revisa tu correo», el correo usado y el botón «Reenviar enlace»

### Requirement: Acceso bloqueado sin confirmar
El inicio de sesión MUST responder 403 con el código `email_not_verified` cuando la contraseña es correcta y el correo no está confirmado, y MUST NOT crear sesión. Con una contraseña incorrecta, la respuesta MUST ser la misma 401 `invalid_credentials` de siempre, confirmado o no. `/login` MUST ofrecer «Reenviar enlace de confirmación» ante ese error.

#### Scenario: Cuenta sin confirmar
- **WHEN** una cuenta sin confirmar inicia sesión con la contraseña correcta
- **THEN** recibe 403 `email_not_verified`, sin sesión, y la pantalla ofrece reenviar el enlace

#### Scenario: Contraseña incorrecta en cuenta sin confirmar
- **WHEN** una cuenta sin confirmar intenta entrar con una contraseña incorrecta
- **THEN** recibe 401 `invalid_credentials`, igual que una cuenta confirmada

### Requirement: Confirmación con un enlace de un solo uso
`POST /api/auth/email-verification` con un token vigente MUST marcar el correo como confirmado y consumir el token. Un token desconocido, usado o con más de 24 horas MUST recibir 422 `invalid_token` sin cambiar nada. La página `/verify-email` MUST leer el token del fragmento del enlace, quitarlo de la barra de direcciones y enviarlo con POST; abrir el enlace con GET MUST NOT consumirlo.

#### Scenario: Confirmación válida
- **WHEN** la persona abre el enlace dentro de las 24 horas
- **THEN** ve «Tu correo quedó confirmado» con el enlace «Iniciar sesión», y puede entrar

#### Scenario: Enlace vencido o usado
- **WHEN** el token tiene más de 24 horas o ya se usó
- **THEN** recibe 422 `invalid_token` y la página ofrece pedir un enlace nuevo

### Requirement: Reenvío limitado y sin revelar cuentas
`POST /api/auth/email-verification/resend` MUST responder 202 con el mismo cuerpo exista o no el correo, esté o no confirmado. Solo MUST enviar un correo si la cuenta existe, no está confirmada y no superó el límite por correo (un envío por minuto y cinco por hora). Superar el límite por correo MUST dar la misma respuesta 202 sin envío.

#### Scenario: Correo sin cuenta
- **WHEN** se pide reenviar a un correo sin cuenta
- **THEN** la respuesta es idéntica a la de una cuenta pendiente y no se envía nada

#### Scenario: Límite por correo
- **WHEN** se piden dos reenvíos al mismo correo en menos de un minuto
- **THEN** ambas respuestas son 202 iguales y solo se envía un correo

### Requirement: Límite por IP en las solicitudes de correo
Más solicitudes de correo por hora desde una IP que el límite configurado en `MAIL_IP_HOURLY_LIMIT` (diez por omisión en producción) (registro, reenvío y recuperación juntos) MUST recibir 429 `too_many_requests` con `Retry-After`. Cada enlace nuevo MUST invalidar los anteriores del mismo propósito.

#### Scenario: Undécima solicitud
- **WHEN** una IP hace once solicitudes de correo en una hora con el límite de producción por omisión
- **THEN** la undécima recibe 429 con `Retry-After`

### Requirement: Las cuentas existentes quedan confirmadas
La migración MUST fijar `email_verified_at` igual a `created_at` en todas las cuentas que existen al aplicarla, para que nadie pierda el acceso.

#### Scenario: Usuario previo
- **WHEN** se aplica la migración sobre una base con usuarios
- **THEN** todos tienen `email_verified_at` y pueden iniciar sesión como antes
