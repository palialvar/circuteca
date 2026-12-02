let installPrompt = null;
let installed = false;
let ios = false;
let initialized = false;
const installSubscribers = new Set();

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
        installPrompt = event;
        notifyInstallationChanges();
    });
    window.addEventListener('appinstalled', () => {
        installed = true;
        installPrompt = null;
        notifyInstallationChanges();
    });
    displayMode.addEventListener('change', (event) => {
        installed = event.matches || navigator.standalone === true;
        notifyInstallationChanges();
    });
    notifyInstallationChanges();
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
