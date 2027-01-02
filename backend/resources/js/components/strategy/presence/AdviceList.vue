<script setup>
/* The advice, by priority. What is supposed to come of each is named as supposed. */
import { computed } from 'vue';
import AdviceField from './AdviceField.vue';
import Gripping from '../../layout/Gripping.vue';
import NeedsYou from '../../layout/NeedsYou.vue';
import PageComing from '../../layout/PageComing.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import PresenceList from './PresenceList.vue';
import RowsByKind from '../RowsByKind.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { RECORD_TONES, calledOf, dayOf, labelOf, priorityWord } from '../../../lib/strategy/presence.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useComing } from '../../../composables/useComing.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const props = defineProps({
    /** `(id) => address` of one of them. */
    to: { type: Function, required: true },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.presence.advice.${key}`, values);
const list = useStrategyList((ask, params) => ask('/presence/advice', params), ['state', 'area', 'asks_the_law', 'place'], { opens: { state: 'all' } });
const isComing = useComing(list.resource);
const any = { value: '', label: t('strategy.presence.any') };
const filters = computed(() => [
    { key: 'state', label: t('strategy.presence.state'), options: [{ value: '', label: word('live') }, ...['proposed', 'taken', 'done', 'dropped', 'past', 'all'].map((value) => ({ value, label: word(value) }))] },
    { key: 'area', label: word('area'), options: [any, ...['site', 'content', 'reputation'].map((value) => ({ value, label: word(`areas.${value}`) }))] },
    { key: 'asks_the_law', label: word('law'), options: [any, { value: '1', label: word('lawOnly') }] },
]);
const EFFORTS = ['small', 'medium', 'large'];
const nameOf = (one) => sentenceOf(one.said, locale.value);
const priorityOf = (n) => priorityWord(n, t, locale.value);
const rowOf = (one) => ({
    key: one.id, name: nameOf(one), to: props.to(one.id), state: labelOf(one.state, locale.value), tone: RECORD_TONES[one.state.value],
    about: [
        sentenceOf(one.supposed_effect, locale.value),
        [labelOf(one.effort, locale.value), formatList(calledOf(one.offers, list.meta.value?.called, locale.value), locale.value) || null, one.asks_the_law ? t('strategy.presence.asksLaw') : null].filter(Boolean).join('. '),
    ],
});
const HUES = ['amber', 'sky'];
/** How much it weighs is said once, at the head of those that weigh as much. */
const kinds = computed(() => [...new Set(list.rows.value.map(({ priority }) => priority))].sort((one, other) => one - other)
    .map((n, at) => ({ key: n, name: priorityOf(n), hue: HUES[at] ?? 'graphite', open: at > 1, rows: list.rows.value.filter(({ priority }) => priority === n).map(rowOf) })));
const marks = computed(() => list.rows.value.map((one) => ({ id: one.id, priority: one.priority, effort: one.effort.value, area: one.area, areaName: word(`areas.${one.area}`), name: nameOf(one), state: one.state.value, stateName: labelOf(one.state, locale.value), to: props.to(one.id) })));
const efforts = computed(() => EFFORTS.map((value) => ({ value, name: t(`strategy.presence.efforts.${value}`) })));
const waiting = computed(() => list.rows.value.filter((one) => one.state.value === 'proposed'));
const next = computed(() => waiting.value.slice(0, 1).map((one) => ({ key: one.id, kind: priorityOf(one.priority), title: word('first'), to: props.to(one.id), said: nameOf(one), one })));
/** That nothing waits and nothing was taken up is said of all the advice, and not of what a filter or one page of it leaves. */
const isAll = computed(() => !list.isNarrowed.value && (list.meta.value?.pages ?? 1) < 2);
const none = (key) => (isAll.value ? word(key) : t('strategy.presence.notAmongThese'));
const taken = computed(() => list.rows.value.filter((one) => one.state.value === 'taken'));
</script>

<template>
  <Gripping v-if="marks.length > 0" form="step" :rows="[220, 150]">
    <template #lead="{ grips }"><Tile rank="lead" :title="word('field')" :wide="12" :grips="grips"><AdviceField :items="marks" :label="word('field')" :efforts="efforts" :priority-of="priorityOf" /></Tile></template>
    <template #beside="{ grips }">
      <NeedsYou :title="word('first')" :items="next" :nothing="none('noneWaits')" :unsure="!isAll" :grips="grips">
        <template #first="{ item }"><OpenableLink class="next" :to="item.to">{{ isolateFigures(item.said) }}</OpenableLink><p class="next__line">{{ isolateFigures([labelOf(item.one.effort, locale), sentenceOf(item.one.supposed_effect, locale)].join('. ')) }}</p></template>
      </NeedsYou>
    </template>
    <Tile :title="word('taken')" :wide="12">
      <ul v-if="taken.length > 0" class="taken"><li v-for="one in taken" :key="one.id"><OpenableLink :to="to(one.id)">{{ isolateFigures(nameOf(one)) }}</OpenableLink><span v-if="one.decided_by">{{ isolateFigures(t('strategy.presence.decidedBy', { state: labelOf(one.state, locale), name: one.decided_by, day: dayOf(one.decided_at, locale) })) }}</span></li></ul>
      <p v-else class="note">{{ none('noneTaken') }}</p>
    </Tile>
  </Gripping>
  <PageComing v-else-if="isComing" state="loading" form="lead" :rows="[441]" />
  <PresenceList :title="word('title')" :list="list" :filters="filters" :none="word('none')" :none-so="t('strategy.presence.findings.noneSo')" :opens-with="word('live')">
    <p v-if="list.filters.value.place" class="note">{{ word('ofOneSite') }} <UiButton size="sm" variant="ghost" @click="list.set({ place: null })">{{ word('ofAll') }}</UiButton></p>
    <RowsByKind pairs :kinds="kinds" />
  </PresenceList>
</template>

<style scoped>
.next { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: inherit; text-decoration: none; }
.next:hover { text-decoration: underline; }
.next__line { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.taken { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-head); }
.taken a { color: var(--text); font-weight: var(--weight-word); text-decoration: none; }
.taken a:hover { text-decoration: underline; }
.taken span { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.note { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
