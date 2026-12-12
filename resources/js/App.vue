<script>
import { RouterView } from 'vue-router';
import GlobalHeader from './components/GlobalHeader.vue';
import ReleaseBanner from './components/ReleaseBanner.vue';
import AppFooter from './components/AppFooter.vue';
import {
    getAuthState,
    logout,
    subscribeToAuthChanges,
} from './services/auth';

export default {
    name: 'App',

    components: {
        GlobalHeader,
        ReleaseBanner,
        AppFooter,
        RouterView,
    },

    data() {
        return {
            session: getAuthState(),
            unsubscribeAuth: null,
        };
    },

    computed: {
        currentUser() {
            return this.session.user;
        },

        isSessionBusy() {
            return this.session.busy;
        },

        sessionErrorMessage() {
            return this.session.error;
        },

        navigationLinks() {
            return this.currentUser
                ? [
                    { name: 'library', label: 'Tu Biblioteca' },
                    { name: 'wishlist', label: 'Tu Wishlist' },
                    { name: 'circle', label: 'Tu Círculo' },
                    { name: 'profile', label: 'Tu Perfil' },
                    { name: 'messages', label: 'Mensajes' },
                    ...(this.currentUser.is_subscriber || this.currentUser.is_admin
                        ? [{ name: 'community', label: 'Comunidad' }]
                        : []),
                ]
                : [
                    { name: 'about', label: 'Conocé Circuteca' },
                    { name: 'login', label: 'Ingresar' },
                    { name: 'register', label: 'Crear cuenta' },
                ];
        },

        activeNavigationSection() {
            const routeName = this.$route.name;

            if (['library-item', 'manual-book'].includes(routeName)) {
                return 'library';
            }

            if (['circle-books', 'circle-book'].includes(routeName)) {
                return 'circle';
            }

            if (routeName === 'user-profile') {
                return Number(this.$route.params.userId)
                    === Number(this.currentUser?.id)
                    ? 'profile'
                    : 'circle';
            }

            return routeName;
        },
    },

    mounted() {
        this.unsubscribeAuth = subscribeToAuthChanges((state) => {
            this.session = state;
        });
    },

    beforeUnmount() {
        this.unsubscribeAuth?.();
    },

    methods: {
        async signOut() {
            if (await logout()) {
                await this.$router.replace({ name: 'login' });
            }
        },
    },
};
</script>

<template>
    <GlobalHeader
        :library-view="$route.name === 'library'"
        :circle-view="$route.name === 'circle'"
        v-if="!$route.meta.adminArea"
        :user="currentUser"
        :navigation="navigationLinks"
        :active-section="activeNavigationSection"
        :busy="isSessionBusy"
        @logout="signOut"
    />

    <ReleaseBanner v-if="currentUser && !$route.meta.adminArea" :user-id="currentUser.id" />

    <main :class="$route.meta.adminArea ? '' : $route.name === 'about' ? 'landing-main' : ['container py-4', { 'catalog-main': $route.name === 'home', 'library-main': $route.name === 'library', 'wishlist-main': $route.name === 'wishlist', 'circle-main': $route.name === 'circle', 'circle-books-main': $route.name === 'circle-books', 'profile-main': ['profile', 'user-profile'].includes($route.name) }]">
        <div
            v-if="currentUser && sessionErrorMessage"
            class="alert alert-danger"
            role="alert"
        >
            {{ sessionErrorMessage }}
        </div>

        <RouterView v-slot="{ Component }">
            <component
                :is="Component"
                :key="currentUser?.id ?? 'guest'"
            />
        </RouterView>
    </main>
    <AppFooter v-if="currentUser && !$route.meta.adminArea && $route.name !== 'about'" />
</template>
