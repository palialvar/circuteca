/** Registra la PWA solo en producción; Vite conserva su recarga habitual durante el desarrollo. */
export function registerServiceWorker() {
    if (!import.meta.env.PROD || !('serviceWorker' in navigator)) return;

    const register = () => navigator.serviceWorker.register('/service-worker.js', {
        scope: '/', updateViaCache: 'none',
    }).catch((error) => {
        console.warn('No se pudo preparar la instalación de Circuteca.', error);
    });

    if (document.readyState === 'complete') register();
    else window.addEventListener('load', register, { once: true });
}
