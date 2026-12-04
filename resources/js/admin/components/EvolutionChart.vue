<script>
export default {
    name: 'EvolutionChart',
    props: {
        title: { type: String, required: true },
        description: { type: String, required: true },
        points: { type: Array, required: true },
        series: { type: Array, required: true },
        interval: { type: String, default: 'day' },
        lines: { type: Boolean, default: false },
    },
    computed: {
        maximumValue() {
            const peak = Math.max(1, ...this.points.flatMap(point => this.series.map(series => point[series.key])));
            return Math.ceil(peak / 2) * 2;
        },
        hasActivity() {
            return this.points.some(point => this.series.some(series => point[series.key] > 0));
        },
        chartSeries() {
            return this.series.map(series => ({ ...series,
                total: this.points.reduce((sum, point) => sum + point[series.key], 0),
                coordinates: this.points.map((point, index) => `${this.x(index)},${this.y(point[series.key])}`).join(' '),
            }));
        },
        axisLabels() {
            const indexes = [...new Set([0, Math.floor((this.points.length - 1) / 2), this.points.length - 1])];
            return indexes.filter(index => index >= 0).map(index => ({ index, text: this.dateLabel(this.points[index].date) }));
        },
    },
    methods: {
        x(index) { return 48 + (index + 0.5) * (620 / Math.max(1, this.points.length)); },
        y(value) { return 212 - (value / this.maximumValue) * 164; },
        dateLabel(date) {
            return new Intl.DateTimeFormat('es-AR', this.interval === 'month'
                ? { month: 'short' } : { day: 'numeric', month: 'short' }).format(new Date(date + 'T12:00:00'));
        },
    },
};
</script>

<template>
    <section class="evolution-chart">
        <h2>{{ title }}</h2>
        <p class="chart-description">{{ description }}</p>
        <ul class="chart-legend" aria-label="Totales del período">
            <li v-for="seriesItem in chartSeries" :key="seriesItem.key">
                <span class="legend-dot" :style="{ backgroundColor: seriesItem.color }" aria-hidden="true"></span>
                {{ seriesItem.label }}: <strong>{{ seriesItem.total }}</strong>
            </li>
        </ul>
        <p v-if="!hasActivity" class="chart-empty">No hay actividad registrada en este período.</p>
        <svg v-else viewBox="0 0 700 258" role="img" :aria-label="title + '. Consultá los valores exactos en Ver datos.'">
            <g v-for="step in [0, 1, 2]" :key="step">
                <line x1="48" x2="668" :y1="y(maximumValue * step / 2)" :y2="y(maximumValue * step / 2)" class="chart-grid-line" />
                <text x="36" :y="y(maximumValue * step / 2) + 4" text-anchor="end">{{ Number((maximumValue * step / 2).toFixed(1)) }}</text>
            </g>
            <g v-for="seriesItem in chartSeries" :key="seriesItem.key">
                <polyline v-if="lines" :points="seriesItem.coordinates" fill="none" :stroke="seriesItem.color" stroke-width="3" stroke-linejoin="round" />
                <template v-for="(point, index) in points" :key="point.date">
                    <circle v-if="lines" :cx="x(index)" :cy="y(point[seriesItem.key])" r="4" :fill="seriesItem.color">
                        <title>{{ dateLabel(point.date) }} · {{ seriesItem.label }}: {{ point[seriesItem.key] }}</title>
                    </circle>
                    <rect v-else :x="x(index) - Math.min(28, 400 / points.length) / 2" :y="y(point[seriesItem.key])"
                        :width="Math.min(28, 400 / points.length)" :height="212 - y(point[seriesItem.key])" rx="3" :fill="seriesItem.color">
                        <title>{{ dateLabel(point.date) }}: {{ point[seriesItem.key] }}</title>
                    </rect>
                </template>
            </g>
            <text v-for="label in axisLabels" :key="label.index" :x="x(label.index)" y="241" text-anchor="middle">{{ label.text }}</text>
        </svg>
        <details class="chart-data">
            <summary>Ver datos</summary>
            <div class="chart-table-scroll">
                <table>
                    <caption>{{ title }}: valores por intervalo</caption>
                    <thead><tr><th scope="col">Desde</th><th v-for="seriesItem in series" :key="seriesItem.key" scope="col">{{ seriesItem.label }}</th></tr></thead>
                    <tbody><tr v-for="point in points" :key="point.date"><th scope="row">{{ dateLabel(point.date) }}</th><td v-for="seriesItem in series" :key="seriesItem.key">{{ point[seriesItem.key] }}</td></tr></tbody>
                </table>
            </div>
        </details>
    </section>
</template>

<style scoped>
.evolution-chart { min-width: 0; padding: 24px; background: var(--circuteca-surface); border: 1px solid #D8D3C9; border-radius: 14px; }
h2 { font-size: 22px; font-weight: 700; margin: 0 0 8px; }
.chart-description { font-size: 15px; margin-bottom: 16px; }
.chart-legend { display: flex; flex-wrap: wrap; gap: 10px 20px; list-style: none; padding: 0; font-size: 14px; }
.chart-legend li { display: flex; align-items: center; gap: 6px; }
.legend-dot { width: 10px; height: 10px; border-radius: 50%; }
svg { display: block; width: 100%; height: auto; }
svg text { fill: var(--circuteca-text); font-size: 14px; }
.chart-grid-line { stroke: #D8D3C9; stroke-dasharray: 4 4; }
.chart-empty { padding: 40px 0; margin: 0; }
summary { cursor: pointer; color: var(--circuteca-green); font-weight: 600; }
.chart-table-scroll { max-height: 260px; overflow: auto; margin-top: 12px; }
table { width: 100%; font-size: 14px; }
th, td { padding: 8px; border-bottom: 1px solid #D8D3C9; text-align: left; }
@media (max-width: 575px) { .evolution-chart { padding: 16px; } }
</style>
