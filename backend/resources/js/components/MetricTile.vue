<script setup>
/*
 * One figure: what it is, then how much, then what it does not cover.
 *
 * The name comes first, as it does on the handset and in every other figure on this client. It
 * used to follow the figure, which read well for an amount and badly for a missing one: a reader
 * met three lines about an exchange rate before learning which figure they were about.
 */
import { computed } from 'vue';
import EstimateMark from './EstimateMark.vue';
import MoneyText from './MoneyText.vue';
import UiIcon from './UiIcon.vue';
import ChangeBadge from './ChangeBadge.vue';
import { isolateFigures } from './figureText.js';
import { formatNumber } from '../lib/format.js';
import { formatPercent } from '../lib/money.js';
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
    icon: { type: String, default: null },
    accent: { type: String, default: 'brand' },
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

/*
 * The figure as the reader sees it, used as the span's key so the cross-fade replays when —
 * and only when — the number itself has changed. Switching company or moving the date range
 * is exactly when a figure has to be seen to change; a re-render that lands on the same
 * amount is not a change and does not blink.
 */
const figureKey = computed(() => `${props.metric?.value ?? ''}`);

const plainValue = computed(() => {
    if (props.kind === 'percent') {
        return formatPercent(props.metric?.value, { locale: locale.value });
    }
    if (props.kind === 'quantity') {
        return formatNumber(props.metric?.value, { locale: locale.value, decimals: 0 });
    }
    return formatNumber(props.metric?.value, { locale: locale.value });
});
</script>

<template>
    <component :is="way ? 'router-link' : 'div'" :to="way ?? undefined" class="tile" :class="{ 'tile--link': way }">
        <div v-if="icon || percent || points" class="tile__head">
            <span v-if="icon" class="tile__icon" :class="`tile__icon--${accent}`">
                <UiIcon :name="icon" :size="17" />
            </span>
            <ChangeBadge
                v-if="percent || points"
                :percent="percent"
                :points="points"
                :direction="direction"
                :favourable="favourable"
                :inverted="inverted"
            />
        </div>

        <!--
            The label, and nothing beside it. A coloured dot here repeated the accent the icon
            already carries and stood for no state of its own, which is the mark of a generated
            dashboard rather than a read one (premier-ui-excellence §2).
        -->
        <p class="t-body-sm tile__label">{{ label }}</p>

        <p v-if="available" class="t-metric tile__value">
            <!-- Keyed on the figure: a changed amount fades in, and is never counted up to. -->
            <span :key="figureKey" class="figure-swap">
                <MoneyText v-if="kind === 'money'" :metric="metric" :compact="compact" />
                <span v-else class="tile__plain">
                    <span class="num">{{ plainValue }}</span>
                    <EstimateMark :metric="metric" />
                </span>
            </span>
        </p>
        <p v-else class="tile__unavailable t-body-sm">{{ isolateFigures(reason) }}</p>

        <p v-if="basis" class="tile__note">{{ isolateFigures(basis) }}</p>
        <p v-if="note" class="tile__note">{{ isolateFigures(note) }}</p>
    </component>
</template>

<style scoped>
.tile {
    display: flex;
    flex-direction: column;
    gap: var(--space-2);
    padding: var(--space-4);
    background: var(--surface);
    border-radius: var(--radius-lg);
    box-shadow: var(--e1);
    text-decoration: none;
    color: inherit;
    min-height: 118px;
}
.tile--link:hover {
    box-shadow: var(--e2);
    background: var(--up);
}
.tile__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-2);
    min-height: 32px;
}
.tile__note {
    margin: 0;
    font-size: var(--type-0);
    line-height: var(--leading-head);
    color: var(--text-subtle);
}
.tile__icon {
    width: 32px;
    height: 32px;
    border-radius: var(--corner-pill);
    display: grid;
    place-items: center;
    font-size: var(--type-2);
}
.tile__icon--brand { background: var(--brand-50); color: var(--brand-ink); }
.tile__icon--positive { background: var(--positive-tint); color: var(--positive-text); }
.tile__icon--warning { background: var(--warning-tint); color: var(--warning-text); }
.tile__icon--danger { background: var(--danger-tint); color: var(--danger-text); }
.tile__icon--info { background: var(--info-tint); color: var(--info-text); }
.tile__value {
    margin: 0;
    color: var(--text);
}
.tile__plain {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: var(--space-1);
}
.tile__unavailable {
    margin: 0;
    color: var(--text-subtle);
}
.tile__label {
    margin: 0;
    color: var(--text-muted);
}
</style>
