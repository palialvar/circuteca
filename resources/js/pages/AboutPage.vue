<script>
import InstallApp from '../components/InstallApp.vue';
import LandingFeature from '../components/LandingFeature.vue';
import LandingFooter from '../components/LandingFooter.vue';
import TermsContent from '../components/TermsContent.vue';
import PrivacyContent from '../components/PrivacyContent.vue';

export default {
    name: 'AboutPage',
    components: { InstallApp, LandingFeature, LandingFooter, TermsContent, PrivacyContent },

    computed: {
        isLegalNotice() {
            return ['Términos y condiciones', 'Política de privacidad'].includes(this.noticeTitle);
        },
    },

    data() {
        return {
            giftSteps: [
                { text: 'Buscá o agregá ese libro a tu biblioteca.', image: '/landing/library.png' },
                { text: 'Elegí la opción "Préstamo y Regalo".', image: '/landing/gift.png' },
                { text: 'El libro queda disponible en el Catálogo Público de libros que se regalan.', image: '/landing/search.png' },
                { text: 'Podes encontrar el catálogo en la sección "Wishlist".', image: '/landing/marcador-prestado.png' },
            ],
            noticeTitle: 'Próximamente',
            noticeMessage: '',
            previousTitle: '',
        };
    },

    mounted() {
        this.previousTitle = document.title;
        document.title = 'Conocé Circuteca';
    },

    beforeUnmount() {
        document.title = this.previousTitle || 'Circuteca';
    },

    methods: {
        showSubscriptionNotice() {
            this.showNotice('Próximamente', 'Estamos preparando las suscripciones y sus beneficios. Todavía no se realizan cobros ni se habilitan promociones desde Circuteca.');
        },

        showLegalNotice(title) {
            this.showNotice(title, 'Este documento estará disponible próximamente.');
        },

        showNotice(title, message) {
            this.noticeTitle = title;
            this.noticeMessage = message;
            this.$refs.notice.showModal();
        },

        closeNotice() {
            this.$refs.notice.close();
        },
    },
};
</script>

