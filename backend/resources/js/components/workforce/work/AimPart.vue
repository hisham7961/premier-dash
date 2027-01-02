<script setup>
/* What was asked: the aim as it stands now, who asked and who answers for it, and the aims it had before. The purpose and what is expected stand with what came of it (`ResultNow`). */
import { computed } from 'vue';
import FactList from '../../legal/FactList.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { clockOf } from '../../../lib/workforce/ops.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ order: { type: Object, required: true }, /** What was asked stands nowhere else on the page. */ whole: { type: Boolean, default: false } });

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.work.aim.${key}`, values);
const day = (on) => (on ? formatDate(on, locale.value) : null);
const spanOf = (period) => {
    const [from, to] = [day(period?.from), day(period?.to)];
    if (from && to) return word('from', { from, to });

    return from ? word('since', { from }) : to ? word('upTo', { to }) : null;
};
const person = (key) => {
    const who = props.order[key];

    return who ? { key, label: word(key), value: inLocale(who, 'name', locale.value), to: who.to } : { key, label: word(key), value: null };
};

const facts = computed(() => {
    const it = props.order;

    return [
        ...(props.whole ? [{ key: 'purpose', label: word('purpose'), value: it.purpose }, { key: 'result', label: word('result'), value: it.expects?.result }] : []),
        { key: 'question', label: word('question'), value: it.input?.question }, { key: 'instructions', label: word('instructions'), value: it.input?.instructions },
        { key: 'detail', label: word('detail'), value: it.detail }, { key: 'period', label: word('period'), value: spanOf(it.input?.period), sentence: true },
        { key: 'due', label: word('due'), value: it.due ? word('dueZone', { day: day(it.due), clock: clockOf(it.due_zone, locale.value) }) : null, sentence: true },
        person('asked_by'), ...(it.on_behalf_of?.id !== it.asked_by?.id ? [person('on_behalf_of')] : []), person('responsible'), person('reviewer'),
        { key: 'department', label: word('department'), value: inLocale(it.department, 'name', locale.value) },
        { key: 'kind', label: word('kind'), value: t(`workforce.work.kind.${it.kind}`, {}, '') || null, sentence: true },
        { key: 'priority', label: word('priority'), value: t(`workforce.work.priority.${it.priority}`), sentence: true }, { key: 'risk', label: word('risk'), value: t(`workforce.work.risk.${it.risk}`), sentence: true },
        { key: 'expected_outcome', label: word('expected_outcome'), value: it.expected_outcome }, { key: 'look_on', label: word('look_on'), value: day(it.look_on), sentence: true },
        { key: 'given', label: word('given'), value: formatDateTime(it.at, locale.value), sentence: true },
    ];
});
const former = computed(() => props.order.aims.filter(({ number }) => number !== props.order.plan_version).reverse());
</script>

<template>
  <FactList :facts="facts" />
  <FoldedPart v-if="former.length > 0" :label="isolateFigures(tn('workforce.work.order.stoodHere', former.length))">
    <ul class="former">
      <li v-for="one in former" :key="one.number">
        <p class="former__when">{{ isolateFigures(word('number', { n: one.number, when: formatDateTime(one.at, locale) })) }}</p>
        <p dir="auto">{{ one.purpose }}</p>
        <p v-if="one.why" class="former__when"><bdi>{{ word('why') }}: {{ one.why }}</bdi></p>
      </li>
    </ul>
  </FoldedPart>
</template>

<style scoped>
.former { list-style: none; margin: 0; padding: 0; }
.former li + li { margin-block-start: var(--space-3); padding-block-start: var(--space-3); }
.former p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.former .former__when { font-size: var(--type-1); color: var(--text-muted); }
</style>
