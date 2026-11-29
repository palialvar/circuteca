import { readFile, writeFile, mkdir } from 'node:fs/promises';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { createHash } from 'node:crypto';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const output = resolve(root, 'docs/guia-flujo-buscar-agregar-libro.html');
const sources = new Map();
const pages = [];
const escape = value => String(value).replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;');
const paragraph = text => `<p>${text}</p>`;
const bullets = entries => `<ul>${entries.map(text => `<li>${text}</li>`).join('')}</ul>`;
const table = (headings, rows) => `<table><thead><tr>${headings.map(text => `<th>${text}</th>`).join('')}</tr></thead><tbody>${rows.map(row => `<tr>${row.map(text => `<td>${text}</td>`).join('')}</tr>`).join('')}</tbody></table>`;
const note = (title, text) => `<aside class="note"><strong>${title}</strong><p>${text}</p></aside>`;

async function source(path) {
    if (!sources.has(path)) {
        const text = (await readFile(resolve(root, path), 'utf8')).replaceAll('\r\n', '\n');
        sources.set(path, { text, lines: text.split('\n'), hash: createHash('sha256').update(text).digest('hex').slice(0, 12) });
    }
    return sources.get(path);
}

async function excerpt(path, first, last, extra = 0) {
    const { lines } = await source(path);
    const start = lines.findIndex(line => line.includes(first));
    if (start < 0) throw new Error(`No se encontró ${first} en ${path}`);
    const end = last ? lines.findIndex((line, index) => index >= start && line.includes(last)) + extra : start;
    if (end < start) throw new Error(`No se encontró el cierre ${last} en ${path}`);
    return lines.slice(start, end + 1).map((text, index) => ({ text, number: start + index + 1 }));
}

async function method(path, name, kind = 'php') {
    const { lines } = await source(path);
    const start = lines.findIndex(line => kind === 'php'
        ? new RegExp(`^    (public|private|protected) function ${name}\\(`).test(line)
        : new RegExp(`^        (async )?${name}\\(`).test(line));
    if (start < 0) throw new Error(`No se encontró el método ${path}::${name}`);
    const closing = kind === 'php' ? '    }' : '        },';
    let end = start;
    if (!lines[start].endsWith('{}')) {
        end = lines.findIndex((line, index) => index > start && line === closing);
    }
    if (end < start) throw new Error(`No se encontró el cierre de ${name}`);
    return lines.slice(start, end + 1).map((text, index) => ({ text, number: start + index + 1 }));
}

function add(title, body, label = 'GUÍA DE ESTUDIO', toc = true) {
    pages.push({ title, body, label, toc });
}

function listing(path, lines) {
    const first = lines[0]?.number;
    const last = lines.at(-1)?.number;
    return `<div class="source-path">${escape(path)} · líneas ${first}–${last}</div><div class="code">${lines.map(line => `<div class="code-line"><span class="line-number">${line.number}</span><span class="source-code">${escape(line.text) || ' '}</span></div>`).join('')}</div>`;
}

function codePages(title, path, lines, explanation, notes = []) {
    const chunks = [];
    let chunk = [];
    let rows = 0;
    for (const line of lines) {
        const cost = Math.max(1, Math.ceil(line.text.length / 94));
        if (rows + cost > 33 && chunk.length) {
            chunks.push(chunk);
            chunk = [];
            rows = 0;
        }
        chunk.push(line);
        rows += cost;
    }
    if (chunk.length) chunks.push(chunk);
    chunks.forEach((part, index) => add(
        index ? `${title} · continuación ${index + 1}` : title,
        (index ? paragraph('Continuación del mismo bloque. Los números de la izquierda corresponden a las líneas reales del archivo.') : paragraph(explanation))
            + listing(path, part)
            + (index === chunks.length - 1 && notes.length ? bullets(notes) : ''),
        'CÓDIGO DEL PROYECTO',
        index === 0,
    ));
}

const logo = 'data:image/png;base64,' + (await readFile(resolve(root, 'frontend/public/logo.png'))).toString('base64');
add('Buscar y agregar un libro', `
    <img class="logo" src="${logo}" alt="Circuteca">
    <p class="eyebrow">GUÍA PARA ENTENDER Y EXPLICAR TU APLICACIÓN</p>
    <h1>Buscar y agregar<br>un libro</h1>
    <p class="lead">Del clic en Vue al guardado en Laravel y la base de datos.</p>
    <div class="cover-band">Búsqueda combinada · catálogo compartido · ejemplares independientes</div>
    <p>Versión del código revisada el <strong>17 de noviembre de 2026</strong>.</p>
    ${note('La idea principal', 'Un <code>Book</code> conserva los datos bibliográficos de una edición. Cada copia física se registra como un <code>LibraryItem</code>, con propietario, lectura, disponibilidad y puntaje propios.')}
    <p>El recorrido principal utiliza el buscador de <strong>Tu Biblioteca</strong>. La carga manual se explica como una variante al final.</p>
    <p class="small">Los IDs, usuarios y datos de los ejemplos son ficticios. Los bloques de código se extraen de tus archivos reales. Esta guía documenta el código; no contiene instrucciones para reemplazarlo.</p>
`, 'CIRCUTECA', false);

add('Cómo estudiar esta guía',
    paragraph('Leela en tres pasadas. No hace falta memorizar todos los archivos para poder explicar el flujo.')
    + table(['Pasada', 'Qué buscar'], [
        ['1 · Entender', 'Ubicá frontend, backend, Book y LibraryItem. Contá el recorrido sin mencionar funciones.'],
        ['2 · Seguir el código', 'Abrí los archivos junto al PDF y seguí los métodos y sus números de línea.'],
        ['3 · Defender decisiones', 'Explicá reutilización, validación, transacciones, duplicados y fallas de Google.'],
    ])
    + paragraph('Cada dossier indica qué recibe el archivo, qué decide y qué entrega. Los bloques largos continúan en la página siguiente, sin omitir líneas del método seleccionado.')
    + note('Alcance', 'Se explica el código que interviene en buscar, seleccionar, incorporar y volver a mostrar un libro. Los métodos de eliminar, puntuar o prestar se identifican cuando comparten un archivo, pero no se desarrolla su flujo completo.')
    + bullets(['<strong>Frontend:</strong> lo que ocurre en el navegador con Vue.', '<strong>Backend:</strong> las reglas y operaciones que ejecuta Laravel.', '<strong>Persistencia:</strong> la información que queda guardada y sobrevive a una recarga.'])
);

