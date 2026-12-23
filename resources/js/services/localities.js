let localitiesRequest;

export function normalizeLocality(value) {
    return value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
        .replace(/[^a-z0-9]+/g, ' ').trim();
}

export function prepareLocalities(rows) {
    const departments = new Map();
    for (const [, name, province, department] of rows) {
        const key = `${name}, ${province}`;
        if (!departments.has(key)) departments.set(key, new Set());
        departments.get(key).add(department);
    }
    const entries = new Map();
    for (const [id, name, province, department] of rows) {
        const repeated = departments.get(`${name}, ${province}`).size > 1;
        const label = id === '02000010' ? name : `${name}${repeated && department ? ` (${department})` : ''}, ${province}`;
        if (entries.has(label)) continue;
        const aliases = id === '02000010' ? ['caba', 'capital federal', 'buenos aires capital'] : [];
        entries.set(label, {
            id, name, province, department, label, aliases,
            nameKey: normalizeLocality(name),
            searchKey: normalizeLocality(`${name} ${province} ${department} ${aliases.join(' ')}`),
        });
    }
    return [...entries.values()].sort((a, b) => a.label.localeCompare(b.label, 'es'));
}

export function searchLocalities(entries, query) {
    const normalized = normalizeLocality(query);
    if (!normalized) return entries;
    const terms = normalized.split(' ');
    const rank = entry => entry.nameKey === normalized || normalizeLocality(entry.label) === normalized || entry.aliases.includes(normalized) ? 0
        : entry.nameKey.startsWith(normalized) || normalized.startsWith(entry.nameKey + ' ') ? 1
            : entry.nameKey.includes(terms[0]) ? 2 : 3;
    return entries.filter(entry => terms.every(term => entry.searchKey.includes(term)))
        .sort((a, b) => rank(a) - rank(b));
}

export function getArgentinaLocalities() {
    if (!localitiesRequest) {
        localitiesRequest = import('../data/argentina-localities.json')
            .then(data => prepareLocalities(data.default.localities))
            .catch(error => { localitiesRequest = null; throw error; });
    }
    return localitiesRequest;
}
