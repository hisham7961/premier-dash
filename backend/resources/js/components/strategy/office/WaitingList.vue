<script setup>
/*
 * What waits for this reader over all of the center: what presses most on the signal, where it opens, and the next under
 * it as lines, each with how grave it is and since when. The full number of it is said beneath, and the way to all of it.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import NeedsYou from '../../layout/NeedsYou.vue';
import { formatDate, formatFacts, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ first, count, has_more, parts_that_could_not_say }` */
    waiting: { type: Object, required: true },
    /** From `Gripping`: it stands beside what leads, and the next ones are lines within it. */
    grips: { type: Object, default: null },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.office.waiting.${key}`, values);
const day = (value) => formatDate(value, locale.value);
const rows = computed(() => props.waiting.first.slice(0, 4).map((one, at) => {
    const [title, grave] = [sentenceOf(one.title, locale.value), one.severity ? t(`strategy.parts.severity.${one.severity}`) : null];
    const others = one.is_theirs === false ? word('others') : null;

    return {
        key: `${one.kind}-${one.record_id}`, to: one.link, when: one.due_on ? word('due', { day: day(one.due_on) }) : word('since', { day: day(one.since) }),
        // The first is read whole; of the next how grave it is stands over the matter.
        ...(at === 0 ? { title, note: formatFacts([grave, others], locale.value) } : { kind: formatFacts([grave, others], locale.value) || null, title }),
    };
}));
/** What presses most waits for somebody else: this reader may look, and there is no step of theirs in it. */
const isOthers = computed(() => props.waiting.first[0]?.is_theirs === false);
const couldNot = computed(() => props.waiting.parts_that_could_not_say);
const isCut = computed(() => props.waiting.count > 0 && (props.waiting.has_more || props.waiting.count > rows.value.length));
const none = computed(() => (props.waiting.has_more ? 'onlyMore' : couldNot.value > 0 ? 'noneKnown' : 'none'));
</script>

<template>
  <div class="waits">
    <NeedsYou :title="isOthers ? t('strategy.board.inbox.title') : word('title')" :hue="isOthers ? 'amber' : 'lime'" :items="rows" :nothing="word(none)" :grips="grips" :more="isCut ? { label: word('toAll'), to: '/strategy/decisions' } : null">
      <template v-if="isCut || (grips && rows.length > 1)" #first>
        <ul v-if="grips && rows.length > 1" class="next"><li v-for="one in rows.slice(1)" :key="one.key"><OpenableName :to="one.to">{{ one.title }}</OpenableName><small>{{ [one.kind, one.when].filter(Boolean).join('. ') }}</small></li></ul>
        <p v-if="isCut" class="all"><strong class="num">{{ formatNumber(waiting.count, { locale }) }}<small v-if="waiting.has_more">{{ '+' }}</small></strong><span>{{ t('current.waiting') }}</span></p></template>
    </NeedsYou>
    <p v-if="isCut" class="sr-only">{{ isolateFigures(tn(`strategy.office.waiting.${waiting.has_more ? 'allAndMore' : 'all'}`, waiting.count, { shown: formatNumber(rows.length, { locale }) })) }}</p>
    <p v-if="couldNot > 0" class="note" role="status">{{ isolateFigures(tn('strategy.office.waiting.couldNot', couldNot)) }}</p>
  </div>
</template>

<style scoped>
.waits { display: flex; flex-direction: column; min-width: 0; }
.waits > :first-child { flex: 1 1 auto; }
.next { display: grid; gap: var(--space-2); margin: var(--space-2) 0 var(--space-3); padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-head); }
.next li { padding-block-start: var(--space-2); border-block-start: 1px solid color-mix(in srgb, currentColor 18%, transparent); }
.next :deep(a) { color: inherit; font-weight: var(--weight-name); text-decoration: none; }
.next :deep(a:hover) { text-decoration: underline; }
.next small { display: block; font-size: var(--type-0); }
.all { display: flex; align-items: baseline; gap: var(--space-2); margin: auto 0 0; font-size: var(--type-1); font-weight: var(--weight-name); }
.all strong { font-size: var(--type-7); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.all small { font-size: var(--type-5); }
.note { margin: var(--space-2) 0 0; padding-inline: var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
@media (min-width: 720px) and (max-width: 1099px) { .waits { grid-column: 1 / -1; } }
@media (max-width: 640px) { .note { padding-inline: var(--space-4); } }
</style>
