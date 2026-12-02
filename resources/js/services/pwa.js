let installPrompt = null;
let installed = false;
let ios = false;
let initialized = false;
let detectionVersion = 0;
const installSubscribers = new Set();

/** Consulta la instalación desde una pestaña común, cuando el navegador lo permite. */
export async function refreshInstallationState() {
    const version = ++detectionVersion;
    if (window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true) {
        installed = true;
        installPrompt = null;
        notifyInstallationChanges();
        return;
    }
    if (typeof navigator.getInstalledRelatedApps !== 'function') return;

    try {
        const apps = await navigator.getInstalledRelatedApps();
        if (version !== detectionVersion) return;
        const appId = new URL('/', window.location.href).href;
        const manifestUrl = new URL('/manifest.webmanifest', window.location.href).href;
        installed = apps.some((app) => app.platform === 'webapp' && (
            (app.id && new URL(app.id, window.location.href).href === appId)
            || (app.url && new URL(app.url, window.location.href).href === manifestUrl)
        ));
        if (installed) installPrompt = null;
        notifyInstallationChanges();
    } catch {
        // La ausencia de esta información no significa que la app no esté instalada.
    }
}

/** Conserva el permiso de instalación aunque cambie la página de Vue. */
export function getInstallationState() {
    return { installPrompt, installed, ios };
}

function notifyInstallationChanges() {
    for (const subscriber of installSubscribers) subscriber(getInstallationState());
}

export function subscribeToInstallationChanges(subscriber) {
    installSubscribers.add(subscriber);
    subscriber(getInstallationState());
    return () => installSubscribers.delete(subscriber);
}

/** Captura el evento antes de montar el router, para no perderlo durante la navegación. */
export function initializeInstallation() {
    if (initialized) return;
    initialized = true;
    const displayMode = window.matchMedia('(display-mode: standalone)');
    installed = displayMode.matches || navigator.standalone === true;
    ios = /iPad|iPhone|iPod/.test(navigator.userAgent)
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        detectionVersion++;
        installed = false;
        installPrompt = event;
        notifyInstallationChanges();
    });
    window.addEventListener('appinstalled', () => {
        detectionVersion++;
        installed = true;
        installPrompt = null;
        notifyInstallationChanges();
    });
    displayMode.addEventListener('change', (event) => {
        refreshInstallationState();
    });
    window.addEventListener('focus', refreshInstallationState);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') refreshInstallationState();
    });
    notifyInstallationChanges();
    refreshInstallationState();
}

/** Cada permiso solo se puede usar una vez, siempre desde el clic de la persona. */
export function takeInstallPrompt() {
    const prompt = installPrompt;
    installPrompt = null;
    notifyInstallationChanges();
    return prompt;
}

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
