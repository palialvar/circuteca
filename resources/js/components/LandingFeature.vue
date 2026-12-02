<script>
export default {
    name: 'LandingFeature',
    props: {
        id: { type: String, required: true },
        title: { type: String, required: true },
        image: { type: String, required: true },
        imageAlt: { type: String, required: true },
        imageSide: { type: String, default: 'right' },
        crop: { type: Boolean, default: false },
    },
};
</script>

<template>
    <section :id="id" class="landing-feature" :class="{ 'image-left': imageSide === 'left', 'reading-feature': crop }" :aria-labelledby="id + '-title'">
        <h2 :id="id + '-title'">{{ title }}</h2>
        <div class="feature-image">
            <img :src="image" :alt="imageAlt" width="1536" height="1024" loading="lazy" decoding="async">
            <slot name="image-overlay" />
        </div>
        <p class="feature-description"><slot name="description" /></p>
        <div class="feature-demo"><slot /></div>
    </section>
</template>

<style scoped>
.landing-feature {
    display: grid;
    grid-template-columns: minmax(0, 527px) minmax(0, 1fr);
    grid-template-areas: 'heading image' 'description image' 'demo image';
    column-gap: 30px;
    row-gap: 16px;
    align-items: start;
}
.landing-feature.image-left {
    grid-template-columns: minmax(0, 605px) minmax(0, 1fr);
    grid-template-areas: 'image heading' 'image description' 'image demo';
    column-gap: 55px;
}
h2 { grid-area: heading; margin: 0; color: var(--circuteca-green); font-size: calc(40px - 2pt); line-height: 1.35; font-weight: 700; }
.feature-description { grid-area: description; font-size: calc(25px - 1pt); font-weight: 600; line-height: 1.36; margin: 0; }
.feature-image { grid-area: image; position: relative; min-width: 0; overflow: hidden; border-radius: 20px; aspect-ratio: 1.5; box-shadow: 4px 4px 4px rgb(0 0 0 / 25%); }
.feature-image > img { display: block; width: 100%; height: 100%; object-fit: cover; }
.feature-demo { grid-area: demo; min-width: 0; align-self: end; }
.reading-feature .feature-image { aspect-ratio: 605 / 300; }
.reading-feature .feature-image > img { position: absolute; width: 163.58%; height: 219.74%; max-width: none; left: 0; top: -69.31%; }
@media (min-width: 992px) and (max-width: 1200px) {
    .landing-feature, .landing-feature.image-left { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); column-gap: 30px; }
    h2 { font-size: calc(32px - 2pt); }
    .feature-description { font-size: calc(22px - 1pt); }
}
@media (max-width: 991px) {
    .landing-feature, .landing-feature.image-left { grid-template-columns: minmax(0, 1fr); grid-template-areas: 'heading' 'image' 'description' 'demo'; row-gap: 36px; }
    h2 { font-size: 30px; line-height: 1.34; text-align: center; }
    .feature-image { width: 100%; justify-self: center; border-radius: 10px; }
    .feature-description { font-size: calc(20px - 1pt); line-height: 1.36; padding-inline: 0; }
    .feature-demo { width: 100%; }
}
</style>