<template>
    <div id="landing-top" class="about-page">
        <section class="landing-hero" aria-labelledby="landing-title">
            <div class="hero-scene">
                <img class="hero-photo" src="/landing/hero.png" alt="Un rincón de lectura con libros, plantas y luz natural" width="1672" height="941" fetchpriority="high">
                <img class="hero-phone" src="/landing/phone-mockup.png" alt="Circuteca instalada en un teléfono, con la biblioteca de libros abierta" width="878" height="1790" decoding="async">
            </div>
            <h1 id="landing-title">Tus libros ya tienen comunidad</h1>
            <p class="hero-description">Organizá tu biblioteca, descubrí nuevas lecturas y conectá con otros lectores. Podés usarla como aplicación tanto en tu computadora como en tu celular o tablet.</p>
            <div class="hero-install"><InstallApp landing /></div>
        </section>

        <div class="landing-sections">
            <LandingFeature id="organiza-tu-biblioteca" title="Tu biblioteca física, organizada en un solo lugar" image="/landing/library-photo.png" image-alt="Una biblioteca de madera llena de libros y plantas">
                <template #description>Cargá los libros que tenés en tu casa, mantené tu colección al día y gestioná todo lo relacionado con tus lecturas, en un espacio pensado para lectores.</template>
                <template #image-overlay><img class="library-mobile-overlay" src="/landing/library-mobile-demo.png" alt="Ejemplo de la organización de los libros dentro de Circuteca" width="1122" height="698" loading="lazy"></template>
                <div class="library-demo demo-panel">
                    <div class="demo-search-link">
                        <span>Buscar un libro por título o ISBN</span>
                        <span class="demo-search-input"><img src="/landing/search.png" alt="" width="26" height="25" loading="lazy"></span>
                    </div>
                    <span class="btn btn-outline-primary demo-scan-button">Escanear ISBN</span>
                    <span class="demo-or">O</span>
                    <span class="btn btn-primary demo-manual-button"><span class="button-label">Carga manual</span></span>
                </div>
            </LandingFeature>

            <LandingFeature id="registra-tus-lecturas" title="Registrá cada etapa de tus lecturas" image="/landing/reading-photo.png" image-alt="Un libro abierto junto a una taza de café" image-side="left" crop>
                <template #description>Llevá el registro de lo que leés, lo que ya leíste, dale puntaje y armá una lista con lo que te gustaría leer.</template>
                <div class="reading-demo demo-panel" aria-label="Ejemplos de puntaje, estados de lectura y wishlist">
                    <div class="reading-badges">
                        <span class="demo-rating">5<img src="/landing/star.png" alt="estrellas" width="27" height="26" loading="lazy"></span>
                        <span class="demo-badge">Leído<img src="/landing/read.png" alt="" width="23" height="27" loading="lazy"></span>
                        <span class="demo-badge">Por leer<img src="/landing/to-read.png" alt="" width="23" height="27" loading="lazy"></span>
                        <span class="demo-badge">Leyendo<img src="/landing/reading.png" alt="" width="23" height="27" loading="lazy"></span>
                    </div>
                    <div class="demo-wishlist">Tu Wishlist <img src="/landing/borrowed.png" alt="" width="41" height="48" loading="lazy"><img src="/landing/gift.png" alt="" width="37" height="48" loading="lazy"></div>
                </div>
            </LandingFeature>

            <LandingFeature id="comparte-tus-libros" title="Prestá tus libros sin perderles el rastro" image="/landing/loan-photo.png" image-alt="Dos personas compartiendo un libro">
                <template #description>Registrá a quién prestaste cada libro, seguí el estado, la fecha de devolución y llevá el historial completo del ejemplar.</template>
                <div class="loan-demo demo-panel" aria-label="Ejemplo de un préstamo registrado">
                    <span class="loan-badge">Prestado <span class="demo-person">Agustina</span><img src="/landing/borrowed.png" alt="" width="23" height="27" loading="lazy"></span>
                    <time datetime="2026-11-22">22/11/2026</time>
                </div>
            </LandingFeature>

            <section class="landing-gifts" aria-labelledby="landing-gifts-title">
                <h2 id="landing-gifts-title">Ese libro puede ser la próxima lectura de alguien</h2>
                <p>Si tenés un libro que querés regalar, marcalo como disponible para regalo y pasa a ser parte del <RouterLink :to="{ name: 'home' }">catálogo público</RouterLink>.</p>
                <ol class="gift-steps">
                    <li v-for="(step, index) in giftSteps" :key="step.text">
                        <picture class="step-icon"><source v-if="step.mobileImage" media="(max-width: 991px)" :srcset="step.mobileImage"><img :src="step.image" alt="" loading="lazy"></picture>
                        <span>{{ index + 1 }}. {{ step.text }}</span>
                        <span v-if="index < giftSteps.length - 1" class="step-arrow" aria-hidden="true"><img class="desktop-art" src="/landing/step-arrow.svg" alt="" loading="lazy"><img class="mobile-art" src="/landing/step-arrow-mobile.svg" alt="" loading="lazy"></span>
                    </li>
                </ol>
            </section>

            <LandingFeature id="tu-circulo-lector" title="Sumá personas a tu Círculo lector" image="/landing/circle-photo.png" image-alt="Un grupo de lectores conversando y compartiendo libros" image-side="left">
                <template #description>Conectá con amigos y otros lectores, descubrí qué libros tienen en sus bibliotecas, conocé sus lecturas y encontrá libros que tengan disponibles para prestar.</template>
                <div class="circle-book-demo demo-panel" aria-label="Ejemplo de un libro disponible en una biblioteca del círculo">
                    <picture class="demo-book-cover"><source media="(max-width: 991px)" srcset="/landing/cover-cien-anos.png"><img src="/landing/cover-1984.png" alt="Portada del libro del ejemplo" width="328" height="500" loading="lazy"></picture>
                    <span class="demo-book-title"><span class="desktop-art">1984</span><span class="mobile-art">Cien Años de Soledad</span></span>
                    <em class="demo-book-author"><span class="desktop-art">George Orwell</span><span class="mobile-art">Gabriel García Márquez</span></em>
                    <span class="demo-rating circle-rating"><span class="desktop-art">4,5</span><span class="mobile-art">5</span><img src="/landing/star.png" alt="estrellas" width="27" height="26" loading="lazy"></span>
                    <div class="demo-book-state"><span>Estado:</span><span class="demo-badge">Disponible préstamo<img src="/landing/available.png" alt="" width="23" height="27" loading="lazy"></span></div>
                    <picture class="circle-gift"><source media="(max-width: 991px)" srcset="/landing/gift.png"><img src="/regalo-unmarked.png" alt="Marcar como regalo" width="31" height="40" loading="lazy"></picture>
                </div>
            </LandingFeature>

            <section class="landing-subscription" aria-labelledby="landing-subscription-title">
                <h2 id="landing-subscription-title">¿Te gusta el proyecto? ¡Sumate con tu suscripción y recibís beneficios!</h2>
                <p>Accedé a descuentos en editoriales y librerías, promociones, sorteos y experiencias exclusivas pensadas para la comunidad lectora.</p>
                <div class="partners-coming-soon">PRÓXIMAMENTE</div>
                <button type="button" class="btn btn-primary landing-cta subscribe-button" @click="showSubscriptionNotice"><span class="button-label">Suscribite</span></button>
            </section>
        </div>

        <LandingFooter @legal="showLegalNotice" />

        <dialog ref="notice" class="landing-notice" :class="{ 'legal-notice': isLegalNotice }" aria-labelledby="landing-notice-title" :aria-describedby="isLegalNotice ? undefined : 'landing-notice-message'" @click="$event.target === $event.currentTarget && closeNotice()">
            <h2 id="landing-notice-title">{{ noticeTitle }}</h2>
            <TermsContent v-if="noticeTitle === 'Términos y condiciones'" />
            <PrivacyContent v-else-if="noticeTitle === 'Política de privacidad'" />
            <p v-else id="landing-notice-message">{{ noticeMessage }}</p>
            <button type="button" class="btn btn-primary" @click="closeNotice"><span class="button-label">Entendido</span></button>
        </dialog>
    </div>
