# Instalar Circuteca como PWA

Circuteca se puede instalar como una aplicación web progresiva (PWA). Se abre en su propia ventana y utiliza el ícono de los libros. No hace falta publicarla en una tienda de aplicaciones.

Esta primera versión permite **instalar la aplicación**. La biblioteca, las solicitudes y las demás funciones siguen necesitando internet. No se descargan libros ni datos de cuentas para consultarlos sin conexión. Cuando no puede abrir una página por falta de conexión, muestra un aviso propio de Circuteca.

## Probar en esta computadora

1. Mantené Laravel funcionando en su terminal habitual:

   ```bat
   php artisan serve
   ```

2. En otra terminal, desde la raíz del proyecto, compilá el frontend:

   ```bat
   npm run build
   ```

3. Iniciá la vista previa del frontend compilado:

   ```bat
   npm run preview
   ```

4. Abrí **http://127.0.0.1:4173** en una ventana normal de Chrome o Edge. La vista previa dirige `/api` a Laravel en el puerto 8000.

5. Cuando el navegador habilite la instalación, usá **Instalar Circuteca** dentro de la página, el ícono de instalación de la barra de direcciones o la opción de instalación del menú del navegador. Confirmá la instalación. La disponibilidad y el momento en que aparece el aviso dependen del navegador.

Para comprobarlo en DevTools, abrí **Application → Manifest** y **Application → Service Workers**. El manifiesto debe identificar a Circuteca y el worker debe estar activo. Para simular una desconexión del worker, usá la opción **Offline** de ese panel.

`npm run dev` sigue funcionando en el puerto 5173 para programar. **El service worker solo se registra en el build**, para evitar que la caché interfiera con la recarga de Vite. Por eso la prueba completa de instalación se hace con `npm run preview`.

La instalación local del puerto 4173 depende de que esa vista previa y Laravel sigan activos. No equivale a publicar la aplicación. Además, el puerto forma parte del origen: 5173, 4173 y el futuro dominio público tienen almacenamiento e instalaciones independientes. No uses incógnito para probar la instalación.

Para detener la vista previa, presioná `Ctrl+C` en su terminal. No es necesario detener Laravel ni Vite para cerrarla.

## Instalar en mobile

La aplicación publicada debe estar disponible por **HTTPS**. Abrir desde el celular una dirección HTTP de la red local, como `http://192.168...`, no ofrece las mismas capacidades que `127.0.0.1` en la computadora. En el celular, `127.0.0.1` apunta al propio teléfono.

- **Android:** abrí la dirección HTTPS en Chrome o un navegador compatible y utilizá **Instalar Circuteca** o la opción de instalación del menú.
- **iPhone o iPad:** abrí la dirección HTTPS en Safari, tocá **Compartir** y elegí **Agregar a inicio** o **Añadir a pantalla de inicio**. Confirmá con **Agregar**. Circuteca muestra estas instrucciones dentro de la página.

Los nombres de las opciones pueden variar según la versión y el idioma del sistema. La instalación también depende del soporte del navegador; no todos ofrecen un botón programático.

## Archivos y funcionamiento

- `frontend/public/manifest.webmanifest`: nombre, colores, ruta inicial, modo de ventana e íconos de instalación.
- `frontend/public/icons/`: PNG de 192 y 512 píxeles, variante maskable con margen para los recortes de Android e ícono de 180 píxeles para Apple.
- `frontend/public/offline.html`: aviso público sin conexión.
- `resources/js/components/InstallApp.vue`: botón de instalación e instrucciones para iPhone, usando Options API.
- `resources/js/services/pwa.js`: registro del service worker al cargar el frontend compilado.
- `resources/js/pwa/service-worker.js`: política de caché y respuesta sin conexión.
- `scripts/pwaPlugin.js`: genera `dist/service-worker.js` durante `npm run build`, con una versión basada en los archivos publicados.
- `index.html`: enlaces al manifiesto y al ícono de Apple.
- `vite.config.js`: activa la generación del worker y la vista previa local.

Solo se guardan recursos estáticos públicos incluidos explícitamente en el build: código, estilos, íconos, logo y aviso sin conexión. La API, las fotos de perfil, las portadas de usuarios, los formularios y los enlaces de recuperación no se almacenan en esa caché. Las navegaciones consultan siempre la red.

Las actualizaciones siguen el ciclo normal del navegador: un worker nuevo espera a que dejen de usarse las ventanas controladas por la versión anterior. No se fuerza una recarga mientras alguien está completando un formulario. Al activar una versión nueva se eliminan únicamente las cachés estáticas anteriores de Circuteca.

## Publicación futura

En el hosting del frontend se publica el contenido de `dist`, después de `npm run build`. El manifiesto y `service-worker.js` deben poder abrirse desde la raíz del dominio. El sitio necesita el fallback de rutas de Vue Router; `/api` debe conservar la conexión al backend. El alojamiento y el proveedor de correo son independientes de la instalación PWA.

No se modificaron migraciones ni el inicio de sesión de Laravel para esta funcionalidad. Tampoco se agregaron notificaciones push: los avisos por correo siguen funcionando por separado.

## Comprobaciones

```bat
node --test tests/Frontend/Pwa.test.mjs
npm run build
```

Con `npm run preview` activo, también se puede ejecutar:

```bat
node scripts/check-pwa.mjs
```

Esta última comprobación utiliza Chrome sin ventana con un perfil temporal, valida el manifiesto, revisa los criterios de instalación y comprueba el aviso sin conexión. No utiliza cuentas ni cookies del navegador habitual. Por defecto busca Chrome en su ubicación habitual de Windows; `CHROME_PATH` permite indicar otro ejecutable compatible.

Para regenerar los PNG desde el favicon SVG existente:

```bat
node scripts/generate-pwa-icons.mjs
```

Referencias: [instalación de PWA](https://developer.mozilla.org/en-US/docs/Web/Progressive_web_apps/Guides/Making_PWAs_installable), [ciclo y actualizaciones del service worker](https://web.dev/learn/pwa/service-workers).
