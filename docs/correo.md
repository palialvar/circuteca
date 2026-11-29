# Correos de Circuteca

## Qué mensajes se envían

- **Bienvenida:** después de crear una cuenta desde el registro público. Crear una cuenta con un seeder o desde el administrador no envía este mensaje.
- **Solicitud de libro:** al propietario que recibe una nueva solicitud de préstamo o regalo. El correo muestra el nombre del solicitante, el título y un enlace a `/circulo`. La aceptación y la reserva siguen realizándose dentro de Circuteca; abrir el correo no acepta nada.
- **Recuperación de contraseña:** al pedir el enlace desde «¿Olvidaste tu contraseña?». Se mantiene el broker de Laravel, el límite de solicitudes, el vencimiento y el uso único del token. La respuesta de la API no revela si el correo existe.

Las notificaciones están en `app/Notifications`. El registro las dispara desde `RegisterController`, las solicitudes desde `BookRequestService` y el recupero desde `User::sendPasswordResetNotification`. La URL de los botones toma `FRONTEND_URL` de `config/frontend.php`. Los textos auxiliares del correo se traducen en `lang/es.json`.

## Prueba local sin enviar correos reales

### Diseño y vistas previas

Los tres tipos de notificación comparten `resources/views/emails/notification.blade.php`
y su alternativa de texto `resources/views/emails/notification-text.blade.php`.
Los asuntos, saludos, párrafos y destinos de los botones siguen definidos en el
método `toMail()` de cada clase de `app/Notifications`.

La plantilla usa el imagotipo público de `FRONTEND_URL/logo.png`, fondo crema
`#FAF7F0`, tarjeta `#F0ECE3`, botones verdes `#4A5E2D` y detalles terracota.
Los estilos principales están incorporados en los elementos HTML y el contenido
variable se escapa con Blade. Los correos incluyen un enlace alternativo y una
versión de texto para clientes que no muestran HTML o bloquean imágenes.

Para ver los cuatro ejemplos (bienvenida, recuperación, solicitud de préstamo y
solicitud de regalo) sin enviar mensajes:

```bash
php scripts/preview-emails.php
```

Abrí los archivos HTML generados en `storage/app/private/mail-previews` con tu
navegador. El script solo permite entornos local/testing, crea datos ficticios en
SQLite en memoria y no modifica la base de desarrollo. El token de recuperación
es ficticio. Las vistas previas incorporan el logo para verse sin conexión; los
correos reales lo cargan desde la URL pública del frontend. El aspecto definitivo
también debe comprobarse en una casilla real, porque cada cliente interpreta los
estilos y las imágenes de manera diferente.

La configuración local ya usa `MAIL_MAILER=log` y `QUEUE_CONNECTION=database`. Los mensajes se escriben en el registro de Laravel, **no llegan a una casilla real**.

1. Revisá estas variables en `.env`:

   ```dotenv
   APP_NAME=Circuteca
   FRONTEND_URL=http://127.0.0.1:5173
   QUEUE_CONNECTION=database
   MAIL_MAILER=log
   MAIL_FROM_ADDRESS="no-responder@circuteca.test"
   MAIL_FROM_NAME="Circuteca"
   ```

2. En la raíz del proyecto, limpiá la configuración:

   ```bat
   php artisan config:clear
   ```

3. Mantené las terminales habituales de Laravel y Vite:

   ```bat
   php artisan serve
   ```

   ```bat
   npm run dev
   ```

4. Abrí **otra terminal**, también en la raíz del proyecto, y ejecutá el procesador de correos:

   ```bat
   php artisan queue:work --sleep=1 --tries=3 --timeout=30
   ```

   Dejala abierta mientras probás. Para detenerla, presioná `Ctrl+C`. Si está detenida, las acciones de la aplicación siguen funcionando y los correos esperan en la tabla `jobs`.

5. Probá estas acciones:

   - Registrá una cuenta nueva: se prepara la bienvenida.
   - Desde otra cuenta, solicitá un préstamo o regalo: el destinatario es el propietario del ejemplar. Para préstamo se necesita una relación aceptada; los regalos públicos mantienen sus permisos actuales.
   - Cerrá sesión y solicitá recuperar la contraseña de una cuenta existente: se prepara el enlace a `/restablecer-contrasena`.

6. Abrí `storage/logs/laravel.log` en el editor. Buscá el asunto o el destinatario del correo. El mensaje incluye su contenido y su enlace. Los enlaces de recuperación del registro son sensibles: no compartas ese archivo.

Para procesar los correos pendientes y terminar automáticamente, podés usar este comando **en lugar del worker permanente**:

```bat
php artisan queue:work --stop-when-empty --tries=3 --timeout=30
```

El worker procesa todos los trabajos pendientes de su cola, incluidos los generados antes de iniciarlo. Una solicitud ya cancelada o resuelta se omite al procesarla. También se omiten cuentas desactivadas y enlaces de recuperación que ya no son válidos.

## Ver los mensajes como correos en el navegador

Si activás Mailpit en Laragon, podés usar su SMTP local como destino de pruebas. Revisá primero los puertos que muestra tu instalación; los valores habituales son SMTP `1025` y web `8025`:

```dotenv
MAIL_MAILER=smtp
MAIL_SCHEME=null
MAIL_HOST=127.0.0.1
MAIL_PORT=1025
MAIL_USERNAME=null
MAIL_PASSWORD=null
```

Después ejecutá `php artisan config:clear`, detené el worker con `Ctrl+C` y volvé a iniciarlo. Abrí la dirección web que indique Mailpit. Sigue siendo una bandeja local: no entrega mensajes a direcciones reales. No actives esta configuración si Mailpit no está funcionando.

## Reintentos y errores

Los correos se procesan después de confirmar las transacciones. Si el transporte de correo falla, el worker reintenta hasta tres veces, con esperas de 30 y 120 segundos. El registro de la cuenta y la solicitud de libro ya guardados no dependen de esa conexión SMTP.

Para consultar fallos definitivos:

```bat
php artisan queue:failed
```

Después de resolver la configuración del correo, podés reintentar un trabajo con el identificador que muestre el comando anterior:

```bat
php artisan queue:retry IDENTIFICADOR
```

Al cambiar código o configuración, reiniciá el worker para que cargue los cambios. Los correos no garantizan entrega exactamente una vez: si un proveedor acepta un mensaje y se corta la conexión antes de confirmarlo, un reintento podría duplicarlo.

## Al publicar

El código utiliza el mailer de Laravel y no depende de un proveedor particular. Para enviar a casillas reales habrá que configurar las credenciales del proveedor en el entorno del backend, validar el remitente y los registros DNS del dominio, definir `FRONTEND_URL` con la URL pública y mantener un worker activo en el alojamiento. Las credenciales no se guardan en GitHub ni en Netlify.

No hace falta una migración nueva para esta funcionalidad: se reutilizan `jobs`, `failed_jobs` y `password_reset_tokens`, que ya existen.

## Pruebas automatizadas

```bat
php artisan test --filter=EmailNotificationsTest
php artisan test --filter=PasswordResetTest
```

Estas pruebas usan SQLite en memoria y un transporte de correo en memoria. No envían correos reales ni modifican las cuentas de desarrollo. Comprueban destinatarios, enlaces, traducciones, rechazo de duplicados, confirmación de transacciones, cifrado del trabajo de recuperación y reintentos ante fallos del transporte.
