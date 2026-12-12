<script>
import TermsDialog from './TermsDialog.vue';

export default {
    name: 'AppFooter',
    components: { TermsDialog },
};
</script>

<template>
    <footer class="app-footer">
        <nav class="app-footer-content" aria-label="Enlaces del pie de página">
            <button type="button" aria-haspopup="dialog" @click="$refs.privacy.open()">Privacidad</button>
            <a class="footer-instagram" href="https://www.instagram.com/circuteca/" target="_blank" rel="noopener noreferrer" aria-label="Circuteca en Instagram">
                <img src="/landing/instagram.svg" alt="" width="18" height="18">
                <span>Circuteca</span>
            </a>
            <button type="button" aria-haspopup="dialog" @click="$refs.terms.open()">Términos y Condiciones</button>
        </nav>
        <TermsDialog ref="privacy" document-type="privacy" />
        <TermsDialog ref="terms" />
    </footer>
</template>

<style scoped>
.app-footer { background: var(--circuteca-green); color: #fff; }
.app-footer-content { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 8px 24px; padding-block: 10px; }
.app-footer a,
.app-footer button { padding: 0; border: 0; background: transparent; color: inherit; font: inherit; font-size: 14px; line-height: 1.5; text-decoration: none; cursor: pointer; }
.footer-instagram { display: inline-flex; align-items: center; gap: 6px; }
.footer-instagram img { display: block; width: 18px; height: 18px; object-fit: contain; }
.app-footer a:hover,
.app-footer button:hover { text-decoration: underline; }
.app-footer :is(a, button):focus-visible { outline: 2px solid #fff; outline-offset: 4px; }
@media (max-width: 991px) {
    .app-footer-content { column-gap: 12px; }
    .app-footer a, .app-footer button { font-size: 12px; }
}
</style>
