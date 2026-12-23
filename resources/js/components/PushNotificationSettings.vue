<script>
import { getPushState, enablePush, disablePush } from '../services/pushNotifications';

export default {
    name: 'PushNotificationSettings',
    data() { return { status: 'loading', publicKey: '', busy: false, error: '', notice: '' }; },
    computed: {
        explanation() {
            return {
                loading: 'Consultando las notificaciones de este dispositivo…',
                active: 'Recibís avisos de mensajes nuevos y solicitudes de libros o de Tu Círculo en este dispositivo.',
                inactive: 'Activá los avisos de mensajes nuevos y solicitudes de libros o de Tu Círculo en este dispositivo.',
                blocked: 'Las notificaciones están bloqueadas. Podés permitirlas desde la configuración del navegador.',
                unsupported: 'Este navegador no permite activar notificaciones. En iPhone, abrí Circuteca desde el ícono instalado en la pantalla de inicio.',
                development: 'Las notificaciones se pueden activar en la app publicada.',
                unavailable: 'Las notificaciones estarán disponibles próximamente.',
                error: 'No pudimos consultar tus preferencias de notificaciones.',
            }[this.status];
        },
    },
    mounted() { this.refresh(); },
    methods: {
        async refresh() {
            this.error = '';
            try { Object.assign(this, await getPushState()); }
            catch (error) { this.error = error.message; this.status = 'error'; }
        },
        async toggle() {
            if (this.busy) return;
            this.busy = true; this.error = ''; this.notice = '';
            try {
                if (this.status === 'active') { await disablePush(); this.notice = 'Desactivaste las notificaciones en este dispositivo.'; }
                else if (await enablePush(this.publicKey)) this.notice = 'Activaste las notificaciones en este dispositivo.';
                await this.refresh();
            } catch (error) { this.error = error.message; }
            finally { this.busy = false; }
        },
    },
};
</script>

<template>
    <section class="push-settings" aria-labelledby="push-settings-title">
        <h2 id="push-settings-title">Notificaciones</h2>
        <p>{{ explanation }}</p>
        <p v-if="error" class="text-danger" role="alert">{{ error }}</p>
        <p v-if="notice" role="status">{{ notice }}</p>
        <button v-if="status === 'active' || status === 'inactive'" type="button" class="btn btn-outline-primary"
            :disabled="busy" @click="toggle"><span class="button-label">{{ busy ? 'Procesando…' : status === 'active' ? 'Desactivar notificaciones' : 'Activar notificaciones' }}</span></button>
        <button v-if="status === 'error'" type="button" class="btn btn-outline-secondary" @click="refresh">Reintentar</button>
    </section>
</template>

<style scoped>
.push-settings { max-width: 700px; margin-block: 32px; padding: 24px; border-radius: 14px; background: var(--circuteca-surface); }
h2 { margin-bottom: 12px; font-size: 1.5rem; font-weight: 700; }
</style>
