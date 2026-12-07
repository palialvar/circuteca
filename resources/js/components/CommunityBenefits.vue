<script>
export default {
    name: 'CommunityBenefits',
    data() {
        return {
            activeIndex: 0,
            benefits: [
                { name: 'Futurock Ediciones', image: '/landing/futurock.png', description: '15% de descuento en diciembre con el código CIRCU15DIC para suscriptores de Circuteca.' },
                { name: 'El Gato y la Caja', image: '/landing/gato-y-la-caja.png', url: 'https://elgatoylacaja.com/', bookTitle: 'El reino: Vida y obra de hongos y humanos' },
            ],
        };
    },
    computed: {
        visibleBenefits() {
            return this.benefits.map((_, index) => this.benefits[(this.activeIndex + index) % this.benefits.length]);
        },
    },
    methods: { move(step) { this.activeIndex = (this.activeIndex + step + this.benefits.length) % this.benefits.length; } },
};
</script>

<template>
    <section aria-labelledby="community-benefits-title" class="benefits">
        <h2 id="community-benefits-title">Beneficios para suscriptores</h2>
        <div class="benefit-carousel" role="region" aria-roledescription="carrusel" aria-label="Ejemplos de beneficios">
            <button type="button" class="carousel-control" aria-label="Beneficio anterior" @click="move(-1)"><img src="/landing/carousel-previous.svg" alt="" width="52" height="52"></button>
            <div class="benefit-grid" aria-live="polite" aria-atomic="true">
            <article v-for="benefit in visibleBenefits" :key="benefit.name" class="benefit-card">
                <img :src="benefit.image" :alt="benefit.name" width="110" height="110">
                <div>
                    <h3>{{ benefit.name }}</h3>
                    <p v-if="benefit.url">Hacé click en este <a :href="benefit.url" target="_blank" rel="noopener noreferrer" class="benefit-link">link</a> para anotarte al sorteo por un ejemplar de «{{ benefit.bookTitle }}».</p>
                    <p v-else>{{ benefit.description }}</p>
                </div>
            </article>
            </div>
            <button type="button" class="carousel-control" aria-label="Beneficio siguiente" @click="move(1)"><img src="/landing/carousel-next.svg" alt="" width="52" height="52"></button>
        </div>
    </section>
</template>

<style scoped>
.benefits { margin-bottom: 36px; }
.benefit-carousel { display: flex; gap: 16px; align-items: center; }
.benefit-grid { flex: 1; min-width: 0; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 24px; }
.carousel-control { flex-shrink: 0; width: 52px; height: 52px; padding: 0; border: 0; border-radius: 50%; background: transparent; }
.carousel-control img { display: block; width: 100%; height: 100%; }
.carousel-control:focus-visible { outline: 3px solid var(--circuteca-green); outline-offset: 4px; }
.benefit-card { flex: 1; min-width: 0; display: flex; flex-direction: column; align-items: flex-start; gap: 20px; padding: 24px; background: #efece4; border-radius: 16px; overflow-wrap: anywhere; }
.benefit-card img { object-fit: contain; flex-shrink: 0; }
.benefit-card h3 { margin: 10px 0; font-size: 24px; color: #4b5f2d; }
.benefit-card p { margin-bottom: 8px; }
.benefit-link { text-decoration: underline; }
@media (max-width: 767px) {
    .benefit-carousel { gap: 8px; }
    .carousel-control { width: 36px; height: 36px; }
    .benefit-grid { grid-template-columns: minmax(0, 1fr); }
    .benefit-card:not(:first-child) { display: none; }
    .benefit-card { flex-direction: column; align-items: flex-start; gap: 12px; padding: 16px; }
}
</style>
