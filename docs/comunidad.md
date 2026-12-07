# Comunidad

La página `/comunidad` y todos los endpoints `/api/community/*` requieren una cuenta
activa con `is_subscriber=true` o permisos administrativos. La suscripción se habilita
únicamente desde Administración; el registro público y la edición del perfil no
permiten asignarla. No se realizan cobros.

Los beneficios de Futurock y El Gato y la Caja son ejemplos explícitamente simulados:
no representan acuerdos ni descuentos vigentes.

## Organización

- `CommunityPage.vue`: carga, paginación y acciones del feed.
- `CommunityBenefits.vue`: carrusel manual con controles accesibles.
- `CommunityPostForm.vue`: texto, archivo y vista previa local.
- `CommunityPostCard.vue`: publicación y confirmación de eliminación.
- `CommunityComments.vue`: comentarios paginados y formulario.
- `services/community.js`: peticiones con sesión y CSRF mediante `api.js`.
- `EnsureSubscriber`: autorización en cada petición, incluidas las imágenes.
- `CommunityController`: validación, autoría, respuestas y moderación.
- `CommunityImageService`: reducción y almacenamiento privado de imágenes.
- `community_posts` y `community_comments`: contenido y relaciones con usuarios.

## Archivos

Una imagen por publicación; entrada JPG, PNG o WebP de hasta 8 MB, 6000 píxeles por
lado y 24 megapíxeles. Se convierte a WebP sin EXIF, con un máximo de 1600 píxeles
por lado y 500 KB. La base guarda su ruta y disco, nunca el binario.

`COMMUNITY_IMAGES_DISK` permite elegir otro disco privado. Si no se configura,
reutiliza `PROFILE_PHOTOS_DISK`, compatible con el bucket privado de Laravel Cloud.
Los archivos se guardan en `community-images/` y se sirven mediante una ruta
autorizada; no se publican URLs directas del bucket. No agregar
`COMMUNITY_IMAGES_DISK=local` en producción: dejarlo sin configurar para utilizar
el bucket de perfiles o indicar otro disco privado conectado.

El autor puede eliminar su contenido y el administrador puede moderarlo.
Eliminar una publicación elimina sus comentarios y su imagen. La baja de una
suscripción bloquea nuevas consultas y operaciones, sin borrar las publicaciones
anteriores. Los autores desactivados se excluyen del feed.

## Preparación y comprobación

```bash
php artisan migrate
php artisan test --filter='CommunityTest|SubscriberTest'
npm run build
node scripts/check-community.mjs
```

La revisión visual usa Chrome y respuestas ficticias; no cambia cuentas reales.
En producción, ejecutar las migraciones del rol y del feed antes de habilitar el
frontend. Para probar localmente, un administrador debe habilitar Suscriptor a
una cuenta desde el panel; luego cerrar e iniciar sesión para actualizar la nav.