add('1 · Las partes de Circuteca',
    paragraph('Circuteca utiliza Vue con Options API para la interfaz y Laravel para recibir peticiones, validar, autorizar y guardar datos. Se comunican mediante HTTP y JSON.')
    + table(['Parte', 'Dónde está', 'Responsabilidad'], [
        ['Páginas', 'resources/js/pages', 'Coordinan datos, acciones y navegación de cada pantalla.'],
        ['Componentes', 'resources/js/components', 'Buscadores, formularios, tarjetas, modales y listados.'],
        ['Servicios JS', 'resources/js/services', 'Comunicación con la API y sesión compartida.'],
        ['Router Vue', 'resources/js/router', 'Asocia URLs con páginas y protege la navegación.'],
        ['Rutas Laravel', 'routes/web.php', 'Dirigen cada petición al controlador y aplican middleware.'],
        ['Controladores', 'app/Http/Controllers', 'Reciben y validan datos; coordinan respuestas.'],
        ['Servicios PHP', 'app/Services', 'Resuelven búsquedas, importación y reglas reutilizables.'],
        ['Modelos', 'app/Models', 'Eloquent consulta y guarda registros y relaciones.'],
    ])
    + note('Vite y Bootstrap', 'Vite inicia y compila el frontend. Bootstrap aporta una base de estilos, complementada por el CSS de Circuteca. Ninguno decide qué libro se guarda ni quién es su propietario.')
);

add('2 · Book no es tu ejemplar',
    paragraph('Los datos de la edición se separan de los datos de cada ejemplar. Dos personas pueden tener copias del mismo libro y compartir un único registro bibliográfico.')
    + table(['books', 'Valor de ejemplo'], [
        ['id', '25'], ['title / authors', 'Fahrenheit 451 / Ray Bradbury'], ['isbn', 'Identificador de esa edición'],
    ])
    + table(['library_items.id', 'user_id', 'book_id', 'Lectura', 'Disponibilidad'], [
        ['40', '3 · Ana', '25', 'Leyendo', 'Privado'],
        ['41', '8 · Bruno', '25', 'Leído', 'Disponible préstamo'],
        ['42', '3 · Ana', '25', 'Por leer', 'Privado'],
    ])
    + paragraph('Hay <strong>un Book y tres LibraryItem</strong>. Ana tiene dos copias; Bruno, una. Cambiar el puntaje o prestar el ejemplar 40 no cambia los estados de 41 ni de 42.')
    + note('Dónde se guarda la portada', 'El Book conserva una URL externa o una ruta relativa. El archivo de una portada manual se guarda en el almacenamiento configurado, no como contenido binario dentro de la tabla books.')
);

add('3 · El recorrido completo',
    table(['Paso', 'Qué ocurre', '¿Escribe en la base?'], [
        ['1', 'Abrís Tu Biblioteca y Vue consulta sus registros.', 'No'],
        ['2', 'Escribís un título o ISBN y enviás la búsqueda.', 'No'],
        ['3', 'Laravel valida y combina libros locales con Google.', 'No'],
        ['4', 'Vue muestra resultados y seleccionás uno.', 'No'],
        ['5', 'Elegís lectura y confirmás agregar a Biblioteca.', 'Todavía no'],
        ['6', 'Laravel verifica fuente, sesión y posibles repetidos.', 'Puede preparar la clave del catálogo dentro de la operación'],
        ['7', 'Reutiliza Book o crea una edición nueva.', 'Sí, si corresponde'],
        ['8', 'Crea LibraryItem y registra Activity.', 'Sí'],
        ['9', 'Devuelve 201 con el ejemplar creado.', 'Operación confirmada'],
        ['10', 'Vue vuelve a consultar la biblioteca y muestra el éxito.', 'No'],
    ])
    + note('Dos momentos distintos', 'Buscar es consultar. Confirmar la incorporación es guardar. Los resultados nuevos que devuelve Google no se guardan por el solo hecho de aparecer en el buscador.')
);

await source('resources/js/router/index.js');
await source('resources/js/router/guards.js');
await source('resources/js/App.vue');
add('4 · Arranque y navegación',
    paragraph('<code>resources/js/app.js</code> importa estilos, crea la aplicación Vue, incorpora el router y monta <code>App.vue</code> dentro de <code>#app</code>. Espera a que el router esté listo.')
    + listing('resources/js/app.js', (await source('resources/js/app.js')).lines.map((text, index) => ({text, number:index+1})))
    + paragraph('<code>App.vue</code> muestra la estructura compartida y el <code>RouterView</code>. En <code>router/index.js</code>, la ruta <code>/biblioteca</code> muestra <code>CollectionPage</code> con la prop <code>collection: "library"</code>.')
    + paragraph('<code>router/guards.js</code>, mediante <code>createSessionGuard()</code>, espera la sesión y redirige al login si la ruta exige autenticación y no hay usuario. <code>authenticatedDestination()</code> limita los destinos de regreso permitidos.')
    + note('La protección real', 'El guard mejora la navegación. Laravel vuelve a exigir autenticación mediante su middleware auth; ocultar una pantalla no reemplaza la autorización del servidor.')
);

add('5 · Cómo leer Options API',
    table(['Código', 'Qué significa en este flujo'], [
        ['export default', 'Define las opciones del componente Vue.'],
        ['props', 'Datos recibidos del padre, por ejemplo el libro seleccionado.'],
        ['data()', 'Estado propio: query, results, loading, selected, errors.'],
        ['computed', 'Calcula un valor a partir del estado: busy, items, kind.'],
        ['methods', 'Acciones como run(), save(), loadLibrary() o added().'],
        ['watch', 'Reacciona a cambios concretos, como errores o colección actual.'],
        ['mounted()', 'Carga datos o registra listeners al montar el componente.'],
        ['beforeUnmount()', 'Limpia listeners y recursos al salir.'],
        ['this.$emit()', 'Comunica una acción al padre mediante un evento.'],
    ])
    + paragraph('<code>v-model</code> vincula un control con el estado. <code>@submit.prevent</code> ejecuta un método sin recargar el documento. <code>v-if</code> decide qué se renderiza. <code>:disabled</code> vincula el estado de un control a una expresión.')
    + note('Reactividad', 'Cuando una página asigna nuevos datos a library, selected o results, Vue vuelve a renderizar las partes afectadas. No hay que escribir manualmente cada tarjeta en el DOM.')
);

