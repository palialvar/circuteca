<script>
import InstallApp from './InstallApp.vue';
import PersonAvatar from './PersonAvatar.vue';
import { refreshMessageNotifications, subscribeToMessageNotifications } from '../services/messageNotifications';
import {
    refreshCircleRequests,
    subscribeToCircleRequests,
} from '../services/circleRequests';

export default {
    name: 'GlobalHeader',

    components: { InstallApp, PersonAvatar },

    props: {
        user: { type: Object, default: null },
        navigation: { type: Array, required: true },
        activeSection: { type: String, default: '' },
        busy: { type: Boolean, default: false },
        libraryView: { type: Boolean, default: false },
        circleView: { type: Boolean, default: false },
    },

    emits: ['logout'],

    data() {
        return {
            menuOpen: false,
            mobileNavigation: [
                { name: 'library', label: 'Tu Biblioteca', icon: '/biblioteca.png' },
                { name: 'wishlist', label: 'Tu Wishlist', icon: '/regalo.png' },
                { name: 'circle', label: 'Tu Círculo', icon: '/marcador-prestado.png' },
                { name: 'profile', label: 'Tu Perfil', icon: '/usuario.png' },
                { name: 'messages', label: 'Mensajes', icon: '/mensajes.png' },
            ],
            hasPendingRequests: false,
            hasUnreadMessages: false,
            unsubscribeMessages: null,
            unsubscribeCircleRequests: null,
            requestTimer: null,
        };
    },

    watch: {
        '$route.fullPath'() {
            this.menuOpen = false;
            this.refreshRequests();
        },

        'user.id': {
            immediate: true,
            handler(userId) {
                refreshCircleRequests(userId ?? null);
                refreshMessageNotifications(userId ?? null);
            },
        },
    },

    mounted() {
        this.unsubscribeMessages = subscribeToMessageNotifications(value => { this.hasUnreadMessages = value; });
        this.unsubscribeCircleRequests = subscribeToCircleRequests((hasPending) => {
            this.hasPendingRequests = hasPending;
        });
        window.addEventListener('focus', this.refreshRequests);
        document.addEventListener('visibilitychange', this.refreshRequests);
        this.requestTimer = window.setInterval(this.refreshRequests, 30000);
    },

    beforeUnmount() {
        this.unsubscribeMessages?.();
        this.unsubscribeCircleRequests?.();
        window.clearInterval(this.requestTimer);
        window.removeEventListener('focus', this.refreshRequests);
        document.removeEventListener('visibilitychange', this.refreshRequests);
    },

    methods: {
        refreshRequests() {
            if (document.visibilityState !== 'hidden') {
                refreshMessageNotifications(this.user?.id ?? null);
                return refreshCircleRequests(this.user?.id ?? null);
            }
        },

        current(name) {
            if (this.activeSection !== name) return undefined;

            return this.$route.name === name ? 'page' : 'location';
        },

        navigate(event) {
            if (this.busy) {
                event.preventDefault();
                return;
            }

        },
    },
};
</script>

