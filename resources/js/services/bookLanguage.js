export function bookLanguageLabel(value) {
    if (!value) return 'Sin especificar';
    if (!/^[a-z]{2,3}(?:-[a-z0-9]+)*$/i.test(value)) return value;
    try {
        const label = new Intl.DisplayNames(['es'], { type: 'language' }).of(value);
        return label.charAt(0).toLocaleUpperCase('es') + label.slice(1);
    } catch {
        return value;
    }
}