add('6 · CollectionPage.vue coordina la pantalla',
    paragraph('Archivo: <code>resources/js/pages/CollectionPage.vue</code>. Se utiliza para Biblioteca y Wishlist; la prop <code>collection</code> indica cuál se está mostrando.')
    + table(['Parte o método', 'Responsabilidad'], [
        ['data()', 'Guarda library, wishlist, selected, flags de carga, paginado y filtros.'],
        ['kind / items / busy / hasFilters', 'Calculan colección, listado visible, bloqueo de operaciones y filtros activos.'],
        ['mounted() / load()', 'Consultan las colecciones y preparan la primera vista.'],
        ['applyLibraryPage(result)', 'Copia items, page, last_page, total y filter_options de la respuesta.'],
        ['loadLibrary(page)', 'Recarga una página de biblioteca con los filtros actuales.'],
        ['selectBook(book)', 'Guarda la selección que se mostrará para confirmar.'],
        ['added(item, destination)', 'Limpia la selección, informa éxito y actualiza la colección de destino.'],
        ['Otros métodos', 'Gestionan filtros, eliminación, lectura, disponibilidad y puntaje; son flujos adicionales.'],
    ])
    + note('Separación de responsabilidades', 'La página coordina. El buscador obtiene resultados; la confirmación envía la incorporación. La página no realiza directamente la consulta a Google.')
);
codePages('6.1 · Seleccionar y recibir el alta', 'resources/js/pages/CollectionPage.vue', [
    ...await method('resources/js/pages/CollectionPage.vue', 'selectBook', 'js'),
    ...await method('resources/js/pages/CollectionPage.vue', 'added', 'js'),
], 'Estos son los métodos completos que conectan selección, confirmación y actualización de la pantalla.', [
    '<code>selected = book</code> permite mostrar el formulario de confirmación.',
    '<code>added()</code> recibe el evento que emitió el formulario después del guardado.',
    'Biblioteca se vuelve a consultar; la wishlist incorpora el resultado recibido. En mobile se cierra el modal.',
]);

add('7 · AddBookPanel y AddBookDialog',
    paragraph('<code>AddBookPanel.vue</code> reúne <code>BookSearch</code> y <code>BookConfirmation</code>. Recibe selected y estados de bloqueo. Mientras no hay selección muestra la alternativa Carga manual; al seleccionar, muestra la confirmación.')
    + listing('resources/js/components/AddBookPanel.vue', await excerpt('resources/js/components/AddBookPanel.vue', '        <BookConfirmation', '        />'))
    + paragraph('La <code>key</code> distingue un libro local por book_id y uno externo por su ID de Google. El panel transmite los eventos select, added, cancel y busy a la página. <code>navigateManually()</code> evita navegar si hay una operación en curso.')
    + table(['AddBookDialog.vue', 'Qué hace'], [
        ['changeMode()', 'Detecta mobile y elige el destino del panel mediante Teleport.'],
        ['syncDialog()', 'Abre o cierra el dialog y gestiona foco y scroll de la página.'],
        ['requestClose() / handleEscape()', 'Permiten cerrar cuando no hay una operación pendiente.'],
        ['closeFromBackdrop() / onNativeClose()', 'Procesan clic fuera y cierre del elemento dialog.'],
        ['unlockScroll() / beforeUnmount()', 'Restauran el scroll y retiran listeners.'],
    ])
    + note('La lógica es la misma', 'El modal mobile y la columna desktop presentan el mismo panel. Cambia su ubicación, no el endpoint ni la forma de guardar un ejemplar.')
);

codePages('8 · BookSearch.run(): enviar la búsqueda', 'resources/js/components/BookSearch.vue',
    await method('resources/js/components/BookSearch.vue', 'run', 'js'),
    'Archivo: resources/js/components/BookSearch.vue. query es lo escrito; activeQuery es el término de la búsqueda enviada. Se conserva al cambiar de página.', [
        'La primera condición evita enviar búsquedas mientras está bloqueado o cargando.',
        'Antes de consultar limpia resultados, errores y selección anterior; avisa al padre que está ocupado.',
        '<code>await searchBooks()</code> espera la respuesta sin bloquear toda la interfaz.',
        'try guarda resultados; catch conserva el error; finally siempre desactiva la carga.',
    ]);

add('9 · Resultados, selección y limpieza',
    paragraph('<code>BookSearch.vue</code> muestra <code>SearchResults</code> cuando la búsqueda terminó. El formulario usa <code>novalidate</code> para que los errores de Circuteca se presenten junto al campo, con validación autoritativa en Laravel.')
    + table(['Función o bloque', 'Cómo leerlo'], [
        ['selectBook(book)', 'Oculta resultados y emite select con el objeto seleccionado. No guarda en la base.'],
        ['clear()', 'Vacía texto, resultados, avisos, errores y página; recupera el foco en el input.'],
        ['watch errors', 'Espera el render y llama a focusFirstInvalid() cuando cambian errores por campo.'],
        ['SearchResults.resultKey(book)', 'Distingue local-ID y google-ID; varios libros manuales pueden tener Google ID nulo.'],
        ['failedCovers', 'Recuerda portadas fallidas por resultado y muestra Sin portada.'],
        ['Botón Seleccionar', 'Emite select con ese libro. El padre decide el siguiente paso.'],
    ])
    + paragraph('En <code>services/formFeedback.js</code>, <code>focusFirstInvalid(container)</code> busca el primer input, select o textarea marcado con aria-invalid y habilitado, y le da foco. No valida ni guarda datos.')
    + note('Paginado y scroller son distintos', 'La respuesta tiene page y has_more. El scroller contiene visualmente las tarjetas; no determina por sí mismo cuántos resultados consultó el servidor.')
);
await source('resources/js/components/SearchResults.vue');
await source('resources/js/services/formFeedback.js');

codePages('10 · services/books.js: la intención de la petición', 'resources/js/services/books.js',
    await excerpt('resources/js/services/books.js', 'function collectionPath', 'export function createManualBook', -1),
    'Este bloque completo reúne las funciones usadas para buscar, cargar la biblioteca y agregar el libro. La carga manual y la edición siguen más abajo en el mismo archivo.', [
        '<code>collectionPath()</code> admite solo library o wishlist.',
        '<code>searchBooks()</code> envía q y page con URLSearchParams.',
        '<code>loadLibraryPage()</code> agrega los filtros activos a la consulta.',
        '<code>loadBookCollections()</code> consulta biblioteca y wishlist en paralelo con Promise.all.',
        '<code>addBook()</code> envía POST a la colección seleccionada.',
    ]);

codePages('11 · api.js: el transporte compartido', 'resources/js/api.js',
    (await source('resources/js/api.js')).lines.map((text, index) => ({text, number:index+1})),
    'Esta función se utiliza en muchas operaciones. No sabe qué es una edición: prepara la petición HTTP y entrega datos o un error utilizable por la página.', [
        '<code>credentials: same-origin</code> envía las cookies de sesión al mismo origen.',
        'Incluye el token CSRF para la protección de las operaciones de la sesión.',
        'JSON.stringify convierte objetos en JSON. Con FormData deja que el navegador prepare el envío de archivos.',
        'Para 401, 419, 429 y errores 5xx produce mensajes controlados. Los errores por campo quedan en error.errors.',
    ]);