<template>
    <header class="site-header border-bottom" >
        <div class="container site-header-content">
            <RouterLink
                to="/"
                class="brand-link"
                aria-label="Circuteca, inicio"
                @click="navigate"
            >
                <picture class="brand-picture">
                    
                    <img
                    src="/logo.png"
                    alt="Circuteca"
                    class="brand-logo"
                    width="930"
                    height="411"
                >
                </picture>
            </RouterLink>

            <button
                type="button"
                class="mobile-menu-toggle"
                :aria-expanded="menuOpen"
                aria-controls="header-account-menu"
                :aria-label="user ? (menuOpen ? 'Cerrar menú de cuenta' : 'Abrir menú de cuenta') : (menuOpen ? 'Cerrar menú de navegación' : 'Abrir menú de navegación')"
                @click="menuOpen = !menuOpen"
            ><span></span><span></span><span></span></button>

            <div
                id="header-account-menu"
                class="header-menu"
                :class="{ 'is-authenticated': user, 'is-open': menuOpen }"
            >
                <nav class="global-nav" aria-label="Navegación principal">
                    <RouterLink
                        v-for="link in navigation"
                        :key="link.name"
                        :to="{ name: link.name }"
                        class="global-nav-link"
                        :class="{ 'is-active': activeSection === link.name }"
                        :data-section="link.name"
                        active-class=""
                        exact-active-class=""
                        :aria-current="current(link.name)"
                        :aria-disabled="busy"
                        @click="navigate"
                    >
                        <span class="nav-link-label">
                            {{ link.label }}
                            <span v-if="link.name === 'messages' && hasUnreadMessages" class="request-dot" aria-hidden="true"></span>
                            <span v-if="link.name === 'messages' && hasUnreadMessages" class="visually-hidden">. Tenés mensajes sin leer.</span>
                            <span
                                v-if="link.name === 'circle' && hasPendingRequests"
                                class="request-dot"
                                aria-hidden="true"
                            ></span>
                            <span
                                v-if="link.name === 'circle' && hasPendingRequests"
                                class="visually-hidden"
                            >. Tenés solicitudes recibidas pendientes.</span>
                        </span>
                    </RouterLink>
                </nav>

                <div v-if="user" class="header-account">
                    <RouterLink
                        v-if="user.is_subscriber || user.is_admin"
                        :to="{ name: 'community' }"
                        class="global-nav-link mobile-community-link"
                        :class="{ 'is-active': activeSection === 'community' }"
                        :aria-current="current('community')"
                        :aria-disabled="busy"
                        @click="navigate"
                    >Comunidad</RouterLink>
                    <span class="header-identity">
                        <PersonAvatar :photo-url="user.photo_url" class="header-avatar" />
                        <span class="header-user-name">{{ user.name }}</span>
                    </span>

                    <button
                        type="button"
                        class="btn btn-outline-primary"
                        :disabled="busy"
                        @click="$emit('logout')"
                    >
                        <span class="button-label">{{ busy ? 'Procesando...' : 'Cerrar sesión' }}</span>
                    </button>
                    <div class="header-tools">
                        <RouterLink
                            v-if="user.is_admin"
                            :to="{ name: 'admin-dashboard' }"
                            class="btn btn-primary header-admin-button"
                            :aria-disabled="busy"
                            @click="navigate"
                        ><span class="button-label">Administración</span></RouterLink>
                        <InstallApp class="header-install" />
                    </div>
                </div>
            </div>
        </div>

        <nav v-if="user" class="mobile-navigation" aria-label="Navegación principal móvil">
            <RouterLink
                v-for="link in mobileNavigation"
                :key="link.name"
                :to="{ name: link.name }"
                class="global-nav-link mobile-navigation-link"
                :class="{ 'is-active': activeSection === link.name }"
                active-class=""
                exact-active-class=""
                :aria-current="current(link.name)"
                :aria-disabled="busy"
                @click="navigate"
            >
                <img :src="link.icon" alt="" class="mobile-navigation-icon" height="40">
                <span class="nav-link-label">
                    {{ link.label }}
                    <span v-if="link.name === 'messages' && hasUnreadMessages" class="request-dot" aria-hidden="true"></span>
                    <span v-if="link.name === 'messages' && hasUnreadMessages" class="visually-hidden">. Tenés mensajes sin leer.</span>
                    <span
                        v-if="link.name === 'circle' && hasPendingRequests"
                        class="request-dot"
                        aria-hidden="true"
                    ></span>
                    <span
                        v-if="link.name === 'circle' && hasPendingRequests"
                        class="visually-hidden"
                    >. Tenés solicitudes recibidas pendientes.</span>
                </span>
            </RouterLink>
        </nav>
    </header>
</template>

<style scoped>
.brand-picture {
    display: contents;
}

.nav-link-label {
    position: relative;
    display: inline-block;
}

.request-dot {
    position: absolute;
    right: -8px;
    bottom: -4px;
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: var(--circuteca-green);
}

.site-header-content {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 24px;
    padding-block: 16px;
}

.header-menu {
    display: flex;
    flex: 1 1 0;
    flex-wrap: wrap;
    align-items: center;
    gap: 16px 24px;
    min-width: 0;
}

.header-account {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 16px;
    margin-left: auto;
}

.mobile-navigation,
.mobile-community-link,
.mobile-admin-link {
    display: none;
}

@media (min-width: 992px) {
    .header-menu:not(.is-authenticated) .global-nav {
        flex: 1;
    }

    .header-menu:not(.is-authenticated) [data-section='about'] {
        margin-inline-end: auto;
    }
    .header-menu:not(.is-authenticated) {
        justify-content: flex-end;
    }

    .header-menu:not(.is-authenticated) .global-nav {
        margin-inline-start: auto;
        margin-inline-end: 0;
    }

    .site-header-content {
        align-items: flex-end;
    }

    /* Compensa el margen inferior del imagotipo para centrar su texto con la nav. */
    .brand-link {
        padding-bottom: 5px;
    }

    .header-menu,
    .header-account,
    .global-nav {
        align-items: last baseline;
    }

    .global-nav-link {
        padding-block: 0;
    }

    .header-account .btn {
        margin-block: 0;
    }

}

