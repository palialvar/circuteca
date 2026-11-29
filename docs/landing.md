# Landing «Conocé Circuteca»

La página pública está disponible en `/conoce-circuteca`, con el nombre de ruta `about`. El catálogo público de regalos conserva la ruta `/`, a la que sigue dirigiendo el imagotipo.

El enlace **Conocé Circuteca** se muestra en la navegación de invitados. En mobile, el menú hamburguesa de invitados permite abrir este enlace, Ingresar y Crear cuenta. La página también se puede visitar teniendo una sesión iniciada.

## Componentes

- `resources/js/pages/AboutPage.vue`: contenido de las secciones, carrusel de editoriales y avisos de suscripción/documentos legales.
- `resources/js/components/LandingFeature.vue`: distribución de los bloques con título, fotografía, descripción y ejemplo; alterna las columnas en desktop y ordena el contenido en mobile.
- `resources/js/components/LandingFooter.vue`: navegación, contacto, Instagram y botones de documentos legales.
- `resources/js/components/InstallApp.vue`: comparte la instalación PWA con el resto de la aplicación; su variante `landing` incluye las instrucciones cuando el navegador no ofrece el aviso de instalación.

Se mantiene Vue con **Options API**, Vue Router y los colores/tipografía existentes. No se agregó una biblioteca visual ni una dependencia nueva.

## Acciones

- **Instalá ahora / Descargá ahora:** solicita la instalación cuando el navegador la permite. Si no está disponible, explica cómo instalar desde el navegador. En desarrollo con `npm run dev` no se registra el service worker; la comprobación completa de PWA se hace con el build y `npm run preview`.
- **Buscar un libro:** el ejemplo enlaza a Tu Biblioteca; si la persona es invitada, se solicita iniciar sesión. La landing no consulta Google Books ni modifica una colección.
- **Carga manual:** enlaza al formulario protegido y conserva ese destino durante el ingreso.
- **Tu Wishlist:** utiliza su ruta real y sus permisos existentes.
- **Catálogo público / Catálogo Circular:** lleva al catálogo de regalos de inicio.
- **Flechas de editoriales:** cambian el orden de las dos tarjetas del diseño, con controles accesibles.
- **Suscribite:** muestra **Próximamente**. No se realizan cobros ni se activan beneficios.
- **Política de privacidad / Términos y Condiciones:** muestran un aviso de documento próximamente. No se inventaron textos legales; falta incorporar los documentos definitivos.
- El correo e Instagram del footer se tomaron del diseño. Son enlaces de contacto; no se envían mensajes automáticamente.

Las tarjetas y fechas de ejemplo ilustran las funcionalidades: no corresponden a datos de cuentas consultadas desde la API.

## Imágenes

Los recursos se descargaron de Figma a **`frontend/public/landing/`**. Las imágenes de la página se sirven con rutas locales `/landing/...`; no dependen de enlaces temporales de Figma. El imagotipo existente coincide con el exportado y se reutiliza desde la navegación global.

Se conservaron las ilustraciones y fotografías de ambos frames, incluyendo el teléfono del hero y la captura de ejemplo superpuesta a la biblioteca en mobile. Las fotos de secciones inferiores usan carga diferida. Los SVG de flechas y redes mantienen sus proporciones y tamaños originales.

Referencias:

- [Landing desktop](https://www.figma.com/design/idKtJJhQdcAom8P67XHKAo/Circuteca?node-id=2074-30).
- [Landing mobile](https://www.figma.com/design/idKtJJhQdcAom8P67XHKAo/Circuteca?node-id=2111-46).

## Comprobaciones

```bat
node --test tests/Frontend/*.test.mjs
npm run build
```

Con Vite activo en el puerto 5173:

```bat
node scripts/check-landing.mjs
```

La revisión utiliza un perfil temporal de Chrome sin cuentas reales. Comprueba cinco anchos (1440, 1024, 768, 412 y 360 px), imágenes, desbordes, menú móvil, carrusel, aviso de suscripción y redirección del formulario protegido. Guarda capturas y medidas en `storage/app/private/ui-review/`.