await source('routes/web.php');
add('12 · Las rutas que recibe Laravel',
    paragraph('Archivo: <code>routes/web.php</code>. Las rutas están dentro del prefijo api y del grupo con middleware auth. Aunque responden JSON, utilizan el grupo web para sesiones y protección CSRF.')
    + table(['Petición', 'Controlador', 'Resultado'], [
        ['GET /api/books/search?q=…&page=0', 'BookSearchController::search', 'Libros locales y externos sin guardar resultados.'],
        ['POST /api/library', 'LibraryController::store', 'Nuevo ejemplar vinculado a una edición.'],
        ['GET /api/library?page=1', 'LibraryController::index', 'Biblioteca del usuario, ordenada y paginada.'],
    ])
    + bullets(['<code>Route::get</code> define una consulta; <code>Route::post</code> define el alta.', '<code>[Controller::class, "método"]</code> indica quién recibe la petición.', '<code>auth</code> exige usuario autenticado antes de llegar al controlador.', '<code>throttle</code> limita la frecuencia de algunas peticiones.'])
    + note('Dos routers diferentes', 'Vue Router decide qué pantalla mostrar. Las rutas de Laravel deciden qué operación del servidor ejecutar. /biblioteca y /api/library pertenecen a recorridos distintos.')
);

codePages('13 · BookSearchController: validar y delegar', 'app/Http/Controllers/BookSearchController.php',
    await method('app/Http/Controllers/BookSearchController.php', 'search'),
    'El controlador recibe Request y BookSearchService. Laravel entrega el servicio automáticamente mediante inyección de dependencias.', [
        'trim elimina espacios de los extremos de q.',
        'validate exige texto de 2 a 200 caracteres y una página entre 0 y 50.',
        'Si falla, Laravel devuelve 422; la consulta no continúa.',
        'Si es válido, llama al servicio y devuelve response()->json().',
    ]);

codePages('14 · BookSearchService.search(): catálogo y Google', 'app/Services/BookSearchService.php',
    await method('app/Services/BookSearchService.php', 'search'),
    'Leé el método en tres bloques: primero consulta books; después amplía con Google; al final devuelve un formato común. La búsqueda no crea Book ni LibraryItem.', [
        'str_replace y ESCAPE tratan %, _ y ! como texto literal en la búsqueda local.',
        'whereIn con MIN(id) agrupa coincidencias históricas por identity_key; orderBy ordena por título e ID.',
        'skip y take consultan una página local; la fila adicional sirve para detectar si hay más.',
        'unique evita repetir identidades en la selección local de la página.',
        'findExisting descarta ediciones de Google que ya están guardadas; seen descarta repetidas en la página externa.',
        'Un 503 devuelve coincidencias locales con warning si existen; sin ellas el error continúa hacia el frontend.',
    ]);

add('14.1 · Cómo leer los resultados combinados',
    table(['Función o campo', 'Significado'], [
        ['localResult(Book)', 'Incluye book_id y obtiene la URL de portada desde el modelo.'],
        ['publicMetadata(array)', 'Entrega solo los campos bibliográficos necesarios; no incluye propietarios, emails o estados de copias.'],
        ['book_id: 25', 'Es un registro local seleccionable sin volver a pedir sus metadatos a Google.'],
        ['book_id: null', 'El resultado todavía es externo; se identifica por google_volume_id.'],
        ['page / has_more', 'Permiten avanzar la búsqueda. La página del buscador comienza en 0.'],
        ['warning', 'Informa que no se pudo ampliar con Google y se muestran coincidencias locales.'],
    ])
    + note('Cantidad por página', 'La combinación toma hasta veinte coincidencias locales y una página de hasta veinte resultados de Google antes de filtrar. No equivale a veinte resultados totales ni elimina globalmente todas las posibles repeticiones entre páginas de Google.')
    + paragraph('No se agregó caché: una búsqueda combinada sigue consultando Google. La mejora evita almacenar de nuevo una edición conocida y permite incorporar un resultado local sin consultar sus datos externamente.')
);

codePages('15 · GoogleBooksService: acceder al proveedor', 'app/Services/GoogleBooksService.php',
    (await source('app/Services/GoogleBooksService.php')).lines.map((text,index) => ({text,number:index+1})),
    'Este servicio concentra la dirección de Google, los parámetros, la clave de configuración, los tiempos de espera y el tratamiento de fallas.', [
        '<code>search()</code> reconoce el aspecto de un ISBN y, en ese caso, antepone isbn: a la consulta.',
        '<code>find()</code> obtiene un volumen específico por su ID.',
        '<code>request()</code> exige clave configurada, envía HTTP y procesa reintentos ante conexiones fallidas y algunos errores 5xx.',
        'Un 404 se convierte en 422; una respuesta inválida o no exitosa, en 503.',
        'La clave se obtiene de config; no se envía al navegador ni se incluye en esta guía.',
    ]);

codePages('16 · BookConfirmation.save(): confirmar el destino', 'resources/js/components/BookConfirmation.vue',
    await method('resources/js/components/BookConfirmation.vue', 'save', 'js'),
    'Recibe el Book seleccionado como prop. destination indica library o wishlist; confirmDuplicate habilita otra copia cuando el usuario ya confirmó el aviso.', [
        'Sin estado de lectura para library, muestra un error propio antes de enviar.',
        'Si hay book_id envía ese ID local; si no, envía volume_id. No envía ambos.',
        'reading_status se añade al destino library. confirm_duplicate solo se añade tras la confirmación.',
        'Al recibir el alta emite added. Un 409 con confirm_duplicate muestra el aviso de otra copia; otros errores se muestran como error de operación.',
        'finally libera el estado de guardado y avisa al padre.',
    ]);

add('16.1 · Los datos que viajan al agregar',
    paragraph('Ejemplos ilustrativos de cuerpos JSON enviados a <code>POST /api/library</code>:')
    + `<div class="payload"><strong>Libro local</strong><pre>{\n  "book_id": 25,\n  "reading_status": "reading"\n}</pre></div>`
    + `<div class="payload"><strong>Libro nuevo desde Google</strong><pre>{\n  "volume_id": "identificador-google",\n  "reading_status": "to_read"\n}</pre></div>`
    + paragraph('Para confirmar otra copia se incorpora <code>"confirm_duplicate": true</code>. Los valores internos de lectura son to_read, reading y read. La disponibilidad inicial se decide en Laravel: not_offered, mostrado como Privado.')
    + note('Quién es el propietario', 'El cliente no envía user_id para decidir a quién pertenece el ejemplar. Laravel lo obtiene de $request->user(), es decir, de la sesión autenticada.')
);

codePages('17 · LibraryController.store(): validar y guardar', 'app/Http/Controllers/LibraryController.php',
    await method('app/Http/Controllers/LibraryController.php', 'store'),
    'Es la operación principal de incorporación. Recibe los datos del cliente, resuelve la edición y agrupa los cambios persistentes en una transacción.', [
        'required_without exige una fuente. prohibits evita enviar book_id y volume_id simultáneamente.',
        'exists:books,id verifica que el libro local exista. Rule::in limita los estados admitidos.',
        'resolveMetadata se ejecuta antes de la transacción: evita mantener bloqueos mientras se consulta Google.',
        'lockForUpdate serializa operaciones de ese usuario dentro de la transacción.',
        'matchingBookIds encuentra las referencias de esa edición, incluidos registros históricos; si ya existe una copia, exige confirmación.',
        'createForLibrary reutiliza o crea Book; LibraryItem::create crea el ejemplar y ActivityRecorder registra la acción.',
        'La respuesta es 409 si falta confirmar otra copia, o 201 con el ejemplar creado.',
    ]);

