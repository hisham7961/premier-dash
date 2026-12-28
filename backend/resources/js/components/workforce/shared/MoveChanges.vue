<script setup>
/* What a move would change, each from what it is to what it becomes, and what it takes. The page that asks says when. */
import RefusalNote from '../../legal/RefusalNote.vue';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ changes: [{ what, from, to }], details, open_orders, needs }` of `GET deployments/{d}/moves`. */
    told: { type: Object, required: true },
    /** Whoever takes the work over is named already. */
    handed: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.parts.move.${key}`, values);
const named = (one) => inLocale(one, 'name', locale.value);

function says(what, value) {
    if (value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0)) return word('none');
    if (what === 'state') return t(`workforce.parts.states.deployment.${value}`);
    if (what === 'level' || what === 'next_level') return t(`workforce.parts.level.names.${value}`);
    if (what === 'version') return t('workforce.parts.result.version', { n: formatNumber(value) });
    if (what === 'desk') return inLocale(value, 'label', locale.value) ?? word('aDesk');
    if (Array.isArray(value)) return formatList(value.map(named), locale.value);
    if (typeof value === 'object') return named(value) || word('none');

    return formatDate(value, locale.value);
}

const waits = () => [
    props.told.open_orders > 0 && props.told.needs?.handover && !props.handed ? tn('workforce.parts.move.inHand', props.told.open_orders, { n: formatNumber(props.told.open_orders) }) : null,
    props.told.needs?.approval ? word('approval') : null,
].filter(Boolean);
const stops = () => props.told.details.filter(({ code }) => !(props.handed && code === 'work_is_in_hand')).map((one) => saidIn(one, locale.value));
</script>

<template>
  <div class="move">
    <dl v-if="told.changes.length > 0" class="move__changes">
      <div v-for="one in told.changes" :key="one.what">
        <dt>{{ word(`what.${one.what}`) }}</dt>
        <dd><span class="move__was"><span class="sr-only">{{ word('was') }}{{ ' ' }}</span><bdi>{{ isolateFigures(says(one.what, one.from)) }}</bdi></span> <span class="move__is"><span class="sr-only">{{ word('becomes') }}{{ ' ' }}</span><bdi>{{ isolateFigures(says(one.what, one.to)) }}</bdi></span></dd>
      </div>
    </dl>
    <p v-else class="move__none">{{ word('nothing') }}</p>
    <p v-for="line in waits()" :key="line" class="move__waits">{{ isolateFigures(line) }}</p>
    <p v-if="told.needs?.held === false" class="move__waits">{{ word('notYours') }}</p>
    <RefusalNote :reasons="stops()" />
  </div>
</template>

<style scoped>
.move { display: grid; gap: var(--space-2); }
.move__changes { margin: 0; border: 1px solid var(--border); border-radius: var(--radius-md); }
.move__changes > div { display: grid; grid-template-columns: minmax(110px, 30%) minmax(0, 1fr); gap: var(--space-1) var(--space-3); padding: var(--space-3) var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); }
.move__changes > div + div { border-block-start: 1px solid var(--border); }
.move__changes dt { color: var(--text-muted); }
.move__changes dd { margin: 0; display: grid; gap: 0; overflow-wrap: anywhere; }
.move__was { color: var(--text-muted); text-decoration: line-through; text-decoration-thickness: 1px; }
.move__is { color: var(--text); font-weight: 500; }
.move__none, .move__waits { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.move__waits { color: var(--text); }
@media (max-width: 480px) { .move__changes > div { grid-template-columns: minmax(0, 1fr); } }
</style>
