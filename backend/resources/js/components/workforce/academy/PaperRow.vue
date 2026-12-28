<script setup>
/* One paper of the office: what it is, whom it is for, from when until when it is used, and what in it tried to give orders. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import StateMark from '../shared/StateMark.vue';
import { forWhom, markOf } from '../../../lib/workforce/academy.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ paper: { type: Object, required: true } });

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.academy.papers.${key}`, values);
const day = (value) => formatDate(value, locale.value);
const about = computed(() => {
    const { kind, version, for: its, effective_from: from, until } = props.paper;

    return [
        kind[locale.value], t('workforce.academy.version', { n: version }), forWhom(its, locale.value) ?? t('workforce.academy.everybody'),
        from ? `${word('from')} ${day(from)}` : null, until ? `${word('until')} ${day(until)}` : null,
    ].filter(Boolean);
});
</script>

<template>
  <li class="paper">
    <div>
      <p class="paper__name"><OpenableName :to="`/workforce/academy/materials/${paper.id}`"><bdi>{{ paper.title }}</bdi></OpenableName></p>
      <p class="paper__about"><span v-for="one in about" :key="one">{{ isolateFigures(one) }}</span></p>
      <p v-if="paper.attempts_to_give_orders > 0" class="paper__about">{{ isolateFigures(tn('workforce.academy.papers.orders', paper.attempts_to_give_orders)) }}</p>
    </div>
    <StateMark :told="markOf('state', paper.standing)" />
  </li>
</template>

<style scoped>
.paper { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: var(--space-2) var(--space-4); padding: var(--space-3) var(--space-4); border-block-end: 1px solid var(--border); }
.paper:last-child { border-block-end: 0; }
.paper > div { flex: 1 1 18rem; min-width: 0; }
.paper p { margin: 0; line-height: var(--leading-body); }
.paper__name { font-size: var(--type-2); font-weight: 500; overflow-wrap: anywhere; }
.paper__about { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-1); color: var(--text-muted); }
@media (max-width: 640px) { .paper { padding-inline: 0; } }
</style>