add('17.1 · Por qué usamos una transacción',
    paragraph('Una incorporación no modifica una sola cosa: puede asignar una clave de catálogo, crear el Book, crear el ejemplar y registrar la actividad. Deben confirmarse de forma consistente.')
    + table(['Situación', 'Qué queremos evitar'], [
        ['Falla al registrar actividad', 'Que quede un ejemplar guardado con una operación incompleta.'],
        ['Falla al crear el ejemplar', 'Que quede una edición nueva creada exclusivamente por una operación fallida.'],
        ['Dos altas similares', 'Que se generen nuevas filas bibliográficas idénticas.'],
    ])
    + paragraph('<code>DB::transaction(..., 3)</code> confirma los cambios si la operación termina correctamente y los revierte si una excepción la interrumpe. El segundo argumento habilita reintentos para conflictos de concurrencia que Laravel reconoce.')
    + note('Dos protecciones diferentes', 'El bloqueo del usuario ordena operaciones de su biblioteca. La restricción única de catalog_key protege la identidad bibliográfica cuando la edición se comparte entre usuarios. La transacción no reemplaza la restricción única.')
);

codePages('18 · BookImportService: resolver la fuente', 'app/Services/BookImportService.php', [
    ...await method('app/Services/BookImportService.php', 'resolveMetadata'),
    ...await method('app/Services/BookImportService.php', 'getMetadata'),
    ...await method('app/Services/BookImportService.php', 'localMetadata'),
], 'El mismo servicio entiende resultados locales y externos. Los metadatos son los datos bibliográficos con los que se identifica y prepara la edición.', [
    '<code>resolveMetadata()</code> decide por cuál fuente continuar.',
    '<code>getMetadata()</code> busca primero el ID de Google ya guardado; consulta el proveedor solo si no lo encuentra.',
    '<code>localMetadata()</code> selecciona columnas bibliográficas y usa los casts para recuperar authors y genres como arrays.',
    'Un manual antiguo sin ISBN ni Google ID recibe una identidad calculada a partir de sus datos, sin exponer datos de su propietario.',
]);

codePages('18.1 · Convertir la respuesta de Google', 'app/Services/BookImportService.php',
    await method('app/Services/BookImportService.php', 'metadataFromVolume'),
    'Google y Circuteca no usan exactamente los mismos nombres ni estructuras. Este método transforma el volumen externo al formato que entiende nuestra aplicación.', [
        'Verifica que el ID sea el esperado y que haya título.',
        'identity_key usa el ISBN normalizado cuando existe; si no, el ID de Google.',
        'Limita longitudes y filtra autores; GenreService normaliza las categorías temáticas como géneros.',
        'strip_tags elimina HTML de la sinopsis. preg_replace cambia http a https en la portada.',
        'Crear este array todavía no equivale a insertar un registro.',
    ]);

codePages('19 · Reutilizar o crear un Book', 'app/Services/BookImportService.php', [
    ...await method('app/Services/BookImportService.php', 'createForLibrary'),
    ...await method('app/Services/BookImportService.php', 'findOrCreate'),
    ...await method('app/Services/BookImportService.php', 'findExisting'),
    ...await method('app/Services/BookImportService.php', 'matchingBookIds'),
], 'createForLibrary conserva su nombre, pero ahora delega a findOrCreate. El objetivo es reutilizar la edición y crear solamente las copias necesarias.', [
    'Si existe una edición, la devuelve. Si es histórica y no tiene catalog_key, intenta asignarla dentro de una transacción anidada.',
    'UniqueConstraintViolationException permite recuperar el registro que ya obtuvo esa clave.',
    'firstOrCreate busca por catalog_key y crea solo cuando no existe. El índice único de la base respalda esa identidad.',
    'findExisting devuelve la coincidencia preferida; matchingBookIds devuelve todas las coincidencias para detectar copias previas.',
]);

codePages('19.1 · Cómo identifica una edición', 'app/Services/BookImportService.php', [
    ...await method('app/Services/BookImportService.php', 'matchingBooks'),
    ...await method('app/Services/BookImportService.php', 'manualIdentity'),
], 'El título por sí solo no identifica una edición de Google. Para manuales sin identificadores se utiliza una comparación conservadora de los datos disponibles.', [
    'Compara catalog_key, identity_key y, cuando existe, google_volume_id.',
    'Para manuales históricos sin ISBN ni ID de Google, también compara título y la identidad normalizada.',
    'manualIdentity ordena autores normalizados y calcula un hash con título, autores, editorial y fecha.',
    'El hash es una clave técnica de comparación; no es el ID del ejemplar ni un mecanismo para cifrar datos personales.',
]);

await source('app/Services/IsbnService.php');
await source('app/Services/GenreService.php');
add('20 · Servicios auxiliares y modelos',
    table(['Archivo / función', 'Papel en este recorrido'], [
        ['IsbnService::normalize()', 'Prefiere ISBN-13; puede convertir un ISBN-10 al formato ISBN-13 utilizado para comparar.'],
        ['IsbnService::normalizeManual()', 'En carga manual verifica el formato y dígito de control antes de normalizar.'],
        ['GenreService::normalize()', 'Acepta strings, normaliza espacios, descarta vacíos y elimina repetidos sin distinguir mayúsculas.'],
        ['Book::casts()', 'Convierte authors y genres entre JSON de la base y arrays de PHP.'],
        ['Book::thumbnail()', 'Si la portada es book-covers/…, genera su URL con el disco configurado; conserva las URLs externas.'],
        ['LibraryItem::book() / owner()', 'Declaran las relaciones belongsTo con Book y User.'],
        ['LibraryItem::casts()', 'Interpreta el puntaje como número de punto flotante.'],
        ['ActivityRecorder::record()', 'Exige estar dentro de una transacción y crea el registro de actividad.'],
        ['Activity::casts() / user()', 'Convierten metadata a array y relacionan la actividad con su usuario.'],
    ])
    + note('Límite actual del ISBN externo', 'La normalización de los identificadores de Google y la validación completa de un ISBN ingresado manualmente no son exactamente la misma operación. No conviene describirlas como si ambas aplicaran idénticas comprobaciones.')
);
await source('app/Models/LibraryItem.php');
await source('app/Models/Activity.php');

