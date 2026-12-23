let csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

export async function api(path, method = 'GET', body = null) {
    const multipart = body instanceof FormData;
    const headers = {
        Accept: 'application/json',
        'X-CSRF-TOKEN': csrfToken,
    };

    if (!multipart) {
        headers['Content-Type'] = 'application/json';
    }

    let response;

    try {
        response = await fetch('/api' + path, {
            method,
            credentials: 'same-origin',
            cache: 'no-store',
            headers,
            ...(body === null ? {} : {
                body: multipart ? body : JSON.stringify(body),
            }),
        });
    } catch {
        throw new Error('No pudimos conectar. Revisá tu conexión.');
    }

    const data = response.status === 204
        ? null
        : await response.json().catch(() => null);

    if (!response.ok) {
        const messages = {
            401: 'Tu sesión terminó. Recargá la página e ingresá nuevamente.',
            419: 'Tu sesión venció. Recargá la página e intentá nuevamente.',
            429: 'Hiciste muchas solicitudes. Esperá un minuto antes de continuar.',
        };

        if (response.status === 422 && data?.errors && Object.keys(data.errors).length) {
            messages[422] = 'Revisá los campos marcados y corregí los datos ingresados.';
        }

        const message = messages[response.status] ?? (
            response.status >= 500
                ? 'No pudimos completar la operación. Probá más tarde.'
                : data?.message ?? 'No pudimos completar la operación.'
        );

        const error = new Error(message);
        error.status = response.status;
        error.errors = data?.errors ?? {};
        throw error;
    }

    if (response.status !== 204 && data === null) {
        throw new Error('El servidor devolvió una respuesta inesperada.');
    }

    if (data?.csrf_token) {
        csrfToken = data.csrf_token;
    }

    return data;
}
