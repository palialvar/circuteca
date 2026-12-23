import { readFile, writeFile, mkdir } from 'node:fs/promises';

// Se conserva una copia local para no consultar Georef al editar un perfil.
const source = 'https://apis.datos.gob.ar/georef/api/localidades?max=5000&campos=id,nombre,provincia,departamento&orden=id';
const response = process.argv[2]
    ? JSON.parse(await readFile(process.argv[2], 'utf8'))
    : await (await fetch(source)).json();
if (!Array.isArray(response.localidades) || response.localidades.length !== response.total
    || response.total < 4000) throw new Error('El listado de Georef está incompleto.');
const rows = response.localidades.map(item => {
    if (!item.id || !item.nombre || !item.provincia?.nombre) throw new Error('Localidad incompleta.');
    return [item.id, item.nombre, item.provincia.nombre, item.departamento?.nombre ?? ''];
});
// Localidad censal oficial 02000010: permite elegir CABA además de sus barrios.
rows.push(['02000010', 'Ciudad Autónoma de Buenos Aires', 'Ciudad Autónoma de Buenos Aires', '']);
const directory = new URL('../resources/js/data/', import.meta.url);
await mkdir(directory, { recursive: true });
await writeFile(new URL('argentina-localities.json', directory), JSON.stringify({
    source,
    capitalSource: 'https://apis.datos.gob.ar/georef/api/localidades-censales?provincia=02',
    updatedAt: new Date().toISOString().slice(0, 10),
    localities: rows,
}) + '\n');
console.log(`Guardadas ${rows.length} localidades de Argentina.`);