codePages('20.1 · El modelo Book y la actividad', 'app/Models/Book.php',
    (await source('app/Models/Book.php')).lines.map((text,index) => ({text,number:index+1})),
    'Fillable indica los atributos que el modelo permite asignar masivamente. Los controladores siguen siendo responsables de validar qué datos del cliente se aceptan.', [
        'hidden evita serializar catalog_key en las respuestas normales del modelo.',
        'casts transforma authors y genres a arrays.',
        'thumbnail es un accessor: al leer el atributo puede devolver una URL calculada sin reemplazar la ruta relativa guardada en la base.',
    ]);
codePages('20.2 · ActivityRecorder.record()', 'app/Services/ActivityRecorder.php',
    await method('app/Services/ActivityRecorder.php', 'record'),
    'Registra qué ocurrió y a qué usuario pertenece. En el alta de biblioteca se usa el tipo library.book_added y metadata con los IDs y estados del ejemplar.', [
        'transactionLevel() comprueba que el guardado esté dentro de una transacción.',
        'Activity::create inserta la acción usando Eloquent.',
        'La actividad del usuario y el historial de circulación del ejemplar representan conceptos diferentes.',
    ]);

add('21 · Actualizar la biblioteca después del alta',
    paragraph('Tras recibir 201, BookConfirmation emite added. AddBookPanel transmite el evento y CollectionPage.added lo recibe. La página borra selected, muestra el mensaje y llama a loadLibrary(1).')
    + table(['Archivo', 'Qué hace en la vuelta'], [
        ['CollectionPage.vue', 'loadLibrary envía filtros y página; applyLibraryPage copia la respuesta al estado.'],
        ['services/books.js', 'loadLibraryPage usa GET /api/library. La primera página aquí es 1.'],
        ['LibraryController.php', 'index valida filtros y delega la consulta a LibraryQueryService.'],
        ['LibraryQueryService.php', 'paginate filtra por usuario, autor o género y ordena por título; devuelve 20 ejemplares por página.'],
        ['BookList.vue', 'Recibe items y renderiza una LibraryBookCard por LibraryItem. Usa item.id como key.'],
        ['LibraryBookCard.vue', 'Muestra datos bibliográficos de item.book y estados, puntaje y acciones del ejemplar.'],
    ])
    + note('Un alta exitosa puede no quedar visible de inmediato', 'La biblioteca está ordenada alfabéticamente y conserva los filtros aplicados. El nuevo ejemplar puede quedar fuera de la primera página o de esos filtros. Eso no significa que no se haya guardado.')
);
await source('resources/js/components/BookList.vue');
await source('resources/js/components/LibraryBookCard.vue');
codePages('21.1 · Recargar y aplicar la respuesta', 'resources/js/pages/CollectionPage.vue', [
    ...await method('resources/js/pages/CollectionPage.vue', 'applyLibraryPage', 'js'),
    ...await method('resources/js/pages/CollectionPage.vue', 'loadLibrary', 'js'),
], 'La página vuelve a consultar la colección autorizada del usuario. No agrega una tarjeta inventada a partir del título que se escribió.', [
    'El servidor devuelve items, paginado y opciones de filtro.',
    'Si la página solicitada supera la última disponible, se consulta la última válida.',
    'finally libera loading, incluso ante errores.',
]);

await source('app/Services/LibraryQueryService.php');
add('21.2 · LibraryQueryService y la representación',
    table(['Método / bloque', 'Explicación'], [
        ['libraryQuery(userId)', 'Consulta LibraryItem del usuario con estados de lectura admitidos y Book existente.'],
        ['paginate(userId, input)', 'Carga book y relaciones de circulación/reserva, aplica filtros y pagina.'],
        ['whereJsonContains', 'Filtra autores y géneros guardados como arrays JSON.'],
        ['orderBy con subconsulta Book', 'Ordena por LOWER(title); el ID del ejemplar resuelve empates.'],
        ['filterOptions(userId)', 'Recorre los libros de esa biblioteca para construir opciones de autores y géneros.'],
        ['sortedOptions(values)', 'Ordena y prepara los valores disponibles para los filtros.'],
        ['BookList y LibraryBookCard', 'Separan listado y presentación de cada copia; sus eventos de edición y eliminación pertenecen a otros flujos.'],
    ])
    + paragraph('La cantidad de ejemplares puede ser mayor que la cantidad de títulos distintos. El contador de biblioteca cuenta copias. Un usuario con dos copias de la misma edición debe ver dos tarjetas con IDs propios.')
    + note('Tres paginados diferentes', 'El buscador comienza en 0. La biblioteca comienza en 1 y devuelve 20 ejemplares. Un límite visual de tarjetas mediante scroller no cambia esas reglas del servidor.')
);

codePages('22 · La migración del catálogo compartido', 'database/migrations/2026_11_17_120000_share_catalog_books_between_copies.php',
    (await source('database/migrations/2026_11_17_120000_share_catalog_books_between_copies.php')).lines.map((text,index) => ({text,number:index+1})),
    'La migración permite reutilizar Book sin impedir varias copias de la misma edición en una biblioteca.', [
        'up agrega catalog_key nullable y único a books.',
        'Agrega un índice normal en library_items y retira el índice único de user_id + book_id.',
        'Conserva los Book históricos: no borra, fusiona ni reasigna sus relaciones.',
        'down se niega a restaurar la restricción anterior si existen copias repetidas en la misma biblioteca.',
    ]);

add('23 · Errores que tenés que poder explicar',
    table(['Caso', 'Respuesta o comportamiento', 'Qué muestra Vue'], [
        ['Búsqueda vacía o muy corta', '422 de BookSearchController', 'Mensaje junto al campo y foco en el error.'],
        ['Sesión no disponible', '401 del servidor', 'Mensaje de sesión o redirección según la navegación.'],
        ['CSRF vencido', '419', 'Mensaje para renovar la sesión.'],
        ['Demasiadas solicitudes', '429', 'Mensaje para esperar y volver a intentar.'],
        ['Google no responde y hay locales', '200 con items y warning', 'Resultados guardados y aviso de búsqueda limitada.'],
        ['Google no responde y no hay locales', '503', 'Error controlado; no se inventan resultados.'],
        ['Ya hay una copia del usuario', '409 con confirm_duplicate', 'Aviso para confirmar otro ejemplar.'],
        ['Fuente inválida o dos fuentes', '422 de LibraryController', 'Error de operación o campo correspondiente.'],
        ['Falla durante el guardado', 'Excepción y rollback', 'Error; se evita confirmar una operación parcial.'],
    ])
    + note('Validar y autorizar', 'Validar es comprobar datos y formatos. Autorizar es comprobar quién puede actuar. El frontend ayuda a comunicar errores; el servidor conserva la decisión final.')
);

