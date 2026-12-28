<script setup>
/*
 * One figure: what it is, then how much, then what it does not cover.
 *
 * The name comes first, as it does on the handset and in every other figure on this client. It
 * used to follow the figure, which read well for an amount and badly for a missing one: a reader
 * met three lines about an exchange rate before learning which figure they were about.
 */
import { computed } from 'vue';
import NoteLine from './ui/NoteLine.vue';
import ChangeBadge from './ChangeBadge.vue';
import FigureText from './ui/FigureText.vue';
import { isolateFigures } from './figureText.js';
import { basisText, isAvailable, isEstimate, unavailableText } from '../lib/metric.js';
import { basisSaidAbove, figuresAreSupposed } from '../composables/useEstimates.js';
import { useOpenable } from '../composables/useOpenable.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    label: { type: String, required: true },
    metric: { type: Object, default: null },
    percent: { type: Object, default: null },
    /** The same movement in points, for a figure that is itself a percentage. */
    points: { type: Object, default: null },
    /** 'up' | 'down' | 'flat', where the payload states it beside the percentage. */
    direction: { type: String, default: null },
    /**
     * Whether the movement is good news, as the server read it off the metric registry.
     *
     * Untyped deliberately: Vue casts an absent `Boolean` prop to `false`, and `false` here means
     * "bad news", not "not stated". Prefer this over `inverted`, which is a second register.
     */
    favourable: { default: null },
    /** money | count | percent | quantity */
    kind: { type: String, default: 'money' },
    inverted: { type: Boolean, default: false },
    compact: { type: Boolean, default: false },
    /** One short line under the figure, for what it does not cover. */
    note: { type: String, default: null },
    to: { type: [String, Object], default: null },
});

const { t, locale } = useI18n();
/** The figure is theirs. The page behind it may not be, and then this is a tile and no link. */
const opens = useOpenable();
const way = computed(() => opens(props.to));

const available = computed(() => isAvailable(props.metric));
const reason = computed(() => unavailableText(props.metric, t, locale.value));

/* What an estimate rests on, in the tile and not only behind its mark, which a finger cannot hover over. */
const saidAlready = figuresAreSupposed();
const above = basisSaidAbove();
const basis = computed(() => {
    const said = !saidAlready && isEstimate(props.metric) && props.metric.basis ? basisText(props.metric, t, locale.value) : null;

    return said === above.value ? null : said;
});
</script>

<template>
    <div class="tile" :class="{ 'tile--link': way }">
        <p class="tile__label"><router-link v-if="way" :to="way">{{ label }}</router-link><template v-else>{{ label }}</template></p>

        <p v-if="available" class="t-metric tile__value">
            <FigureText :metric="metric" :kind="kind" :compact="compact" />
        </p>
        <p v-else class="tile__unavailable">{{ isolateFigures(reason) }}</p>

        <ChangeBadge
            v-if="percent || points"
            :percent="percent"
            :points="points"
            :direction="direction"
            :favourable="favourable"
            :inverted="inverted"
        />
        <NoteLine v-if="basis || note" class="tile__note" :notes="[basis, note]" />
    </div>
</template>

<style scoped>
.tile {
    display: flex;
    flex-direction: column;
    gap: var(--space-2);
    min-width: 0;
    padding: var(--space-4) var(--space-5);
    background: var(--tile);
    /* Square within a grid, which has the corners of them all. */
    border-radius: var(--corner-of-one, var(--corner-tile));
    text-decoration: none;
    color: inherit;
}
@media (max-width: 640px) { .tile { padding-inline: var(--space-4); } .tile .tile__value { font-size: var(--type-4); font-weight: 400; } }
.tile--link { position: relative; transition: background-color var(--time-quick) var(--spring); }
/* The whole tile opens, and what is asked about it stays its own. */
.tile__label a { color: inherit; text-decoration: none; }
.tile__label a::after { content: ''; position: absolute; inset: 0; }
.tile__label a:focus-visible { outline: none; }
.tile__label a:focus-visible::after { outline: 2px solid var(--signal-ink); outline-offset: -3px; border-radius: var(--corner-inner); }
.tile--link:hover { background: var(--up); }
.tile__label {
    margin: 0;
    font-size: var(--type-1);
    line-height: var(--leading-head);
    color: var(--text-2);
}
.tile__value {
    margin: 0;
    color: var(--text);
}
.tile__unavailable {
    margin: 0;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-3);
}
.tile__note { position: relative; font-size: var(--type-0); color: var(--text-3); }
</style>