@media (max-width: 991px) {
    .site-header-content {
        position: relative;
        justify-content: center;
        min-height: 160px;
        gap: 12px;
        padding-block: 30px;
    }

    .brand-logo {
        width: 224px;
        max-width: 100%;
    }

    .header-menu {
        flex: 1 0 100%;
        justify-content: center;
    }

    .header-menu .global-nav {
        justify-content: center;
        margin: 0;
    }

    .header-menu.is-authenticated {
        position: absolute;
        top: 4px;
        right: 12px;
        left: 12px;
        justify-content: flex-end;
    }

    .is-authenticated .global-nav {
        display: none;
    }

    .header-account {
        min-width: 0;
        flex-wrap: nowrap;
        gap: 8px;
        margin: 0;
        font-size: 0.75rem;
    }

    .header-user-name {
        max-width: 90px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .header-account .btn {
        padding: 3px 8px;
        font-size: inherit;
        white-space: nowrap;
    }

    .mobile-admin-link {
        display: inline;
    }

    .mobile-community-link {
        display: block;
        flex-basis: 100%;
    }

    .mobile-navigation {
        position: fixed;
        inset-inline: 0;
        bottom: 0;
        z-index: 200;
        display: flex;
        justify-content: space-between;
        align-items: center;
        column-gap: 0;
        min-height: var(--circuteca-mobile-nav-height);
        padding: 18px max(8px, env(safe-area-inset-left), env(safe-area-inset-right))
            calc(18px + env(safe-area-inset-bottom));
        border-top: 1px solid var(--circuteca-text);
        background: var(--circuteca-surface);
    }

    .mobile-navigation-link {
        display: grid;
        grid-template-rows: 40px 20px;
        grid-template-columns: minmax(0, 1fr);
        justify-items: center;
        align-content: center;
        gap: 4px;
        flex: 0 0 auto;
        width: auto;
        min-width: 0;
        min-height: 64px;
        padding: 0;
        font-size: clamp(0.625rem, 2.8vw, 1rem);
        line-height: 20px;
        text-align: center;
        white-space: nowrap;
    }

    .mobile-navigation-icon {
        display: block;
        flex-shrink: 0;
        width: 40px;
        height: 40px;
        max-width: 40px;
        object-fit: contain;
        object-position: center bottom;
    }

    .mobile-navigation-link .nav-link-label {
        width: 100%;
        min-width: 0;
        text-align: center;
    }

    .mobile-navigation-link .request-dot {
        right: auto;
        left: 50%;
        bottom: -5px;
        transform: translateX(-50%);
    }

    .mobile-navigation-link:focus-visible {
        outline-offset: -2px;
    }

}

.mobile-menu-toggle {
    display: none;
}

@media (max-width: 991px) {
    .site-header {
        border-color: var(--circuteca-green) !important;
    }

    .site-header .site-header-content {
        height: 159px;
        min-height: 159px;
        padding: 35px 0;
    }

    .site-header .brand-logo {
        width: 224px;
        height: 90px;
        object-fit: contain;
    }

    .site-header .mobile-menu-toggle {
        position: absolute;
        top: 14px;
        right: 11px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        width: 50px;
        height: 44px;
        padding: 4.4px 5px;
        border: 0;
        background: transparent;
    }

    .mobile-menu-toggle span {
        height: 6.4px;
        width: 100%;
        background: var(--circuteca-green);
    }

    .mobile-menu-toggle:focus-visible {
        outline: 3px solid var(--circuteca-green);
        outline-offset: 4px;
    }

    .site-header .header-menu {
        display: none;
    }

    .site-header .header-menu.is-open {
        display: block;
        position: absolute;
        top: 70px;
        right: 12px;
        left: auto;
        padding: 16px;
        border: 1px solid var(--circuteca-green);
        border-radius: 10px;
        background: var(--circuteca-paper);
        z-index: 250;
    }

    .site-header .header-menu:not(.is-authenticated) .global-nav {
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
    }

    .site-header .header-account {
        flex-direction: column;
        flex-wrap: nowrap;
        align-items: stretch;
        gap: 12px;
        font-size: 16px;
        max-width: 240px;
    }

    .header-account .header-identity {
        order: -1;
        align-items: center;
    }

    .header-account .header-user-name { max-width: none; }
    .header-account .mobile-community-link { flex-basis: auto; }
    .header-account .header-install :deep(.btn) { width: 100%; }

}

.header-install {
    margin-bottom: 0;
    min-width: 0;
    max-width: 100%;
}

.header-install :deep(.btn) {
    --bs-btn-color: var(--circuteca-paper);
    --bs-btn-hover-color: var(--circuteca-paper);
    --bs-btn-active-color: var(--circuteca-paper);
    --bs-btn-disabled-color: var(--circuteca-paper);
    --bs-btn-bg: var(--circuteca-lilac);
    --bs-btn-border-color: var(--circuteca-lilac);
    --bs-btn-hover-bg: var(--circuteca-lilac);
    --bs-btn-hover-border-color: var(--circuteca-green);
    --bs-btn-active-bg: var(--circuteca-lilac);
}

.header-tools {
    display: flex;
    flex-direction: column;
    align-items: stretch;
    gap: 8px;
    min-width: 0;
}

.header-tools .header-admin-button {
    width: auto;
    min-width: 0;
    min-height: 0;
    padding: 7px 14px;
    font-size: 16px;
}

.header-identity {
    display: inline-flex;
    align-items: baseline;
    gap: 8px;
    min-width: 0;
    max-width: 100%;
    vertical-align: middle;
}

.header-avatar {
    align-self: flex-end;
    width: 32px;
    height: 32px;
}

@media (min-width: 992px) {
    .header-identity {
        position: relative;
        align-items: center;
        min-height: 32px;
        padding-inline-start: 40px;
    }

    .header-avatar {
        position: absolute;
        inset-inline-start: 0;
        top: 50%;
        transform: translateY(-50%);
    }

    .header-tools,
    .header-install {
        baseline-source: last;
    }
}

</style>