await source('app/Services/ManualBookService.php');
await source('app/Http/Controllers/ManualBookController.php');
await source('resources/js/pages/ManualBookPage.vue');
await source('resources/js/components/ManualBookForm.vue');
await source('app/Services/BookCoverService.php');
add('24 · Variante: carga manual',
    paragraph('La búsqueda combinada no reemplaza la carga manual. Si elegís esa alternativa, el formulario prepara datos bibliográficos y una portada opcional.')
    + table(['Archivo / función', 'Responsabilidad'], [
        ['ManualBookPage.vue · save()', 'Coordina el envío, errores, advertencia de otra copia y resultado creado.'],
        ['ManualBookForm.vue · submit()', 'Prepara texto, listas de autores/géneros, lectura y archivo. selectCover comprueba tipo y tamaño en la interfaz.'],
        ['services/books.js · createManualBook()', 'Usa FormData porque puede incluir una portada.'],
        ['ManualBookController · store()', 'Normaliza y valida campos antes de delegar.'],
        ['ManualBookService · create()', 'Normaliza ISBN y metadatos, comprueba posible repetido y reutiliza el catálogo dentro de la operación.'],
        ['hasPossibleDuplicate()', 'Busca posibles coincidencias de esa biblioteca para advertir antes de agregar otra copia.'],
        ['BookCoverService · store() / delete()', 'Valida y guarda el archivo; limpia la portada nueva si no se utilizó o falla el alta.'],
    ])
    + note('Los datos compartidos no se sobrescriben', 'Si el ISBN o la identidad manual corresponden a una edición existente, se reutiliza el Book. La portada nueva no utilizada se elimina. Los campos de una incorporación no reemplazan silenciosamente los de todas las copias.')
);

await source('tests/Feature/SharedBookCatalogTest.php');
add('25 · Qué comprueban las pruebas',
    paragraph('Archivo principal: <code>tests/Feature/SharedBookCatalogTest.php</code>. Las pruebas Feature hacen peticiones a Laravel con usuarios y datos de prueba. Google se simula y la base de pruebas utiliza SQLite en memoria.')
    + bullets([
        'Una búsqueda combina coincidencias locales con nuevas ediciones externas sin guardar resultados.',
        'Un Book conocido puede agregarse localmente aunque Google esté sin configurar o caído.',
        'Dos propietarios comparten Book y tienen LibraryItem distintos.',
        'Otra copia requiere confirmación y conserva lectura, puntaje y eliminación independientes.',
        'IDs distintos de Google con igual ISBN reutilizan edición; distinto ISBN conserva otra edición.',
        'Los duplicados históricos mantienen sus relaciones y las altas futuras reutilizan un registro.',
        'Fuentes ambiguas, IDs inexistentes y acceso guest se rechazan.',
        'El catálogo tiene paginado, patrones literales y una restricción única para nuevas claves.',
    ])
    + paragraph('También intervienen LibraryTest, ManualBookTest, ManualBookCoverTest, WishlistTest, CollectionActivityTest, CircleBooksTest y LibraryRatingTest, entre otras pruebas del proyecto.')
    + note('Una prueba tiene tres momentos', 'Preparar datos → ejecutar la petición → comprobar respuesta y estado de la base. Que la interfaz muestre un mensaje no alcanza para demostrar que el backend conserva la consistencia.')
);

add('26 · Ensayo guiado con un libro conocido',
    table(['Paso que realizás', 'Qué deberías poder explicar'], [
        ['Buscar una edición guardada', 'Se consulta books y se amplía con Google; buscar no inserta registros.'],
        ['Seleccionar el resultado local', 'Llega un objeto con book_id y se muestra BookConfirmation.'],
        ['Elegir Leyendo', 'Vue prepara reading_status: reading.'],
        ['Agregar', 'POST /api/library envía book_id y lectura; el usuario viene de la sesión.'],
        ['Ya tenés esa edición', '409 pide confirmación de otra copia, no de otro Book.'],
        ['Confirmar otra copia', 'Nuevo LibraryItem, Book compartido y actividad de alta.'],
        ['Revisar el listado', 'GET /api/library trae datos persistidos y se actualizan las tarjetas.'],
    ])
    + `<div class="payload"><strong>Cómo explicarlo en voz alta</strong><p>“El buscador combina nuestro catálogo con Google. Al confirmar, Laravel valida la fuente y la lectura, identifica al usuario por su sesión y reutiliza la edición si ya existe. Dentro de una transacción crea el ejemplar y la actividad. Vue recibe la confirmación y vuelve a cargar la biblioteca.”</p></div>`
    + note('Recordá la salvedad histórica', 'Este cambio evita nuevas duplicaciones mediante el flujo de incorporación, pero no fusionó los registros anteriores. No afirmes que la tabla histórica ya quedó completamente depurada.')
);

add('27 · Preguntas para defender el flujo',
    table(['Pregunta', 'Respuesta breve'], [
        ['¿Por qué guardar Book si existe Google?', 'Para conservar los datos del catálogo y consultar las bibliotecas sin pedir siempre sus metadatos a Google.'],
        ['¿Se guarda todo lo que busco?', 'No. Se guarda al confirmar una incorporación nueva.'],
        ['¿Un título equivale a un Book?', 'No necesariamente: distintas ediciones pueden tener el mismo título.'],
        ['¿Qué ID distingue mis dos copias?', 'library_items.id. Pueden compartir book_id.'],
        ['¿Quién decide de quién es la copia?', 'Laravel, a partir de la sesión autenticada.'],
        ['¿Por qué volver a consultar después del alta?', 'Para mostrar el estado persistido con orden, filtros y paginado del servidor.'],
        ['¿Buscar sigue usando Google?', 'Sí, para ampliar los resultados. Seleccionar un libro local permite incorporarlo sin esa consulta de metadatos.'],
        ['¿Qué evita una carrera al crear Book?', 'La clave de catálogo única, junto con el tratamiento de creación/reutilización.'],
        ['¿Qué diferencia una prop de un evento?', 'La prop lleva datos del padre al hijo; el evento comunica una acción del hijo al padre.'],
    ])
);

add('28 · Glosario para leer el código',
    table(['Término', 'Traducción práctica'], [
        ['Request / Response', 'Petición recibida / respuesta enviada.'],
        ['JSON / FormData', 'Datos estructurados en texto / envío que puede incluir archivos.'],
        ['async / await', 'Función asíncrona / esperar su resultado antes de continuar ese bloque.'],
        ['try / catch / finally', 'Intentar / tratar la falla / ejecutar la limpieza final.'],
        ['Eloquent / Model', 'Herramienta de Laravel para trabajar con registros y relaciones mediante objetos.'],
        ['where / get / first / exists', 'Filtrar / obtener colección / obtener primero / comprobar si hay alguno.'],
        ['create / firstOrCreate', 'Insertar / buscar por atributos y crear si no existe.'],
        ['belongsTo / with / load', 'Relación hacia otro modelo / cargar relaciones en la consulta / cargarlas luego.'],
        ['Cast / accessor', 'Conversión de tipo / transformación al leer un atributo.'],
        ['Middleware / guard de navegación', 'Control de la petición del servidor / control del recorrido de pantallas.'],
        ['Transacción / rollback / índice único', 'Agrupación de cambios / reversión / restricción de no repetición.'],
        ['Metadatos / edición / ejemplar', 'Datos bibliográficos / publicación identificable / copia física de un usuario.'],
    ])
);

