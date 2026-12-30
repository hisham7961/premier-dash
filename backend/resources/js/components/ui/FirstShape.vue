<script setup>
/*
 * The outline of what a page will show once something is written on it: lines and places, no word and no figure, fading towards the foot of
 * the window. Nine shapes: rows, days along a line, columns, a matrix, cards, a paper, links between two sides, a list with its reading beside it,
 * and the rooms of the office. It tells nothing the sentence over it does not say, so it is hidden from whoever is read to.
 */
import { computed } from 'vue';

const props = defineProps({ shape: { type: String, default: 'rows' } });

const upTo = (n) => Array.from({ length: n }, (_, i) => i);
const bar = (x, y, w, h = 10, r = h / 2) => ({ is: 'rect', x, y, width: w, height: h, rx: r });
const dot = (cx, cy, r) => ({ is: 'circle', cx, cy, r });
const line = (d, soft = false) => ({ is: 'path', d, class: soft ? 'soft' : null });
const NAMES = [210, 280, 170, 240, 200, 260, 180];

const SHAPES = {
    rows: () => upTo(6).flatMap((i) => {
        const y = 14 + i * 62;

        return [dot(18, y + 18, 15), bar(54, y + 5, NAMES[i]), bar(54, y + 24, NAMES[(i + 3) % 7] * 0.6, 6), bar(560 + (i % 2) * 24, y + 7, 92, 22), bar(1130 - (i % 3) * 22, y + 12, 70 + (i % 3) * 22, 12), line(`M0 ${y + 48}H1200`, true)];
    }),
    days: () => [
        line('M0 150H1200'),
        ...upTo(13).map((i) => line(`M${i * 100} 144v12`, true)),
        ...[[70, 64, 16], [210, 100, 9], [330, 38, 22], [520, 92, 12], [690, 56, 18], [860, 104, 8], [980, 48, 14], [1130, 84, 11]].flatMap(([x, y, r], i) => [line(`M${x} ${y + r}V150`), dot(x, y, r), bar(x + r + 10, y - 5, 60 + (i % 3) * 18, 8)]),
        ...upTo(4).flatMap((i) => [bar(0, 196 + i * 48, 76, 24), bar(110, 203 + i * 48, NAMES[i], 10), line(`M0 ${232 + i * 48}H1200`, true)]),
    ],
    columns: () => [
        ...upTo(4).map((i) => line(`M0 ${20 + i * 66}H1200`, true)),
        ...[96, 132, 84, 158, 178, 120, 146, 196, 168, 110, 152, 206].map((h, i) => ({ is: 'path', d: `M${20 + i * 100} 232V${232 - h + 12}a12 12 0 0 1 12 -12h36a12 12 0 0 1 12 12V232` })),
        line('M0 232H1200'),
        ...upTo(12).map((i) => bar(36 + i * 100, 246, 28, 7)),
        ...upTo(2).flatMap((i) => [bar(0, 290 + i * 48, NAMES[i], 10), bar(1100, 290 + i * 48, 100, 10)]),
    ],
    matrix: () => [
        ...upTo(7).map((i) => bar(330 + i * 128, 6, 62 + (i % 2) * 14, 8)),
        ...upTo(6).flatMap((r) => [bar(0, 40 + r * 52, NAMES[r] * 0.95, 10), line(`M0 ${69 + r * 52}H1200`, true), ...upTo(7).map((c) => ((r * 3 + c * 5) % 7 < 2 ? line(`M${352 + c * 128} ${45 + r * 52}h18`) : dot(361 + c * 128, 45 + r * 52, (r + c) % 3 === 0 ? 13 : 9)))]),
    ],
    cards: () => upTo(4).flatMap((i) => {
        const x = i * 306;

        return [bar(x, 6, 282, 206, 20), dot(x + 44, 50, 20), bar(x + 78, 40, 110 + (i % 2) * 40, 10), bar(x + 78, 58, 74, 6), line(`M${x + 24} ${150 - i * 6}C${x + 80} ${120 + i * 14} ${x + 130} ${166 - i * 10} ${x + 180} 128S${x + 240} ${104 + i * 8} ${x + 258} ${98 + i * 10}`), bar(x + 24, 182, 90, 8), bar(x, 234, 282, 206, 20), dot(x + 44, 278, 20), bar(x + 78, 268, 96 + (i % 3) * 30, 10)];
    }),
    paper: () => [
        { is: 'path', d: 'M0 420V28a20 20 0 0 1 20 -20H330l56 56V420M330 8v36a20 20 0 0 0 20 20h36' },
        bar(34, 48, 190, 14), ...upTo(8).map((i) => bar(34, 92 + i * 30, [300, 318, 260, 310, 180, 306, 290, 220][i], 7)),
        line('M452 20V420', true),
        ...upTo(5).flatMap((i) => [dot(452, 30 + i * 66, 9), bar(486, 24 + i * 66, NAMES[i], 11), bar(486, 45 + i * 66, NAMES[(i + 2) % 7] * 1.9, 7), bar(1108, 22 + i * 66, 92, 20)]),
    ],
    links: () => [
        ...[[0, 1], [0, 0], [1, 2], [2, 0], [2, 3], [3, 3], [3, 4], [1, 1]].map(([a, b]) => line(`M214 ${34 + a * 76}C560 ${34 + a * 76} 620 ${28 + b * 62} 964 ${28 + b * 62}`)),
        ...upTo(4).flatMap((i) => [bar(0, 12 + i * 76, 206, 44, 22), dot(24, 34 + i * 76, 10), bar(46, 29 + i * 76, 96 + (i % 2) * 34, 9), dot(214, 34 + i * 76, 5)]),
        ...upTo(5).flatMap((i) => [bar(972, 9 + i * 62, 228, 38, 19), dot(964, 28 + i * 62, 5), bar(996, 24 + i * 62, 90 + (i % 3) * 26, 8)]),
    ],
    reading: () => [
        ...upTo(5).flatMap((i) => [bar(0, 6 + i * 74, 420, 62, 18), dot(32, 37 + i * 74, 12), bar(58, 24 + i * 74, NAMES[i] * 0.9, 10), bar(58, 43 + i * 74, NAMES[(i + 2) % 7] * 0.6, 6)]),
        bar(444, 6, 756, 420, 26), bar(480, 42, 290, 16), bar(480, 74, 180, 8), bar(1064, 40, 100, 30), line('M480 112H1164', true),
        ...upTo(6).map((i) => bar(480, 140 + i * 30, [620, 660, 540, 640, 380, 600][i], 7)),
    ],
    rooms: () => [
        line('M0 14H1200'),
        ...[[0, 260, 480, 740, 1200], [0, 200, 560, 860, 1200], [0, 340, 620, 940, 1200]].flatMap((walls, f) => [
            line(`M0 ${142 + f * 128}H1200`), ...walls.map((x) => line(`M${x} ${14 + f * 128}V${142 + f * 128}`)),
            ...walls.slice(0, -1).flatMap((x, i) => {
                const mid = (x + walls[i + 1]) / 2, y = 142 + f * 128;

                return [line(`M${mid - 56} ${y - 34}h112M${mid - 44} ${y - 34}v34M${mid + 44} ${y - 34}v34`), bar(mid - 20, y - 66, 40, 26, 5), line(`M${mid} ${y - 128}v18m-14 12a14 12 0 0 1 28 0z`)];
            }),
        ]),
    ],
};
const drawn = computed(() => (SHAPES[props.shape] ?? SHAPES.rows)());
/** Time runs one way in both languages; everything else with the reading. */
const turns = computed(() => !['days', 'columns'].includes(props.shape));
</script>

<template>
  <div class="shape" :class="{ 'shape--turns': turns }" aria-hidden="true">
    <svg viewBox="0 0 1202 440" focusable="false"><g transform="translate(1 0)"><component :is="one.is" v-for="(one, i) in drawn" :key="i" v-bind="{ ...one, is: undefined }" /></g></svg>
  </div>
</template>

<style scoped>
.shape { position: relative; min-block-size: 0; overflow: hidden; -webkit-mask-image: linear-gradient(#000 10%, transparent 96%); mask-image: linear-gradient(#000 10%, transparent 96%); }
.shape svg { position: absolute; inset-block-start: 0; inset-inline-start: 0; padding-inline: inherit; box-sizing: border-box; overflow: visible; inline-size: max(100%, 860px); block-size: auto; }
.shape :deep(*) { vector-effect: non-scaling-stroke; }
svg { fill: none; stroke: color-mix(in srgb, var(--text) 30%, transparent); stroke-width: 1.25; stroke-linecap: round; stroke-linejoin: round; }
.soft { stroke: color-mix(in srgb, var(--text) 15%, transparent); }
html[dir='rtl'] .shape--turns svg { transform: scaleX(-1); }
</style>
