# Localidades del perfil

El selector de ciudad usa una copia del listado oficial de Georef, descargada desde `https://apis.datos.gob.ar/georef/api/localidades?max=5000&campos=id,nombre,provincia,departamento&orden=id`.
Incluye las 4.037 localidades y la localidad censal Ciudad Autónoma de Buenos Aires (ID 02000010, endpoint `/localidades-censales?provincia=02`), además de los barrios porteños incluidos en el listado general.

Los datos mínimos están en `resources/js/data/argentina-localities.json`, con fuente y fecha de descarga. Para actualizarlo, ejecutar `node scripts/update-argentina-localities.mjs`; el script verifica que se haya recibido la lista completa antes de reemplazar el archivo. También admite como argumento un JSON previamente descargado del mismo endpoint.

El frontend carga el módulo de datos al usar el selector y la PWA lo incluye en su caché estática. No se consulta Georef mientras las personas buscan ciudades, ni se agregan tablas o filas por localidad a la base de datos. El perfil conserva el campo `location` existente y guarda una etiqueta con localidad y provincia; agrega el departamento si hay nombres repetidos dentro de una provincia. Las ubicaciones previas se conservan al guardar otros cambios.

La búsqueda ignora mayúsculas y tildes. `CABA` y `Capital Federal` encuentran la ciudad completa. Solo se muestran 30 resultados a la vez; escribir más permite buscar dentro de todo el listado. Cambiar la ubicación desde el formulario requiere elegir un resultado o borrar el campo. La validación actual del servidor continúa admitiendo las ubicaciones de perfiles y clientes anteriores.