const inventory = Array.from(sources.entries());
for (let offset = 0; offset < inventory.length; offset += 12) {
    add(offset ? '29 · Archivos de referencia · continuación' : '29 · Archivos de referencia',
        paragraph('Rutas relativas a la raíz de Circuteca. El código de esta guía fue leído directamente de estos archivos. La huella SHA-256 abreviada permite identificar la versión documentada; los números de línea pueden cambiar cuando se edite el proyecto.')
        + table(['Archivo', 'Huella'], inventory.slice(offset, offset + 12).map(([path, file]) => [escape(path), `<code>${file.hash}</code>`]))
        + (offset + 12 >= inventory.length ? note('Qué queda fuera de este recorrido', 'La logística, los correos, el despliegue y el funcionamiento completo de préstamos, regalos y administración se estudian por separado. Los estilos CSS no determinan las decisiones de persistencia explicadas aquí.') : ''),
        'REFERENCIAS DEL PROYECTO', offset === 0,
    );
}

// Índice calculado a partir de las páginas, incluyendo las continuaciones de código.
const tocEntries = pages.map((page, index) => ({...page, original:index})).filter(page => page.toc);
const tocCount = Math.ceil(tocEntries.length / 22);
const indices = [];
for (let index = 0; index < tocCount; index++) {
    indices.push({title:index ? 'Índice · continuación' : 'Índice de lectura', label:'RECORRIDO DE ESTUDIO', toc:false,
        body:'<ol class="toc">'+tocEntries.slice(index*22,(index+1)*22).map(page => {
            const number = page.original + 1 + tocCount;
            return `<li><a href="#page-${number}">${escape(page.title)}</a><span>${number}</span></li>`;
        }).join('')+'</ol>'});
}
pages.splice(1, 0, ...indices);

const css = `
@page{size:A4;margin:13mm 12mm 16mm}
*{box-sizing:border-box}html{font-family:'Nunito Sans',Calibri,Arial,sans-serif;color:#30352A;background:#dedbd4}
body{margin:0} .sheet{width:186mm;margin:20px auto;padding:0;background:#FAF7F0;break-after:page;page-break-after:always}
.sheet:last-child{break-after:auto;page-break-after:auto}.page-content{padding:0;min-height:250mm}
.label{color:#4A5E2D;font-size:8pt;font-weight:700;letter-spacing:1.8px;border-bottom:1px solid #D8D3C9;padding-bottom:9px;margin:0 0 18px}
h1{font-size:38pt;line-height:1.1;margin:18px 0;color:#30352A}h2{font-size:21pt;line-height:1.18;margin:0 0 17px;color:#4A5E2D}
p,li,td{font-size:10.5pt;line-height:1.43}p{margin:0 0 12px}li{margin:0 0 7px}ul{padding-left:19px;margin:12px 0}
strong{font-weight:700}code{font-family:Consolas,'Courier New',monospace;font-size:.88em;overflow-wrap:anywhere}
table{width:100%;border-collapse:collapse;margin:14px 0 18px;table-layout:fixed;break-inside:auto}th{background:#4A5E2D;color:white;text-align:left;font-size:9.5pt;padding:9px 10px;line-height:1.3}
td{padding:9px 10px;border-bottom:1px solid #D8D3C9;vertical-align:top;overflow-wrap:anywhere;font-size:9.5pt}tbody tr:nth-child(odd){background:#F0ECE3}tr{break-inside:avoid}
.note{padding:13px 15px;border-left:4px solid #D96C4F;background:#F0ECE3;margin:16px 0;border-radius:0 8px 8px 0;break-inside:avoid}.note strong{font-size:10.5pt;color:#4A5E2D}.note p{margin:5px 0 0;font-size:10pt}
.source-path{font-family:Consolas,'Courier New',monospace;font-size:8pt;line-height:1.3;color:#4A5E2D;overflow-wrap:anywhere;margin:12px 0 7px}
.code{background:#F0ECE3;border:1px solid #D8D3C9;border-radius:7px;padding:11px 8px;margin-bottom:13px}
.code-line{display:grid;grid-template-columns:27px minmax(0,1fr);font-family:Consolas,'Courier New',monospace;font-size:7.6pt;line-height:1.45;break-inside:avoid}
.line-number{color:#777b70;text-align:right;padding-right:8px;user-select:none}.source-code{white-space:pre-wrap;overflow-wrap:anywhere;tab-size:4}
.logo{display:block;width:190px;height:auto;margin:18px 0 35px}.eyebrow{color:#4A5E2D;letter-spacing:1px;font-size:9pt;font-weight:700}.lead{font-size:18pt;line-height:1.4;margin:20px 0 28px}.cover-band{padding:17px;border-radius:9px;background:#4A5E2D;color:white;font-size:12pt;margin:25px 0}.small{font-size:9pt;color:#62685a}
.payload{background:#F0ECE3;border-radius:8px;padding:16px;margin:15px 0;break-inside:avoid}.payload pre{font:10pt/1.5 Consolas,'Courier New',monospace;margin:10px 0 0;white-space:pre-wrap}.payload p{margin:9px 0 0}
.toc{list-style:none;padding:0;margin:0}.toc li{display:flex;gap:15px;justify-content:space-between;border-bottom:1px solid #D8D3C9;padding:8px 0;margin:0;font-size:10pt}.toc a{color:#30352A;text-decoration:none}.toc span{color:#4A5E2D;font-weight:700}
@media print{html,body{background:#FAF7F0;-webkit-print-color-adjust:exact;print-color-adjust:exact}.sheet{width:auto;margin:0}.page-content{min-height:0}}
`;

const html = `<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Circuteca · Buscar y agregar un libro</title><style>${css}</style></head><body>${pages.map((page,index) => `<section class="sheet" id="page-${index+1}"><div class="page-content"><p class="label">${page.label} · ${String(index+1).padStart(2,'0')}</p>${index===0 ? '' : `<h2>${escape(page.title)}</h2>`}${page.body}</div></section>`).join('')}</body></html>`;
await mkdir(dirname(output), {recursive:true});
await writeFile(output, html, 'utf8');
await writeFile(resolve(root, 'docs/guia-flujo-libros-fuentes.json'), JSON.stringify({date:'2026-11-17', pages:pages.length, sources:inventory.map(([path,file])=>({path,sha256:file.hash}))},null,2)+'\n');
console.log(JSON.stringify({html:output,pages:pages.length,files:inventory.length}));
