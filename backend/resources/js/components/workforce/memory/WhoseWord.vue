<script setup>
/* Whose word it is, as a way: the record it was taken from, the work and the decision it belongs to, who said it and who let it in. What is not decided yet is a ring. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import { amidLine, asWritten, inLocale, inOneLine } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { wordOf } from '../../../lib/workforce/memory.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ item: { type: Object, required: true }, grips: { type: Object, default: () => ({}) } });
const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.memory.item.${key}`, values);
const moment = (value) => formatDateTime(value, locale.value);

const steps = computed(() => {
    const { source, order_id: order, decision_id: decision, decided } = props.item;
    const isMoved = source?.version && source.version_now && source.version !== source.version_now;

    return [
        source && {
            key: 'source', label: inOneLine([wordOf(t, 'source', source.kind), source.on && `${amidLine(word('sourceOn'))} ${formatDate(source.on, locale.value)}`], locale.value), value: source.title && asWritten(source.title),
            to: source.kind === 'knowledge' ? `/workforce/memory/${source.id}` : source.link, note: isMoved ? word('sourceMoved', { now: asWritten(source.version_now), then: asWritten(source.version) }) : null,
        },
        order && { key: 'order', label: word('order'), value: String(order), to: `/workforce/work/${order}` },
        decision && { key: 'decision', label: word('decision'), value: String(decision), to: `/strategy/decisions/${decision}` },
        { key: 'said', value: word('said', { when: moment(props.item.said_at), name: asWritten(inLocale(props.item.said_by, 'name', locale.value) ?? word('nobody')) }) },
        decided && { key: 'decided', label: word('decided'), value: decided.by_rule ? word('byRule', { when: moment(decided.at) }) : word('decidedBy', { name: asWritten(decided.by?.name ?? word('nobody')), when: moment(decided.at) }), note: decided.note && asWritten(decided.note) },
        props.item.state === 'proposed' && { key: 'open', isOpen: true, value: t('workforce.memory.list.stands.waiting') },
    ].filter(Boolean);
});
</script>

<template>
  <Tile :title="word('source')" :grips="grips">
    <div>
      <ol class="whose">
        <li v-for="one in steps" :key="one.key" :class="{ 'is-open': one.isOpen }">
          <span v-if="one.label" class="whose__label">{{ isolateFigures(one.label) }}</span>
          <OpenableName v-if="one.to" class="whose__value" :to="one.to">{{ isolateFigures(one.value ?? word('openSource')) }}</OpenableName>
          <span v-else-if="one.value" class="whose__value">{{ isolateFigures(one.value) }}</span>
          <span v-if="one.note" class="whose__note">{{ isolateFigures(one.note) }}</span>
        </li>
      </ol>
      <p v-if="!item.source" class="whose__none">{{ item.withheld ? t(`workforce.memory.withheld.${item.withheld}`) : word('noSource') }}</p>
    </div>
  </Tile>
</template>

<style scoped>
.whose { margin: 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-body); }
.whose li { position: relative; display: grid; padding-inline-start: var(--space-6); padding-block-end: var(--space-4); }
.whose li:last-child { padding-block-end: 0; }
.whose li::before { content: ''; position: absolute; inset-block-start: 6px; inset-inline-start: 0; inline-size: 12px; block-size: 12px; box-sizing: border-box; border-radius: var(--corner-pill); background: var(--text); }
.whose li:not(:last-child)::after { content: ''; position: absolute; inset-block: 20px -4px; inset-inline-start: 5px; inline-size: 2px; background: var(--line); }
.whose li.is-open::before { border: 2px solid var(--text); background: none; }
.whose__label, .whose__note, .whose__none { font-size: var(--type-1); color: var(--text-2); }
.whose__value { font-weight: var(--weight-name); overflow-wrap: anywhere; }
.whose__note { font-size: var(--type-1); color: var(--amber-ink); }
.whose__none { margin: var(--space-4) 0 0; line-height: var(--leading-body); }
</style>
