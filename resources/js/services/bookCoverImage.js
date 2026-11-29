export const MAX_COVER_WIDTH = 800;
export const MAX_COVER_HEIGHT = 1200;
export const MAX_ORIGINAL_BYTES = 20 * 1024 * 1024;
const TARGET_BYTES = 300 * 1024;
const MAX_PIXELS = 50_000_000;
const ALLOWED_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

export function coverDimensions(width, height) {
    if (!Number.isFinite(width) || !Number.isFinite(height) || width <= 0 || height <= 0
        || width * height > MAX_PIXELS) {
        throw new Error('La imagen es demasiado grande o no tiene dimensiones válidas. Elegí otra foto de hasta 50 megapíxeles.');
    }
    const scale = Math.min(1, MAX_COVER_WIDTH / width, MAX_COVER_HEIGHT / height);
    return { width: Math.max(1, Math.round(width * scale)), height: Math.max(1, Math.round(height * scale)) };
}

async function decodeImage(file) {
    if (typeof createImageBitmap === 'function') {
        try {
            // The decoder applies EXIF orientation, including mirrored photographs.
            const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
            return { image: bitmap, width: bitmap.width, height: bitmap.height, release: () => bitmap.close() };
        } catch {
            // Some browsers can decode files with <img> that ImageBitmap rejects.
        }
    }
    const url = URL.createObjectURL(file);
    try {
        const image = await new Promise((resolve, reject) => {
            const element = new Image();
            element.onload = () => resolve(element);
            element.onerror = () => reject(new Error('No pudimos abrir esa imagen. Probá con otra foto JPG, PNG o WebP.'));
            element.src = url;
        });
        return { image, width: image.naturalWidth, height: image.naturalHeight, release: () => URL.revokeObjectURL(url) };
    } catch (error) {
        URL.revokeObjectURL(url);
        throw error;
    }
}

function encodeCanvas(canvas, quality) {
    return new Promise((resolve, reject) => {
        canvas.toBlob((blob) => {
            // Browsers without WebP encoding may silently return PNG.
            if (!blob || !['image/webp', 'image/jpeg', 'image/png'].includes(blob.type)) {
                reject(new Error('No pudimos preparar la portada. Probá con otra imagen.'));
            } else {
                resolve(blob);
            }
        }, 'image/webp', quality);
    });
}

export async function optimizeBookCover(file) {
    if (!ALLOWED_TYPES.includes(file.type)) {
        throw new Error('La portada debe ser JPG, PNG o WebP. Si tu foto está en HEIC, exportala como JPG.');
    }
    if (file.size > MAX_ORIGINAL_BYTES) {
        throw new Error('La foto original no puede superar los 20 MB.');
    }
    const decoded = await decodeImage(file);
    let canvas;
    try {
        let dimensions = coverDimensions(decoded.width, decoded.height);
        canvas = document.createElement('canvas');
        const context = canvas.getContext('2d');
        if (!context) throw new Error('No pudimos preparar la portada en este navegador.');
        for (let attempt = 0; attempt < 5; attempt++) {
            canvas.width = dimensions.width;
            canvas.height = dimensions.height;
            context.imageSmoothingEnabled = true;
            context.imageSmoothingQuality = 'high';
            context.drawImage(decoded.image, 0, 0, dimensions.width, dimensions.height);
            for (const quality of [0.82, 0.72, 0.62]) {
                const blob = await encodeCanvas(canvas, quality);
                if (blob.size <= TARGET_BYTES) {
                    const extension = { 'image/webp': 'webp', 'image/jpeg': 'jpg', 'image/png': 'png' }[blob.type];
                    const name = file.name.replace(/\.[^.]+$/, '') || 'portada';
                    return new File([blob], name + '.' + extension, { type: blob.type, lastModified: Date.now() });
                }
            }
            dimensions = { width: Math.max(1, Math.floor(dimensions.width * 0.85)), height: Math.max(1, Math.floor(dimensions.height * 0.85)) };
        }
        throw new Error('No pudimos reducir esa imagen lo suficiente. Probá con otra foto de la portada.');
    } finally {
        decoded.release();
        if (canvas) { canvas.width = 0; canvas.height = 0; }
    }
}
