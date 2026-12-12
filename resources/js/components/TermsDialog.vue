<script>
import TermsContent from './TermsContent.vue';
import PrivacyContent from './PrivacyContent.vue';

export default {
    name: 'TermsDialog',
    components: { TermsContent, PrivacyContent },
    props: {
        documentType: { type: String, default: 'terms', validator: value => ['terms', 'privacy'].includes(value) },
    },
    computed: {
        title() { return this.documentType === 'privacy' ? 'Política de privacidad' : 'Términos y Condiciones'; },
        titleId() { return 'legal-dialog-' + this.documentType + '-title'; },
    },
    methods: {
        open() {
            this.$refs.dialog.showModal();
            this.$refs.dialog.scrollTop = 0;
            this.$refs.dialog.focus({ preventScroll: true });
        },
        close() { this.$refs.dialog.close(); },
    },
};
</script>

<template>
    <Teleport to="body">
        <dialog ref="dialog" class="terms-dialog component-scrollbar" :aria-labelledby="titleId" tabindex="-1"
            @click="$event.target === $event.currentTarget && close()">
            <h2 :id="titleId" class="h4 mb-4">{{ title }}</h2>
            <PrivacyContent v-if="documentType === 'privacy'" />
            <TermsContent v-else />
            <button type="button" class="btn btn-primary mt-3" @click="close"><span class="button-label">Entendido</span></button>
        </dialog>
    </Teleport>
</template>

<style scoped>
.terms-dialog {
    width: min(720px, calc(100% - 32px));
    max-height: calc(100dvh - 32px);
    margin: auto;
    padding: 28px;
    overflow-y: auto;
    border: 1px solid var(--circuteca-green);
    border-radius: 20px;
    background: var(--circuteca-paper);
    color: var(--circuteca-text);
}
.terms-dialog::backdrop { background: rgb(48 53 42 / 50%); }
</style>
