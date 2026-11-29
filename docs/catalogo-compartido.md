# Catálogo bibliográfico compartido

`books` conserva los datos de una edición. `library_items` representa cada
ejemplar físico: propietario, lectura, disponibilidad y puntaje son independientes.
La wishlist también puede referirse al mismo `Book`.

## Búsqueda

`GET /api/books/search` combina las coincidencias locales con una página de Google
Books. Consulta títulos, autores e ISBN locales. Los resultados locales incluyen
`book_id`; los externos incluyen `google_volume_id` y `book_id: null`.

La búsqueda no guarda los resultados de Google. Descarta las ediciones externas
que ya están en el catálogo y las repetidas en la misma página. Cada página toma
hasta veinte coincidencias locales y veinte resultados externos antes de filtrar.
Si Google no responde pero hay coincidencias locales, devuelve estas y un aviso.
Google continúa consultándose para ampliar la búsqueda: no se agregó caché.

## Incorporación

Biblioteca y wishlist reciben exactamente una fuente: `book_id` o `volume_id`.
Un resultado local se incorpora sin volver a consultar Google. Un identificador
de Google ya guardado también puede resolverse localmente.

Para una nueva edición externa, el backend obtiene los metadatos y reutiliza un
Book si coincide el ISBN normalizado o el identificador de Google. La clave única
`catalog_key` evita crear dos registros nuevos con la misma identidad. La
confirmación de otro ejemplar crea otro `LibraryItem`, no otro `Book`.

La carga manual reutiliza el ISBN si está informado. Sin ISBN, compara título,
autores, editorial y fecha normalizados; no une libros de Google solo por título.
Los datos de una edición existente no se sobrescriben con los de otra incorporación.
Si se subió una portada nueva pero se reutilizó una edición, se elimina solamente
el archivo recién subido que no se utilizó, conservando la portada compartida.

## Registros anteriores

La migración agrega una clave de catálogo nullable y permite varias copias de la
misma edición por usuario. No elimina ni fusiona los Book anteriores: conserva sus
relaciones, historiales, solicitudes y archivos. Al reutilizar una edición se elige
un registro de catálogo para las incorporaciones siguientes.

La limpieza de duplicados históricos queda como una operación separada que debe
revisar todas las referencias y archivos. Las filas anteriores con `catalog_key`
nulo siguen siendo válidas; la aplicación asigna la clave cuando las reutiliza.

## Verificación

Antes de usar el cambio sobre una base existente, iniciar MySQL y ejecutar desde
la raíz del proyecto:

```console
php artisan migrate --path=database/migrations/2026_11_17_120000_share_catalog_books_between_copies.php
```

Si MySQL está detenido, la migración no puede ejecutarse y la aplicación no debe
probarse con el nuevo código hasta aplicar ese cambio de estructura.

`SharedBookCatalogTest` cubre búsqueda combinada, caída de Google, selección local,
ediciones diferentes, copias independientes, registros históricos, validación de
fuentes, paginado, privacidad de la respuesta y unicidad de la clave en la base.
