<script>
import { getInstallationState, refreshInstallationState, subscribeToInstallationChanges, takeInstallPrompt } from '../services/pwa';

export default {
    name: 'InstallApp',

    props: {
        landing: { type: Boolean, default: false },
    },

    data() {
        return {
            ...getInstallationState(),
            busy: false,
            helpVisible: false,
            error: '',
            unsubscribeInstallation: null,
        };
    },

    mounted() {
        this.unsubscribeInstallation = subscribeToInstallationChanges((state) => {
            this.installPrompt = state.installPrompt;
            this.installed = state.installed;
            this.ios = state.ios;
            if (state.installPrompt || state.installed) {
                this.helpVisible = false;
                this.error = '';
            }
        });
    },

    beforeUnmount() {
        this.unsubscribeInstallation?.();
    },

    methods: {
        async install() {
            if (this.busy || this.installed) return;
            this.error = '';
            const prompt = takeInstallPrompt();
            if (!prompt) {
                this.busy = true;
                await refreshInstallationState();
                this.busy = false;
                if (getInstallationState().installed) return;
                this.helpVisible = !this.helpVisible;
                return;
            }

            this.busy = true;
            this.helpVisible = false;
            try {
                await prompt.prompt();
                const choice = await prompt.userChoice;
                if (choice.outcome === 'accepted') this.helpVisible = false;
            } catch {
                this.error = 'No pudimos abrir la instalación. Podés instalar Circuteca desde el menú de tu navegador.';
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>

<template>
    <aside v-if="landing || (!installed && (installPrompt || ios || error))" class="install-app" :class="{ 'install-app-landing': landing }" aria-label="Instalación de Circuteca">
        <template v-if="landing">
            <button type="button" class="btn btn-primary landing-cta" :disabled="busy || installed" :aria-expanded="helpVisible" aria-controls="landing-install-help" @click="install">
                <template v-if="installed">Ya está instalada</template>
                <template v-else-if="busy">Preparando…</template>
                <template v-else><span class="install-desktop-label">Instalá ahora</span><span class="install-mobile-label">Descargá ahora</span></template>
            </button>
            <p v-if="installed" class="installed-message" role="status">
                Circuteca ya está instalada. Podés abrirla desde su ícono o desde «Abrir en aplicación» si tu navegador ofrece esa opción.
            </p>
            <p v-show="helpVisible" id="landing-install-help" class="install-help" role="status">
                <template v-if="ios">En Safari, tocá Compartir y elegí Agregar a inicio o Añadir a pantalla de inicio.</template>
                <template v-else>Para instalarla, abrí el menú de Chrome o Edge y buscá «Instalar Circuteca» o «Instalar esta página como aplicación». Si no aparece, usá la versión publicada por HTTPS o la vista previa del proyecto.</template>
            </p>
        </template>
        <button v-else-if="installPrompt" type="button" class="btn btn-outline-secondary" :disabled="busy" @click="install">
            <span class="button-label">{{ busy ? 'Preparando instalación…' : 'Instalar Circuteca' }}</span>
        </button>
        <template v-else-if="ios">
            <button type="button" class="btn btn-outline-secondary" :aria-expanded="helpVisible" aria-controls="ios-install-help" @click="helpVisible = !helpVisible"><span class="button-label">Cómo instalar Circuteca</span></button>
            <p v-show="helpVisible" id="ios-install-help" class="install-help">
                Abrí Circuteca en Safari, tocá <strong>Compartir</strong> y elegí
                <strong>Agregar a inicio</strong> (o <strong>Añadir a pantalla de inicio</strong>).
                Confirmá con <strong>Agregar</strong>.
            </p>
        </template>
        <p v-if="error" class="text-danger" role="alert">{{ error }}</p>
    </aside>
</template>

<style scoped>
.install-app {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    align-items: center;
    gap: 12px;
    margin-bottom: 20px;
}

.install-help {
    flex-basis: 100%;
    max-width: 560px;
    padding: 16px;
    margin: 0;
    border-left: 4px solid var(--circuteca-green);
    border-radius: 10px;
    background: var(--circuteca-surface);
    line-height: 1.6;
}

.install-app-landing { justify-content: center; margin: 0; }
.installed-message {
    flex-basis: 100%;
    max-width: 560px;
    margin: 0;
    color: var(--circuteca-green);
    line-height: 1.6;
}
.install-mobile-label { display: none; }
@media (max-width: 991px) {
    .install-app-landing .install-desktop-label { display: none; }
    .install-app-landing .install-mobile-label { display: inline; }
}
</style>
