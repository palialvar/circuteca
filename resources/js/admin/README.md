# Administración de Circuteca

Panel de administración de Laravel + Vue Options API, disponible en `/admin`.

## Acceso inicial

Desde la raíz del proyecto:

```bat
php artisan migrate
php artisan admin:grant tu-email@ejemplo.com
```

Reemplazar el email por el de una cuenta existente y activa. El comando no crea
usuarios, no cambia contraseñas y no reactiva cuentas. Cerrar sesión y volver a
ingresar para actualizar el rol en la navegación. Se mostrará el enlace
**Administración**. También se puede abrir `http://127.0.0.1:5173/admin`.

El registro público siempre crea usuarios comunes. Los roles y la activación
se asignan explícitamente desde el panel; no son atributos de asignación masiva
del modelo User.

La opción **Suscriptor** se habilita o retira al crear o editar una cuenta.
Se guarda como `is_subscriber`, independientemente del acceso administrativo:
ser suscriptor no permite administrar la aplicación. Las cuentas existentes y
los registros públicos comienzan sin suscripción. Habilita `/comunidad` y su API
exclusiva, también accesible a administradores. No realiza cobros. El estado se incluye en la sesión (`/api/me`).

## Organización

- `app/Http/Controllers/Admin`: validación y respuestas de la API.
- `app/Http/Middleware/Admin`: protección del panel y cuentas activas.
- `app/Services/Admin`: consultas de estadísticas y gestión de usuarios.
- `app/Console/Commands/Admin`: habilitación inicial de administradores.
- `routes/admin.php`: rutas `/api/admin`, cargadas desde las rutas web para
  conservar autenticación de sesión y CSRF.
- `resources/js/admin/pages`: resumen, listado de usuarios y alta/edición.
- `resources/js/admin/components`: layout y formulario reutilizable.
- `resources/js/admin/services`: consultas a través del `api.js` existente.
- `resources/js/admin/router`: rutas del panel integradas al router principal.
- `tests/Feature/Admin`: permisos, validaciones, gestión y conservación de datos.

## Funcionalidades

- Resumen de usuarios, ejemplares, wishlists, préstamos, regalos y reservas.
- Búsqueda por nombre o email y filtro de cuentas activas/desactivadas.
- Páginas de 20 usuarios.
- Alta con contraseña inicial y edición de nombre, email, ciudad y rol.
- Desactivación y reactivación; no existe eliminación definitiva de usuarios.

Los préstamos activos son movimientos de tipo `loan` con estado `loaned`. Los
regalos entregados son movimientos de tipo `gift` con estado `delivered`. Los
regalos públicos usan el mismo alcance que el catálogo: propietarios activos,
disponibilidad para regalo y ausencia de circulación o reserva activa.

## Desactivación

Conserva libros, wishlist, solicitudes, préstamos e historial. Impide iniciar
sesión y bloquea las cuentas desactivadas en las solicitudes siguientes. Se
eliminan sus sesiones de base de datos y tokens de recuperación pendientes; se
renueva el token de recuerdo. Los regalos desaparecen del catálogo mientras la
cuenta está desactivada y reaparecen al reactivarla si siguen disponibles.

Las cuentas desactivadas no aparecen en la búsqueda de personas y no pueden
recibir nuevas solicitudes de amistad o de libros. Las relaciones y movimientos
existentes se conservan.

El administrador no puede desactivar su propia cuenta ni quitarse su rol. Los
cambios de cuentas y su registro de actividad se guardan en una transacción.

## Comprobaciones

```bat
php artisan test --filter=Admin
php artisan test --testsuite=Feature
npm run build
```

Las pruebas de backend utilizan SQLite en memoria y no modifican las cuentas
de desarrollo.
