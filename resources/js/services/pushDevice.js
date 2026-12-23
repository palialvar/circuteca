export function supportsPush() {
    return window.isSecureContext && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
}

export async function registration() {
    let timer;
    try {
        return await Promise.race([
            navigator.serviceWorker.ready,
            new Promise((_, reject) => { timer = setTimeout(() => reject(new Error('No pudimos preparar las notificaciones. Recargá la app e intentá nuevamente.')), 8000); }),
        ]);
    } finally { clearTimeout(timer); }
}

let accountChanges = Promise.resolve();
export function bindPushAccount(userId) {
    const update = accountChanges.catch(() => {}).then(() => writePushAccount(userId));
    accountChanges = update;
    return update;
}

async function writePushAccount(userId) {
    const worker = (await registration()).active;
    if (!worker) throw new Error('Recargá la app para activar las notificaciones.');
    await new Promise((resolve, reject) => {
        const channel = new MessageChannel();
        const timer = setTimeout(() => { channel.port1.close(); reject(new Error('No pudimos vincular este dispositivo. Intentá nuevamente.')); }, 5000);
        channel.port1.onmessage = event => {
            clearTimeout(timer); channel.port1.close();
            if (event.data?.ok) resolve(); else reject(new Error('No pudimos guardar la preferencia en este dispositivo.'));
        };
        worker.postMessage({ type: 'PUSH_ACCOUNT', userId }, [channel.port2]);
    });
}

export async function getDevicePushEndpoint() {
    if (!supportsPush()) return null;
    const worker = await navigator.serviceWorker.getRegistration('/');
    return (await worker?.pushManager.getSubscription())?.endpoint ?? null;
}

export async function clearPushDevice() {
    if (!supportsPush()) return;
    const worker = await navigator.serviceWorker.getRegistration('/');
    if (!worker) return;
    await bindPushAccount(null);
    await (await worker?.pushManager.getSubscription())?.unsubscribe();
}
