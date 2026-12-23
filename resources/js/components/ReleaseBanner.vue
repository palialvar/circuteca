<script>
const releaseKey = 'circuteca:release:1.3:dismissed:';

export default {
    name: 'ReleaseBanner',
    props: { userId: { type: Number, required: true } },
    data() {
        return { visible: false };
    },
    watch: {
        userId: {
            immediate: true,
            handler() {
                try {
                    this.visible = localStorage.getItem(releaseKey + this.userId) !== 'true';
                } catch {
                    this.visible = true;
                }
            },
        },
    },
    methods: {
        dismiss() {
            this.visible = false;
            try {
                localStorage.setItem(releaseKey + this.userId, 'true');
            } catch {
                // Si el navegador bloquea el almacenamiento, se cierra durante esta visita.
            }
        },
    },
};
</script>

<template>
    <div v-if="visible" class="container release-banner-container">
        <aside class="release-banner" aria-label="Novedades de la versión 1.3">
            <p><strong>Versión 1.3:</strong> habilitamos las notificaciones push en los dispositivos móbiles y agregamos barras de búsqueda en las bibliotecas. Para activar las notificaciones volvé a iniciar sesión en la app, entrá a Tu Perfil, scrolleá hasta abajo y activá las notificaciones.</p>
            <button type="button" class="release-banner-close" aria-label="Cerrar aviso de la versión 1.3" @click="dismiss">
                <span aria-hidden="true">×</span>
            </button>
        </aside>
    </div>
</template>

<style scoped>
.release-banner-container { margin-top: 24px; }
.release-banner {
    display: flex;
    align-items: flex-start;
    gap: 16px;
    padding: 18px 20px;
    border: 1px solid var(--circuteca-green);
    border-left-width: 5px;
    border-radius: 12px;
    background: var(--circuteca-surface);
    color: var(--circuteca-text);
}
.release-banner p { flex: 1; min-width: 0; margin: 0; line-height: 1.6; }
.release-banner strong { color: var(--circuteca-green); }
.release-banner-close {
    display: grid;
    place-items: center;
    flex: 0 0 32px;
    width: 32px;
    height: 32px;
    padding: 0;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: var(--circuteca-green);
    font-size: 28px;
    line-height: 1;
    cursor: pointer;
}
.release-banner-close:hover { background: var(--circuteca-green); color: var(--circuteca-paper); }
.release-banner-close:focus-visible { outline: 2px solid var(--circuteca-green); outline-offset: 3px; }
@media (max-width: 575px) {
    .release-banner { gap: 8px; padding: 14px; }
}
</style>
