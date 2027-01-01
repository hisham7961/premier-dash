<script setup>
/*
 * Rules about prices, each a sentence with its number first: what may not be undercut or how far a price may differ, of which article and where,
 * why, and by whom. One that holds has no word for it, which is said once under them.
 */
import { computed } from 'vue';
import ListNotes from '../../legal/ListNotes.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import ViewFigure from '../ViewFigure.vue';
import { asWritten, calledBy, directionOf, inOneLine } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ rules: { type: Array, required: true }, mayEnd: Boolean });
defineEmits(['end']);
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.commerce.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const day = (value) => formatDate(value, locale.value);
const line = (parts) => inOneLine(parts.filter(Boolean), locale.value);
const rows = computed(() => props.rules.map((one) => ({
    key: one.id, one, name: one.article?.name ?? word('everyArticle'), state: say(one.state.title), tone: one.state.value === 'proposed' ? 'warning' : 'neutral',
    where: line([one.store?.name ?? word('everyStore'), say(one.reason.title), one.until ? word('untilDay', { day: day(one.until) }) : null]),
    who: line([word('proposedBy', { name: asWritten(one.proposed_by), day: day(one.proposed_at) }), one.decided_by ? word('decidedBy', { name: asWritten(one.decided_by), day: day(one.decided_at) }) : null, one.version > 1 ? word('version', { n: one.version }) : null]),
})));
const isMixed = computed(() => props.rules.some((one) => one.state.value === 'holds') && props.rules.some((one) => one.state.value !== 'holds'));
</script>

<template>
  <ul class="rules">
    <li v-for="row in rows" :key="row.key">
      <p class="rules__figure"><template v-if="row.one.amount"><span>{{ word('notBelow') }}</span><b><ViewFigure :metric="row.one.amount" /></b></template><template v-else><span>{{ say(row.one.kind.title) }}</span><b>{{ word('upTo', { percent: row.one.percent }) }}</b></template></p>
      <div class="rules__of">
        <h3><bdi :dir="directionOf(row.name, locale)">{{ row.name }}</bdi></h3>
        <p>{{ row.where }}</p>
        <StatusChip v-if="row.one.state.value !== 'holds'" class="rules__state" :tone="row.tone" :label="row.state" /><span v-else class="sr-only">{{ row.state }}</span>
      </div>
      <div class="rules__why"><p class="rules__quote"><bdi>{{ row.one.why }}</bdi></p><p>{{ row.who }}</p></div>
      <UiButton v-if="mayEnd && row.one.state.value === 'holds'" class="rules__end" size="sm" variant="secondary" :aria-label="calledBy(word('end'), row.name)" @click="$emit('end', row.one)">{{ word('end') }}</UiButton>
    </li>
  </ul>
  <ListNotes v-if="isMixed" :notes="[word('holdsUnsaid')]" />
</template>

<style scoped>
.rules { display: grid; grid-template-columns: minmax(150px, auto) minmax(0, 1fr) minmax(0, 1.5fr) auto; gap: var(--space-5) var(--space-6); margin: 0; padding: var(--space-4) var(--space-5); list-style: none; }
.rules li { display: grid; grid-column: 1 / -1; grid-template-columns: subgrid; align-items: start; }
.rules p, .rules h3 { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.rules p { color: var(--text-2); }
.rules h3 { font-size: var(--type-2); font-weight: var(--weight-name); }
.rules__figure > * { display: block; }
.rules__figure b { font-size: var(--type-3); font-weight: var(--weight-figure); color: var(--text); }
.rules .rules__quote { color: var(--text); font-size: var(--type-2); }
.rules__state { margin-block-start: var(--space-1); }
.rules__end { grid-column: 4; }
@media (max-width: 900px) {
  .rules { grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-6) var(--space-3); padding-inline: var(--space-4); }
  .rules li { row-gap: var(--space-2); }
  .rules__of, .rules__why { grid-column: 1 / -1; }
  .rules__figure { grid-column: 1; } .rules__end { grid-row: 1; grid-column: 2; }
}
</style>
