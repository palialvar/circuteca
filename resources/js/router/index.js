import { createRouter, createWebHistory } from 'vue-router';
import GiftCatalogPage from '../pages/GiftCatalogPage.vue';
import AboutPage from '../pages/AboutPage.vue';
import PublicGiftPage from '../pages/PublicGiftPage.vue';
import LoginPage from '../pages/LoginPage.vue';
import RegisterPage from '../pages/RegisterPage.vue';
import ForgotPasswordPage from '../pages/ForgotPasswordPage.vue';
import ResetPasswordPage from '../pages/ResetPasswordPage.vue';
import CollectionPage from '../pages/CollectionPage.vue';
import ManualBookPage from '../pages/ManualBookPage.vue';
import LibraryItemPage from '../pages/LibraryItemPage.vue';
import CirclePage from '../pages/CirclePage.vue';
import CircleBooksPage from '../pages/CircleBooksPage.vue';
import CircleBookPage from '../pages/CircleBookPage.vue';
import ProfilePage from '../pages/ProfilePage.vue';
import MessagesPage from '../pages/MessagesPage.vue';
import CommunityPage from '../pages/CommunityPage.vue';
import { ensureSession, getAuthState } from '../services/auth';
import { createSessionGuard } from './guards';
import adminRoutes from '../admin/router';

const router = createRouter({
    history: createWebHistory(),

    routes: [
        ...adminRoutes,
        {
            path: '/comunidad',
            name: 'community',
            component: CommunityPage,
            meta: { requiresAuth: true, requiresSubscriber: true },
        },
        {
            path: '/',
            name: 'home',
            component: GiftCatalogPage,
        },
        {
            path: '/conoce-circuteca',
            name: 'about',
            component: AboutPage,
        },
        {
            path: '/regalos/:libraryItemId([1-9]\\d*)',
            name: 'public-gift',
            component: PublicGiftPage,
            props: true,
        },
        {
            path: '/login',
            name: 'login',
            component: LoginPage,
            meta: { guestOnly: true },
        },
        {
            path: '/registro',
            name: 'register',
            component: RegisterPage,
            meta: { guestOnly: true },
        },
        {
            path: '/recuperar-contrasena',
            name: 'forgot-password',
            component: ForgotPasswordPage,
            meta: { guestOnly: true },
        },
        {
            path: '/restablecer-contrasena',
            name: 'reset-password',
            component: ResetPasswordPage,
            meta: { guestOnly: true },
        },
        {
            path: '/biblioteca',
            name: 'library',
            component: CollectionPage,
            props: { collection: 'library' },
            meta: { requiresAuth: true },
        },
        {
            path: '/biblioteca/carga-manual',
            name: 'manual-book',
            component: ManualBookPage,
            meta: { requiresAuth: true },
        },
        {
            path: '/biblioteca/:libraryItemId([1-9]\\d*)',
            name: 'library-item',
            component: LibraryItemPage,
            props: true,
            meta: { requiresAuth: true },
        },
        {
            path: '/wishlist',
            name: 'wishlist',
            component: CollectionPage,
            props: { collection: 'wishlist' },
            meta: { requiresAuth: true },
        },
        {
            path: '/circulo',
            name: 'circle',
            component: CirclePage,
            meta: { requiresAuth: true },
        },
        {
            path: '/circulo/:userId([1-9]\\d*)/libros',
            name: 'circle-books',
            component: CircleBooksPage,
            props: true,
            meta: { requiresAuth: true },
        },
        {
            path: '/circulo/:userId([1-9]\\d*)/libros/:libraryItemId([1-9]\\d*)',
            name: 'circle-book',
            component: CircleBookPage,
            props: true,
            meta: { requiresAuth: true },
        },
        {
            path: '/mensajes',
            name: 'messages',
            component: MessagesPage,
            meta: { requiresAuth: true },
        },
        {
            path: '/perfil',
            name: 'profile',
            component: ProfilePage,
            meta: { requiresAuth: true },
        },
        {
            path: '/perfil/:userId([1-9]\\d*)',
            name: 'user-profile',
            component: ProfilePage,
            props: true,
            meta: { requiresAuth: true },
        },
        {
            path: '/mi-perfil',
            redirect: { name: 'profile' },
        },
        {
            path: '/mi-circulo',
            redirect: { name: 'circle' },
        },
        {
            path: '/mi-circulo/:userId([1-9]\\d*)/libros',
            redirect: (to) => ({ name: 'circle-books', params: to.params }),
        },
        {
            path: '/:pathMatch(.*)*',
            redirect: '/',
        },
    ],
});

router.beforeEach(
    createSessionGuard({ ensureSession, getAuthState })
);

export default router;
