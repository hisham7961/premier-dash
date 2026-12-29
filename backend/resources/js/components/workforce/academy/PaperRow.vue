<script setup>
/* One paper in the list: its name, how far it is on its way into use as three marks, whom it is for, and what in it tried to give orders. */
import { computed } from 'vue';
import UiIcon from '../../UiIcon.vue';
import { forWhom } from '../../../lib/workforce/academy.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ paper: { type: Object, required: true } });

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.academy.papers.${key}`, values);
const day = (value) => formatDate(value, locale.value);
const isOver = computed(() => ['ended', 'ran_out'].includes(props.paper.standing.key));
const steps = computed(() => [true, Boolean(props.paper.read_at), Boolean(props.paper.approved_at)]);
const about = computed(() => {
    const { kind, version, for: its, effective_from: from, until } = props.paper;

    return [
        kind[locale.value], forWhom(its, locale.value) ?? t('workforce.academy.everybody'), version > 1 ? t('workforce.academy.version', { n: version }) : null,
        from ? `${word('from')} ${day(from)}` : null, until ? `${word('until')} ${day(until)}` : null,
    ].filter(Boolean);
});
</script>

<template>
  <span class="row" :class="{ 'row--over': isOver }">
    <span class="row__name" dir="auto">{{ paper.title }}</span>
    <span class="row__at"><span class="row__steps" aria-hidden="true"><i v-for="(done, at) in steps" :key="at" :class="{ done }" /></span>{{ paper.standing[locale] }}</span>
    <span class="row__about">{{ isolateFigures(about.join(t('workforce.academy.list.sep'))) }}</span>
    <span v-if="paper.attempts_to_give_orders > 0" class="row__orders"><UiIcon name="alert" :size="14" />{{ isolateFigures(tn('workforce.academy.papers.orders', paper.attempts_to_give_orders)) }}</span>
  </span>
</template>

<style scoped>
.row { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: start; gap: var(--space-1) var(--space-4); line-height: var(--leading-body); }
.row__name { font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.row__at { display: inline-flex; align-items: center; gap: var(--space-2); font-size: var(--type-1); }
.row__steps { display: inline-flex; gap: var(--space-1); }
.row__steps i { inline-size: 14px; block-size: 9px; border-radius: var(--corner-mark); box-shadow: inset 0 0 0 1.5px var(--rest-lit); }
.row__steps .done { background: var(--teal); box-shadow: none; }
.row--over .row__steps .done { background: var(--rest-lit); }
.row__about { grid-column: 1 / -1; font-size: var(--type-1); color: var(--text-3); }
.row__orders { grid-column: 1 / -1; display: flex; align-items: flex-start; gap: var(--space-1); font-size: var(--type-1); color: var(--critical); }
.row__orders :deep(svg) { flex: none; margin-block-start: var(--space-1); }
</style>
