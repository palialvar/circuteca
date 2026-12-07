export function authenticatedDestination(redirect) {
    if (typeof redirect !== 'string') {
        return '/biblioteca';
    }

    const path = redirect.split(/[?#]/)[0];

    const isKnownPage = [
        '/',
        '/biblioteca',
        '/wishlist',
        '/circulo',
        '/perfil',
        '/mensajes',
        '/comunidad',
        '/mi-circulo',
        '/mi-perfil',
        '/biblioteca/carga-manual',
        '/admin',
        '/admin/usuarios',
        '/admin/usuarios/nuevo',
    ].includes(path);

    const isPublicGift = /^\/regalos\/[1-9]\d*$/.test(path);

    const isLibraryItem = /^\/biblioteca\/[1-9]\d*$/.test(path);

    const isCircleLibrary =
        /^\/(?:mi-circulo|circulo)\/[1-9]\d*\/libros$/.test(path);

    const isUserProfile = /^\/perfil\/[1-9]\d*$/.test(path);

    const isAllowed = isKnownPage
        || /^\/admin\/usuarios\/[1-9]\d*$/.test(path)
        || isPublicGift
        || isLibraryItem
        || isCircleLibrary
        || isUserProfile;

    return isAllowed ? redirect : '/biblioteca';
}

export function createSessionGuard(session) {
    return async (to) => {
        await session.ensureSession();

        const { user } = session.getAuthState();

        if (to.meta.requiresAuth && !user) {
            return {
                name: 'login',
                query: {
                    redirect: to.fullPath,
                },
            };
        }

        if (to.meta.guestOnly && user) {
            return authenticatedDestination(to.query.redirect);
        }

        if (to.meta.requiresAdmin && !user?.is_admin) {
            return { name: 'library' };
        }

        if (to.meta.requiresSubscriber && !user?.is_subscriber && !user?.is_admin) {
            return { name: 'library' };
        }

        return true;
    };
}
