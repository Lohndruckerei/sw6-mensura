/**
 * Kleines Piktogramm der Lochlage (I8): Platte als Rechteck, Bohrungen als Punkte. Nur Anzeige, aria-hidden;
 * die Lage steht immer auch als Text daneben (DESIGN: nie nur Grafik).
 */
const POINTS = {
    none: [],
    corners: [[6, 6], [34, 6], [6, 22], [34, 22]],
    even: [[6, 6], [15.3, 6], [24.6, 6], [34, 6], [6, 22], [15.3, 22], [24.6, 22], [34, 22]],
    top: [[6, 6], [34, 6]],
    bottom: [[6, 22], [34, 22]],
    contour: [[10, 9], [27, 7], [31, 19], [14, 21]],
};

export default {
    template: `
<svg class="lm-hole-pattern" viewBox="0 0 40 28" width="40" height="28" aria-hidden="true" focusable="false">
    <rect x="1" y="1" width="38" height="26" rx="2" class="lm-hole-pattern__plate" :class="{ 'is--contour': pattern === 'contour' }" />
    <circle v-for="(point, index) in points" :key="index" :cx="point[0]" :cy="point[1]" r="2" class="lm-hole-pattern__hole" />
</svg>`,

    props: {
        pattern: { type: String, required: false, default: null },
    },

    computed: {
        points() {
            return POINTS[this.pattern] ?? [];
        },
    },
};
