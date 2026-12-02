<script>
import InstallApp from '../components/InstallApp.vue';
import LandingFeature from '../components/LandingFeature.vue';
import LandingFooter from '../components/LandingFooter.vue';

export default {
    name: 'AboutPage',
    components: { InstallApp, LandingFeature, LandingFooter },

    data() {
        return {
            firstPartner: 0,
            partners: [
                { name: 'Futurock Ediciones', image: '/landing/futurock.png' },
                { name: 'El Gato y la Caja', image: '/landing/gato-y-la-caja.png' },
            ],
            giftSteps: [
                { text: 'Buscá o agregá ese libro a tu biblioteca.', image: '/landing/library.png' },
                { text: 'Hacé clic en el regalo para activarlo.', image: '/regalo-unmarked.png' },
                { text: 'El libro queda marcado para regalar.', image: '/landing/gift.png' },
                { text: 'Pasa a estar disponible para el Catálogo Circular.', image: '/landing/search.png' },
            ],
            noticeTitle: 'Próximamente',
            noticeMessage: '',
            previousTitle: '',
        };
    },

    computed: {
        visiblePartners() {
            return this.partners.map((_, index) => this.partners[(this.firstPartner + index) % this.partners.length]);
        },
    },

    mounted() {
        this.previousTitle = document.title;
        document.title = 'Conocé Circuteca';
    },

    beforeUnmount() {
        document.title = this.previousTitle || 'Circuteca';
    },

    methods: {
        movePartners(direction) {
            this.firstPartner = (this.firstPartner + direction + this.partners.length) % this.partners.length;
        },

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
                    <RouterLink :to="{ name: 'library' }" class="demo-search-link" aria-label="Ir a Tu Biblioteca para buscar un libro">
                        <span>Buscar un libro por título o ISBN</span>
                        <span class="demo-search-input"><img src="/landing/search.png" alt="" width="26" height="25" loading="lazy"></span>
                    </RouterLink>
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
                    <RouterLink :to="{ name: 'wishlist' }" class="demo-wishlist">Tu Wishlist <img src="/landing/borrowed.png" alt="" width="41" height="48" loading="lazy"><img src="/landing/gift.png" alt="" width="37" height="48" loading="lazy"></RouterLink>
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
                <div class="partner-carousel" aria-label="Editoriales del diseño, beneficios próximamente">
                    <button type="button" class="partner-arrow previous" aria-label="Mostrar editorial anterior" @click="movePartners(-1)"><img class="desktop-art" src="/landing/carousel-previous.svg" alt=""><img class="mobile-art" src="/landing/carousel-previous-mobile.svg" alt=""></button>
                    <div class="partner-cards" aria-live="polite">
                        <article v-for="partner in visiblePartners" :key="partner.name" class="partner-card"><img :src="partner.image" alt="" loading="lazy"><h3>{{ partner.name }}</h3></article>
                    </div>
                    <button type="button" class="partner-arrow next" aria-label="Mostrar editorial siguiente" @click="movePartners(1)"><img class="desktop-art" src="/landing/carousel-next.svg" alt=""><img class="mobile-art" src="/landing/carousel-next-mobile.svg" alt=""></button>
                </div>
                <button type="button" class="btn btn-primary landing-cta subscribe-button" @click="showSubscriptionNotice"><span class="button-label">Suscribite</span></button>
            </section>
        </div>

        <LandingFooter @legal="showLegalNotice" />

        <dialog ref="notice" class="landing-notice" aria-labelledby="landing-notice-title" aria-describedby="landing-notice-message" @click="$event.target === $event.currentTarget && closeNotice()">
            <h2 id="landing-notice-title">{{ noticeTitle }}</h2>
            <p id="landing-notice-message">{{ noticeMessage }}</p>
            <button type="button" class="btn btn-primary" @click="closeNotice"><span class="button-label">Entendido</span></button>
        </dialog>
    </div>
</template>

<style scoped>
.about-page { --landing-section-gap: 90px; --landing-gutter: 56px; --landing-content-width: 1440px; --landing-shadow: 4px 4px 4px rgb(0 0 0 / 25%); width: 100%; color: var(--circuteca-text); }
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
.landing-sections { display: grid; gap: var(--landing-section-gap); padding: 0 var(--landing-gutter) 95px; }
.library-demo { max-width: 437px; min-height: 215px; margin: 16px auto 0; padding: 15px 35px 18px; display: flex; flex-direction: column; align-items: center; gap: 10px; box-shadow: var(--landing-shadow); }
.demo-panel { background: var(--circuteca-surface); border-radius: 20px; }
.demo-search-link { display: grid; gap: 10px; width: 100%; max-width: 342px; font-size: 18px; color: var(--circuteca-text); text-decoration: none; text-align: center; }
.demo-search-input { display: flex; height: 38px; width: 100%; align-items: center; justify-content: flex-end; padding-right: 9px; border: 1px solid var(--circuteca-green); border-radius: 10px; background: var(--circuteca-paper); }
.demo-or { font-size: 20px; }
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
.partner-carousel { grid-area: partners; position: relative; display: flex; align-items: center; padding-inline: 45px; }
.partner-cards { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 46px; width: 100%; }
.partner-card { display: flex; flex-direction: column; align-items: center; justify-content: space-between; gap: 18px; min-height: 282px; padding: 22px 20px 18px; background: var(--circuteca-surface); border-radius: 20px; }
.partner-card > img { width: 100%; max-width: 130px; height: 120px; object-fit: contain; }
.partner-card h3 { font-size: 25px; line-height: 1.1; text-align: center; font-weight: 700; color: var(--circuteca-green); max-width: 140px; margin: 0; }
.partner-arrow { position: absolute; padding: 0; border: 0; background: transparent; z-index: 1; }
.partner-arrow.previous { left: -6px; }
.partner-arrow.next { right: -6px; }
.subscribe-button { grid-area: button; justify-self: center; align-self: start; }
.landing-notice { width: min(480px, calc(100% - 32px)); border: 1px solid var(--circuteca-green); border-radius: 20px; background: var(--circuteca-paper); padding: 28px; color: var(--circuteca-text); }
.landing-notice::backdrop { background: rgb(48 53 42 / 50%); }
.landing-notice h2 { color: var(--circuteca-green); font-size: 28px; }
.landing-notice p { line-height: 1.6; }
:root .landing-notice .btn.btn-primary { display: flex; margin-inline: auto; }
.mobile-art { display: none; }
@media (min-width: 992px) {
    .hero-scene {
        right: min(0px, calc((var(--landing-content-width) - 100vw) / 2));
        width: calc(55.3% + max(0px, (100vw - var(--landing-content-width)) / 2));
    }

    .landing-hero {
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
    .partner-cards { gap: 20px; }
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
    .library-demo { width: calc(100% - 46px); min-height: 185px; max-width: 330px; margin: -8px auto 0; padding: 10px 28px 20px; gap: 8px; border-radius: 10px; }
    .demo-search-link { font-size: 14px; gap: 5px; }
    .demo-search-input { height: 30px; }
    .demo-search-input img { width: 20px; height: 19px; }
    .demo-or { font-size: 16px; }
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
    .partner-carousel { width: 100%; max-width: 360px; justify-self: center; padding-inline: 28px; margin-top: 8px; }
    .partner-cards { gap: 26px; }
    .partner-card { min-height: 160px; padding: 14px 10px 10px; gap: 12px; }
    .partner-card > img { max-width: 80px; height: 80px; }
    .partner-card h3 { max-width: 82px; font-size: 16px; }
    .partner-arrow.previous { left: 0; }
    .partner-arrow.next { right: 0; }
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
