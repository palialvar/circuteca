# Imágenes en mensajes

El chat permite una imagen por mensaje, con texto opcional. En el formulario se
puede previsualizar y quitar el archivo. Si falla el envío, se conservan el texto,
la imagen y el identificador de reintento hasta confirmar el guardado.

- Entrada: JPG, PNG o WebP, hasta 8 MB, 6000 píxeles por lado y 24 megapíxeles.
- Salida: WebP de hasta 1600 × 1600 píxeles y 500 KB, sin metadatos EXIF.
- Procesamiento: Intervention Image, ya instalado para las portadas.
- Base de datos: `messages.image_path` y `messages.image_disk`; no se guardan bytes.
- Almacenamiento: carpeta `chat-images/` dentro del disco privado de perfiles.
  En local es `storage/app/private/chat-images/`. En Cloud usa el bucket privado
  configurado con `PROFILE_PHOTOS_DISK`, sin crear otro recurso.
- Opcionalmente `CHAT_IMAGES_DISK` permite elegir otro disco privado.
- Lectura: `GET /api/messages/{message}/image`, con sesión y autorización para
  los dos participantes. No se publican URLs del bucket y la respuesta usa
  `private, no-store`. El service worker excluye las rutas `/api/`.

`POST /api/conversations/{conversation}/messages` recibe JSON para texto o
`multipart/form-data` cuando hay imagen. Conserva el UUID `client_id` para evitar
duplicados. Si falla el registro del mensaje, se elimina el adjunto recién creado.

Antes de publicar, aplicar las migraciones del chat en el backend:

```sh
php artisan migrate --force
```

El servidor debe permitir peticiones de más de 8 MB (`post_max_size`) y archivos
de al menos 8 MB (`upload_max_filesize`). Los límites efectivos y permisos se
validan nuevamente en Laravel. No se necesitan librerías ni servicios nuevos.
