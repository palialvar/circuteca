import AdminLayout from '../components/AdminLayout.vue';
import DashboardPage from '../pages/DashboardPage.vue';
import UsersPage from '../pages/UsersPage.vue';
import UserFormPage from '../pages/UserFormPage.vue';

export default [
    {
        path: '/admin',
        component: AdminLayout,
        meta: { requiresAuth: true, requiresAdmin: true, adminArea: true },
        children: [
            { path: '', name: 'admin-dashboard', component: DashboardPage },
            { path: 'usuarios', name: 'admin-users', component: UsersPage },
            { path: 'usuarios/nuevo', name: 'admin-user-create', component: UserFormPage },
            {
                path: 'usuarios/:userId([1-9]\\d*)',
                name: 'admin-user-edit',
                component: UserFormPage,
                props: true,
            },
        ],
    },
];
