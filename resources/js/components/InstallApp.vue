<script>
export default {
    name: 'InstallApp',

    props: {
        landing: { type: Boolean, default: false },
    },

    data() {
        return {
            installPrompt: null,
            installed: false,
            ios: false,
            busy: false,
            helpVisible: false,
            error: '',
            displayMode: null,
        };
    },

    mounted() {
        if (!import.meta.env?.PROD) return;

        this.displayMode = window.matchMedia('(display-mode: standalone)');
        this.installed = this.displayMode.matches || navigator.standalone === true;
        this.ios = /iPad|iPhone|iPod/.test(navigator.userAgent)
            || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        window.addEventListener('beforeinstallprompt', this.prepareInstall);
        window.addEventListener('appinstalled', this.finishInstall);
        this.displayMode.addEventListener('change', this.updateDisplayMode);
    },

    beforeUnmount() {
        window.removeEventListener('beforeinstallprompt', this.prepareInstall);
        window.removeEventListener('appinstalled', this.finishInstall);
        this.displayMode?.removeEventListener('change', this.updateDisplayMode);
    },

    methods: {
        prepareInstall(event) {
            event.preventDefault();
            this.installPrompt = event;
        },

        finishInstall() {
            this.installed = true;
            this.installPrompt = null;
            this.helpVisible = false;
        },

        updateDisplayMode(event) {
            this.installed = event.matches || navigator.standalone === true;
        },

        async install() {
            if (this.busy) return;
            if (!this.installPrompt) {
                this.helpVisible = !this.helpVisible;
                return;
            }

            const prompt = this.installPrompt;
            this.busy = true;
            this.error = '';
            try {
                await prompt.prompt();
                const choice = await prompt.userChoice;
                if (choice.outcome === 'accepted') this.finishInstall();
            } catch {
                this.error = 'No pudimos abrir la instalación. Podés instalar Circuteca desde el menú de tu navegador.';
            } finally {
                this.installPrompt = null;
                this.busy = false;
            }
        },
    },
};
</script>

<template>
    <aside v-if="landing || (!installed && (installPrompt || ios || error))" class="install-app" :class="{ 'install-app-landing': landing }" aria-label="Instalación de Circuteca">
        <template v-if="landing">
            <button type="button" class="btn btn-primary" :disabled="busy || installed" :aria-expanded="helpVisible" aria-controls="landing-install-help" @click="install">
                <template v-if="installed">Ya está instalada</template>
                <template v-else-if="busy">Preparando…</template>
                <template v-else><span class="install-desktop-label">Instalá ahora</span><span class="install-mobile-label">Descargá ahora</span></template>
            </button>
            <p v-show="helpVisible" id="landing-install-help" class="install-help" role="status">
                <template v-if="ios">En Safari, tocá Compartir y elegí Agregar a inicio o Añadir a pantalla de inicio.</template>
                <template v-else>Para instalarla, abrí el menú de Chrome o Edge y buscá «Instalar Circuteca» o «Instalar esta página como aplicación». Si no aparece, usá la versión publicada por HTTPS o la vista previa del proyecto.</template>
            </p>
        </template>
        <button v-else-if="installPrompt" type="button" class="btn btn-outline-primary" :disabled="busy" @click="install">
            {{ busy ? 'Preparando instalación…' : 'Instalar Circuteca' }}
        </button>
        <template v-else-if="ios">
            <button type="button" class="btn btn-outline-primary" :aria-expanded="helpVisible" aria-controls="ios-install-help" @click="helpVisible = !helpVisible">
                Cómo instalar Circuteca
            </button>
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
.install-mobile-label { display: none; }
@media (max-width: 991px) {
    .install-app-landing .install-desktop-label { display: none; }
    .install-app-landing .install-mobile-label { display: inline; }
}
</style>
