# Notificaciones push

Se envían avisos por mensajes nuevos y solicitudes de libros (préstamo/regalo) o de círculo. Cada dispositivo se activa voluntariamente en **Tu Perfil → Notificaciones**. Los avisos abren el chat del remitente o Tu Círculo; no incluyen el contenido privado del mensaje.

## Preparar producción

1. Ejecutar `php artisan push:generate-keys` una sola vez. Guarda las variables en `storage/app/private/webpush.env`, ignorado por Git, sin imprimir las claves. Conservarlas: cambiarlas requiere suscribir nuevamente los dispositivos.
2. Copiar las cuatro variables de ese archivo al entorno de Laravel Cloud: `WEBPUSH_ENABLED`, `WEBPUSH_PUBLIC_KEY`, `WEBPUSH_PRIVATE_KEY`, `WEBPUSH_SUBJECT`. La clave privada solo va en Laravel, nunca en Netlify ni en variables `VITE_*`.
3. Desplegar el backend, instalar Composer desde el lock, ejecutar `php artisan migrate --force` y reconstruir la caché de configuración durante el build. Mantener la cola administrada activa; Laravel Cloud reinicia sus workers automáticamente al desplegar.
4. Desplegar el frontend para publicar el service worker actualizado. Abrir de nuevo la app y activar las notificaciones desde Tu Perfil.

Hasta configurar ambas claves y `WEBPUSH_ENABLED=true`, el envío queda desactivado. La API de configuración no expone claves privadas ni suscripciones de otras personas. No se necesitan credenciales Firebase.

En Windows, si OpenSSL no encuentra su configuración, definir `OPENSSL_CONF` con la ruta de `extras/ssl/openssl.cnf` de PHP **antes** de ejecutar el comando. La configuración privada de este entorno ya se generó en el archivo indicado.

## Comportamiento y privacidad

- Requiere HTTPS y soporte del navegador. En iPhone/iPad debe abrirse la PWA instalada en la pantalla de inicio, con una versión compatible de iOS (16.4 o posterior).
- El permiso se solicita exclusivamente al tocar Activar. Se puede desactivar para este dispositivo desde el mismo panel o bloquear desde el navegador.
- Las suscripciones se cifran en la base y solo se usan endpoints HTTPS de los servicios admitidos (Google, Mozilla, Microsoft y Apple). El transporte no sigue redirecciones.
- Las notificaciones se procesan después de confirmar la transacción. Los reintentos de envío del chat no generan otro evento. Antes de enviar se comprueba que la cuenta esté activa, que el mensaje no se haya leído y que la solicitud siga pendiente o reservada.
- Las suscripciones expiradas se eliminan. Una etiqueta por evento evita multiplicar avisos visibles si el transporte reintenta.
- Al cerrar sesión se desvincula la suscripción de este dispositivo, se cancela localmente y se borran sus avisos. El service worker verifica también la cuenta activa persistida en IndexedDB; no muestra notificaciones de otra cuenta en un equipo compartido.
- El acceso se recuerda por 30 días mediante la cookie segura de Laravel. Cerrar sesión invalida el acceso recordado; una cuenta desactivada no puede conservarlo.

## Verificar

Con dos cuentas y dispositivos/perfiles independientes, activar las notificaciones en la cuenta receptora. Enviar un mensaje, una solicitud de libro y una solicitud de círculo desde la otra cuenta. Verificar el aviso con la app cerrada y el destino al tocarlo. Leer el mensaje antes de procesar la cola debe omitir ese aviso. Cerrar sesión y repetir desde la otra cuenta no debe mostrar un aviso en el dispositivo desvinculado.

Pruebas automatizadas: `php artisan test --filter='PushNotificationTest|PersistentSessionTest'` y `node --test tests/Frontend/Pwa.test.mjs tests/Frontend/PushNotifications.test.mjs`.

Revisión local: compilación correcta, 61 pruebas de backend relacionadas y 18 pruebas de frontend aprobadas; activación y desactivación verificadas en Chrome a 1440 y 360 px con suscripciones simuladas y service worker real. La entrega a un teléfono requiere publicar, configurar las claves y conceder permiso en ese dispositivo. La suite general conserva expectativas anteriores sobre estados de regalo, cuatro accesos en la nav y formularios de acceso; esas pruebas no forman parte de esta validación aprobada.
