import 'bootstrap/dist/css/bootstrap.min.css';
import '../css/app.css';

import { createApp } from 'vue';
import App from './App.vue';
import router from './router';
import { initializeInstallation, registerServiceWorker } from './services/pwa';
import { initializePushNotifications } from './services/pushNotifications';

initializeInstallation();
registerServiceWorker();
initializePushNotifications();

const app = createApp(App);

app.use(router);

router.isReady().then(() => {
    app.mount('#app');
});
