# Almacenamiento de imágenes de Circuteca

## Funcionamiento local

No es necesario publicar la aplicación ni tener una cuenta de almacenamiento.
Los valores predeterminados conservan las carpetas actuales:

| Configuración | Disco | Carpeta |
| --- | --- | --- |
| `BOOK_COVERS_DISK=public` | Portadas públicas | `storage/app/public/book-covers` |
| `PROFILE_PHOTOS_DISK=local` | Fotos privadas | `storage/app/private/profile-photos` |

Estos valores están documentados en `.env.example`. Si no están en el `.env`
local, Laravel usa los mismos valores predeterminados.

Las referencias guardadas en la base de datos son rutas relativas, no el archivo
ni su contenido. Las portadas importadas de Google Books conservan sus URLs externas.
Las imágenes existentes siguen funcionando con la configuración local.

El formulario de carga manual permite elegir fotos JPG, PNG y WebP de hasta
20 MB y 50 megapíxeles. Antes del envío, el navegador aplica la orientación
de la foto, reduce sus dimensiones a un máximo de 800 × 1200 píxeles y comprime
la portada hasta 300 KB. Conserva las proporciones, no recorta ni amplía
imágenes pequeñas. En navegadores sin codificación WebP puede enviar PNG;
el servidor siempre genera la versión final en WebP.

El servidor sigue validando archivos de hasta 2 MB y 2000 × 3000 píxeles antes
de decodificarlos. Aplica la orientación EXIF si recibe un JPEG, vuelve a
optimizarlo y guarda únicamente el WebP final, sin los metadatos de la foto.
No se conserva una copia del original. Las portadas ya guardadas no se modifican.
El procesamiento usa **Intervention Image 4** y su integración oficial con Laravel
(`intervention/image-laravel`). La configuración está en
`config/intervention-image.php`: driver GD, orientación automática, imágenes estáticas
y eliminación de metadatos. `BookCoverService` recibe el procesador por inyección
de dependencias y utiliza `scaleDown()` y el codificador WebP de la librería.
Ya no administra imágenes GD manualmente ni llama a `imagedestroy()`.

Para esta operación, PHP necesita GD con soporte WebP, Mbstring y la extensión EXIF,
tanto en local como al configurar Laravel Cloud. `composer install` instala la
librería y Laravel registra automáticamente su proveedor de servicios.

Las fotos de perfil conservan su comportamiento: JPG, PNG o WebP, hasta 2 MB.
El cambio de optimización corresponde únicamente a las portadas de carga manual.

Las fotos se sirven a través de `/api/profile/photo` o `/api/circle/{user}/photo`.
Laravel comprueba la sesión y la relación aceptada antes de enviar el contenido.
La respuesta usa streaming, `private, no-store` y `nosniff`, y no publica una URL
directa al archivo privado. No depende de `path()`, por lo que también funciona
cuando el archivo está almacenado remotamente.

## Preparación para Laravel Cloud

El adaptador S3 de Flysystem ya está incluido en Composer. No hay credenciales
reales, recursos de Cloud ni servicios de pago configurados en este cambio.

Cuando se publique:

1. Crear un bucket público para portadas y asignarle el disco `book_covers`.
2. Crear otro bucket **privado** para fotos y asignarle el disco `profile_photos`.
3. Adjuntar ambos al entorno de Laravel Cloud. Cloud registra los discos y sus
   credenciales. Comprobar que el público tenga una URL pública disponible.
4. Configurar en ese entorno:

   ```dotenv
   BOOK_COVERS_DISK=book_covers
   PROFILE_PHOTOS_DISK=profile_photos
   ```

5. Configurar `APP_URL` con la dirección HTTPS del backend y desplegar.
6. Verificar una portada pública y una foto desde la cuenta propietaria, una
   cuenta del círculo aceptada y una cuenta sin relación.

Laravel Cloud define la visibilidad para **todo el bucket**: no admite mezclar
archivos públicos y privados dentro del mismo. No agregar opciones de visibilidad
por archivo para R2; el proveedor no admite ACL por objeto.
La aplicación rechaza usar el mismo disco para fotos y portadas, o un disco
declarado público para fotos. La visibilidad real del bucket debe comprobarse
también en Cloud: dos nombres de disco no garantizan dos buckets diferentes.

Documentación oficial:
- [Laravel: almacenamiento](https://laravel.com/docs/13.x/filesystem)
- [Laravel Cloud: Object Storage](https://laravel.com/cloud/docs/resources/object-storage)

## Trasladar imágenes existentes al publicar

Cambiar las variables **no copia los archivos**. Para conservar los actuales:

1. Hacer un respaldo de la base y de ambas carpetas de imágenes.
2. Suspender temporalmente las cargas, reemplazos y eliminaciones mientras se copia.
3. Copiar `book-covers/` al bucket público y `profile-photos/` al privado,
   conservando exactamente las rutas relativas y nombres de archivo.
4. Comprobar cantidad e integridad de los archivos copiados.
5. Activar las variables del nuevo almacenamiento y desplegar.
6. Verificar acceso y permisos antes de reanudar las modificaciones.
7. Conservar el respaldo hasta confirmar que todas las referencias funcionan.

No hace falta una migración de base de datos porque las rutas siguen siendo las
mismas. No cambiar la configuración en local para que apunte a buckets vacíos.

## Pruebas

```console
php artisan test --filter=ImageStorageTest
php artisan test --filter=ManualBookCoverTest
node --test tests/Frontend/BookCoverImage.test.mjs
php artisan test --testsuite=Feature
```

Las pruebas utilizan discos simulados y SQLite en memoria. Comprueban selección
del disco, URLs de portadas, streaming sin ruta física, permisos de fotos,
reemplazo, eliminación, limpieza si falla el guardado y compatibilidad del
adaptador S3. No se conectan a una cuenta real de almacenamiento.

## Dependencias antes de publicar

Al incorporar el adaptador, `composer audit` detectó ocho avisos en cinco
dependencias ya existentes: Laravel Framework y los componentes Symfony
HttpFoundation, HttpKernel, Mime y Routing. Ninguno corresponde a los cinco
paquetes incorporados para S3. La actualización de esas dependencias queda como
tarea de mantenimiento antes de publicar, con una nueva ejecución de las pruebas.