</template>

<style scoped>
.about-page { --landing-section-gap: 90px; --landing-gutter: var(--circuteca-content-gutter); --landing-content-width: var(--circuteca-content-width); --landing-shadow: 4px 4px 4px rgb(0 0 0 / 25%); position: relative; width: 100%; color: var(--circuteca-text); }
.landing-hero,
.landing-sections { max-width: var(--landing-content-width); margin-inline: auto; }
.landing-hero { position: relative; min-height: 560px; padding: 86px var(--landing-gutter) 48px; display: grid; grid-template-columns: minmax(0, 40%) minmax(0, 1fr); grid-template-rows: auto auto auto; row-gap: 24px; }
.hero-scene { position: absolute; top: 48px; right: 0; width: 55.3%; height: 448px; }
.hero-photo { display: block; width: 100%; height: 100%; object-fit: cover; }
.hero-scene::after { content: ''; position: absolute; inset: 0; background: linear-gradient(90deg, var(--circuteca-paper) 4.6%, transparent 36.8%); pointer-events: none; }
.hero-phone { position: absolute; z-index: 1; left: 17px; top: 28px; width: 192px; height: 392px; object-fit: contain; }
:root #app main .landing-hero h1 { position: relative; z-index: 1; grid-column: 1; margin: 0; font-size: 40px; font-weight: 800; line-height: 58px; color: var(--circuteca-green); max-width: 574px; align-self: start; }
.hero-description { grid-column: 1; position: relative; z-index: 1; margin: 0; font-size: calc(25px - 1pt); font-weight: 600; line-height: 1.36; align-self: end; }
.hero-install { grid-column: 1; align-self: end; }
:root .about-page :deep(.btn.btn-primary.landing-cta) {
    font-size: calc(18px + 1pt);
    line-height: 26px;
    min-height: 50px;
    padding: 11px 22px;
}
.demo-manual-button { cursor: default; pointer-events: none; }
.demo-scan-button { cursor: default; pointer-events: none; }
.landing-sections { display: grid; gap: var(--landing-section-gap); padding: 0 var(--landing-gutter) 95px; }
.library-demo { max-width: 437px; height: 215px; min-height: 215px; margin: 16px auto 0; padding: 12px 28px; display: flex; flex-direction: column; align-items: flex-start; justify-content: center; gap: 8px; box-shadow: var(--landing-shadow); }
.demo-panel { background: var(--circuteca-surface); border-radius: 20px; }
.demo-search-link { display: grid; gap: 8px; width: 100%; font-size: 16px; line-height: 22px; color: var(--circuteca-text); text-decoration: none; text-align: left; }
.demo-search-input { display: flex; height: 34px; width: 100%; align-items: center; justify-content: flex-end; padding-right: 9px; border: 1px solid var(--circuteca-green); border-radius: 10px; background: var(--circuteca-paper); box-shadow: var(--landing-shadow); }
.demo-or { font-size: 14px; line-height: 18px; }
:root .about-page .library-demo .btn { flex: 0 0 auto; min-height: 28px; padding: 3px 10px; font-size: 14px; line-height: 20px; }
.library-mobile-overlay { display: none; }
.reading-demo { min-height: 150px; padding: 18px 36px 12px; margin-top: 4px; box-shadow: var(--landing-shadow); }
.reading-badges { display: flex; align-items: center; justify-content: space-between; gap: 16px; }
.demo-rating, .demo-badge { display: inline-flex; align-items: center; justify-content: space-between; gap: 10px; border: 1px solid var(--circuteca-green); border-radius: 10px; min-height: 38px; padding: 4px 7px 4px 10px; font-size: 18px; line-height: 1.2; }
.demo-rating { min-width: 79px; font-size: 20px; }
.demo-badge { min-width: 120px; }
.demo-badge > img { flex: 0 0 auto; object-fit: contain; }
.demo-wishlist { display: flex; justify-content: center; align-items: flex-end; gap: 16px; margin-top: 18px; font-size: 30px; font-weight: 700; color: var(--circuteca-text); text-decoration: none; }
.demo-wishlist > img { object-fit: contain; }
.loan-demo { display: flex; align-items: center; justify-content: center; gap: 20px; width: min(100%, 341px); min-height: 125px; margin: 0 auto; padding: 20px 16px; }
.loan-badge { position: relative; display: flex; flex-direction: column; min-width: 137px; border: 1px solid var(--circuteca-green); border-radius: 10px; padding: 4px 34px 4px 10px; font-size: 18px; }
.loan-badge img { position: absolute; right: 7px; top: 7px; }
.demo-person { color: var(--circuteca-green); text-decoration: underline; }
.loan-demo time { font-size: 25px; color: var(--circuteca-green); white-space: nowrap; }
.landing-gifts h2, .landing-subscription h2 { margin: 0 0 8px; color: var(--circuteca-green); font-size: calc(40px - 2pt); line-height: 1.36; font-weight: 700; }
.landing-gifts > p, .landing-subscription > p { font-size: calc(25px - 1pt); line-height: 1.36; font-weight: 600; margin-bottom: 0; }
.landing-gifts > p a { color: inherit; text-decoration: none; }
.landing-gifts > p a:hover { text-decoration: underline; }
.gift-steps { list-style: none; display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 99px; padding: 0; margin: 54px 32px 0 36px; }
.gift-steps > li { position: relative; display: flex; flex-direction: column; align-items: center; justify-content: flex-start; gap: 20px; min-height: 172px; background: var(--circuteca-surface); padding: 18px 15px 16px; border-radius: 20px; font-size: 16px; line-height: 1.3; font-weight: 700; text-align: center; }
.step-icon { display: grid; place-items: center; width: 66px; height: 63px; }
.step-icon > img { max-width: 66px; max-height: 63px; object-fit: contain; }
.step-arrow { position: absolute; left: calc(100% + 23px); top: calc(50% - 18px); }
.circle-book-demo { display: grid; grid-template-columns: 54px minmax(0, 1fr) 62px 96px 31px; grid-template-areas: 'cover title rating state gift' 'cover author rating state gift'; gap: 8px 14px; align-items: center; padding: 15px; margin-top: 28px; min-height: 110px; border-radius: 10px; }
.demo-book-cover { grid-area: cover; }
.demo-book-cover > img { width: 53px; height: 80px; object-fit: cover; box-shadow: var(--landing-shadow); }
.demo-book-title { grid-area: title; font-size: 20px; line-height: 1.4; align-self: end; }
.demo-book-author { grid-area: author; font-size: 12px; align-self: start; }
.circle-rating { grid-area: rating; min-width: 0; font-size: 14px; min-height: 27px; padding: 2px 5px; gap: 4px; }
.circle-rating img { width: 19px; height: 18px; }
.demo-book-state { grid-area: state; display: grid; gap: 6px; font-size: 20px; }
.demo-book-state .demo-badge { min-width: 0; width: 96px; gap: 5px; font-size: 12px; min-height: 46px; padding: 5px; }
.demo-book-state img { width: 16px; height: 19px; }
.circle-gift { grid-area: gift; align-self: end; padding-bottom: 10px; }
.circle-gift img { object-fit: contain; }
.landing-subscription { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); grid-template-areas: 'title partners' 'copy partners' 'button partners'; column-gap: 55px; row-gap: 22px; }
.landing-subscription h2 { grid-area: title; }
.landing-subscription > p { grid-area: copy; }
.partners-coming-soon { grid-area: partners; display: grid; place-items: center; min-height: 220px; padding: 32px; border-radius: 20px; background: var(--circuteca-surface); color: var(--circuteca-green); font-size: clamp(24px, 3vw, 36px); font-weight: 700; overflow-wrap: anywhere; }
.subscribe-button { grid-area: button; justify-self: center; align-self: start; }
.landing-notice { width: min(480px, calc(100% - 32px)); border: 1px solid var(--circuteca-green); border-radius: 20px; background: var(--circuteca-paper); padding: 28px; color: var(--circuteca-text); }
.landing-notice::backdrop { background: rgb(48 53 42 / 50%); }
.landing-notice.legal-notice { width: min(720px, calc(100% - 32px)); max-height: calc(100dvh - 32px); overflow-y: auto; }
.landing-notice h2 { color: var(--circuteca-green); font-size: 28px; }
.landing-notice p { line-height: 1.6; }
:root .landing-notice .btn.btn-primary { display: flex; margin-inline: auto; }
.mobile-art { display: none; }
@media (min-width: 992px) {
    .hero-scene {
        right: 0;
        width: calc(50% + min(5.3%, calc(var(--landing-content-width) * 0.053)));
    }

    .landing-hero {
        position: static;
        padding-top: 72px;
        padding-bottom: 0;
        min-height: 496px;
        margin-bottom: var(--landing-section-gap);
        grid-template-rows: repeat(3, max-content);
        align-content: start;
        row-gap: 28px;
    }

    .hero-description,
    .hero-install {
        align-self: start;
    }

    .landing-sections { padding-bottom: 40px; }
    .landing-sections > #comparte-tus-libros {
        grid-template-columns: minmax(0, 584px) minmax(0, 600px);
        column-gap: 69px;
    }
}
@media (min-width: 992px) and (max-width: 1200px) {
    .landing-hero { grid-template-columns: minmax(0, 40%) minmax(0, 1fr); }
    .hero-description { font-size: calc(22px - 1pt); }
    :root #app main .landing-hero h1 { font-size: 36px; }
    .hero-phone { width: 150px; height: 306px; top: 70px; }
    .landing-sections > #comparte-tus-libros { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); column-gap: 30px; }
    .reading-demo { padding-inline: 14px; }
    .reading-badges { flex-wrap: wrap; justify-content: center; }
    .gift-steps { gap: 55px; margin-inline: 0; }
    .step-arrow { left: calc(100% + 2px); }
}
@media (max-width: 991px) {
    .desktop-art { display: none; }
    .mobile-art { display: block; }
    .about-page { --landing-section-gap: 64px; --landing-gutter: 20px; }
    .landing-hero { min-height: 0; margin-bottom: var(--landing-section-gap); padding: 0; display: grid; grid-template-columns: minmax(0, 1fr); grid-template-rows: 440px auto auto; row-gap: 26px; }
    .hero-scene { top: 0; width: 100%; height: 440px; overflow: hidden; }
    :root #app main .landing-hero h1 { margin-top: 30px !important; }
    .hero-photo { position: absolute; left: 0; top: -13.1%; width: 165.54%; max-width: none; height: 113.1%; }
    .hero-scene::after { background: linear-gradient(180deg, transparent 75.03%, var(--circuteca-paper) 97.365%); }
    .hero-phone { left: 13.35%; top: 214px; width: 96px; height: 197px; }
    :root #app main .landing-hero h1 { grid-row: 1; align-self: start; margin: 30px 0 0 var(--landing-gutter); max-width: min(304px, calc(100% - 2 * var(--landing-gutter))); font-size: 40px; line-height: 58px; }
    .hero-description { grid-row: 2; max-width: none; width: calc(100% - 2 * var(--landing-gutter)); justify-self: center; font-size: calc(20px - 1pt); line-height: 1.36; }
    .hero-install { grid-row: 3; margin-top: 8px; padding-inline: 20px; }
    .landing-sections { padding: 0 var(--landing-gutter) 76px; }
    .landing-sections > :first-child { margin: 0; }
    .library-mobile-overlay { display: block; position: absolute; inset: 14% auto auto 11%; width: 78%; height: 73%; object-fit: cover; border-radius: 10px; }
    .library-demo { width: calc(100% - 46px); height: 185px; min-height: 185px; max-width: 330px; margin: -8px auto 0; padding: 10px 16px; gap: 6px; border-radius: 10px; }
    .demo-search-link { font-size: 14px; line-height: 19px; }
    .demo-search-input { height: 28px; }
    .demo-search-input img { width: 20px; height: 19px; }
    .demo-or { font-size: 12px; line-height: 16px; }
    :root .about-page .library-demo .btn { min-height: 24px; padding: 2px 8px; font-size: 12px; line-height: 18px; }
    .reading-demo { min-height: 282px; padding: 52px 32px 20px; margin: 0; }
    .reading-badges { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 35px; row-gap: 44px; align-items: center; }
    .reading-badges .demo-rating { justify-self: start; }
    .demo-badge { min-width: 0; width: 120px; max-width: 100%; }
    .demo-wishlist { font-size: 30px; gap: 12px; margin-top: 20px; white-space: nowrap; }
    .demo-wishlist > img { flex: 0 0 auto; }
    .loan-demo { margin-top: -8px; }
    .landing-gifts h2, .landing-subscription h2 { font-size: 30px; line-height: 1.34; text-align: center; margin-bottom: 22px; }
    .landing-gifts h2 { padding-inline: 0; }
    .landing-gifts > p, .landing-subscription > p { padding-inline: 0; font-size: calc(20px - 1pt); line-height: 1.36; }
    .gift-steps { margin: 35px 7px 0; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 62px; row-gap: 44px; }
    .gift-steps > li { min-height: 160px; gap: 15px; padding: 10px 10px 16px; font-size: 16px; }
    .step-icon { width: 37px; height: 36px; }
    .step-icon img { max-width: 37px; max-height: 36px; }
    .step-arrow { left: calc(100% + 14px); }
    .gift-steps > li:nth-child(2) .step-arrow { display: none; }
    .circle-book-demo { min-height: 249px; grid-template-columns: 68px minmax(0, 1fr) 79px; grid-template-areas: 'cover title title' 'cover author rating' '. state gift'; gap: 12px 28px; margin: -8px 0 0; padding: 16px 18px 18px; }
    .demo-book-cover { align-self: start; }
    .demo-book-cover img { width: 68px; height: 116px; }
    .demo-book-title { align-self: center; font-size: 20px; }
    .demo-book-author { font-size: 15px; line-height: 1.35; align-self: center; }
    .circle-rating { font-size: 20px; min-height: 38px; gap: 8px; }
    .circle-rating img { width: 27px; height: 26px; }
    .demo-book-state { font-size: 18px; }
    .demo-book-state .demo-badge { width: 126px; min-height: 55px; font-size: 16px; padding: 7px 5px 7px 8px; }
    .demo-book-state img { width: 23px; height: 27px; }
    .circle-gift { justify-self: end; padding: 0; }
    .circle-gift img { width: 49px; height: 63px; }
    .landing-subscription { grid-template-columns: minmax(0, 1fr); grid-template-areas: 'title' 'copy' 'partners' 'button'; row-gap: 28px; }
    .landing-subscription h2 { margin: 0; padding-inline: 0; }
    .subscribe-button { justify-self: center; margin-top: 18px; }
}
@media (max-width: 375px) {
    :root #app main .landing-hero h1 { max-width: min(275px, calc(100% - 2 * var(--landing-gutter))); }
    .reading-demo { padding-inline: 22px; }
    .reading-badges { column-gap: 20px; }
    .demo-wishlist { font-size: 25px; gap: 9px; }
    .circle-book-demo { column-gap: 15px; padding-inline: 14px; }
    .loan-demo { gap: 12px; padding-inline: 12px; }
    .loan-demo time { font-size: 22px; }
    .gift-steps { column-gap: 48px; }
    .step-arrow { left: calc(100% + 7px); }
}
</style>
