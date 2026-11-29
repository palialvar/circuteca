<script>
export default {
    name: 'LandingFooter',
    emits: ['legal'],
};
</script>

<template>
    <footer class="landing-footer">
        <div class="footer-content">
            <nav class="footer-navigation" aria-label="Navegación del pie de página">
                <RouterLink :to="{ name: 'about' }">Conocé Circuteca</RouterLink>
                <RouterLink :to="{ name: 'home' }">Catálogo Circular</RouterLink>
                <RouterLink :to="{ name: 'library' }">Tu Biblioteca</RouterLink>
                <RouterLink :to="{ name: 'wishlist' }">Tu Wishlist</RouterLink>
            </nav>
            <div class="footer-contact">
                <a class="contact-row" href="mailto:circuteca@gmail.com">
                    <img src="/landing/email.png" alt="" width="52" height="40" loading="lazy">
                    <span>Contacto:<br>circuteca@gmail.com</span>
                </a>
                <a class="contact-row" href="https://www.instagram.com/circuteca/" target="_blank" rel="noopener noreferrer">
                    <img class="instagram-icon" src="/landing/instagram.svg" alt="" loading="lazy">
                    <span>Instagram:<br>@circuteca</span>
                </a>
            </div>
            <div class="footer-legal">
                <button type="button" @click="$emit('legal', 'Política de privacidad')">Política de privacidad</button>
                <button type="button" @click="$emit('legal', 'Términos y condiciones')">Términos y Condiciones</button>
            </div>
            <p class="footer-copyright">© 2026 Circuteca. Paloma Álvarez. Todos los derechos reservados.</p>
        </div>
    </footer>
</template>

<style scoped>
.landing-footer { background: var(--circuteca-green); color: #fff; padding: 20px 40px 0; font-size: 16px; font-weight: 700; }
.footer-content { max-width: 1162px; margin-inline: auto; display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 0 40px; }
.footer-navigation { display: flex; flex-direction: column; align-items: start; }
.landing-footer a, .footer-legal button { color: inherit; text-decoration: none; line-height: 1.45; }
.landing-footer a:hover, .footer-legal button:hover { text-decoration: underline; }
.footer-contact { display: grid; gap: 8px; }
.contact-row { display: flex; align-items: center; gap: 16px; }
.contact-row > img { flex: 0 0 auto; object-fit: contain; }
.instagram-icon { transform: scaleX(-1); }
.footer-legal { display: flex; flex-direction: column; align-items: start; }
.footer-legal button { font: inherit; text-align: left; padding: 0; border: 0; background: none; }
.footer-copyright { grid-column: 1 / -1; text-align: right; margin: 8px 0 0; font-size: 16px; }
@media (max-width: 991px) {
    .landing-footer { padding: 12px 14px 24px; }
    .footer-content { grid-template-columns: minmax(0, 1fr); gap: 12px; }
    .footer-contact { gap: 10px; }
    .contact-row { gap: 16px; }
    .footer-copyright { margin: 0; text-align: left; font-size: 16px; max-width: 355px; }
}
</style>
