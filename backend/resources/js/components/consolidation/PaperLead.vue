<script setup>
/*
 * How a paper of a group stands, in its first window: whether it counts, and the way it goes to count: written by one person, put up, and
 * decided by another. Beside it is the one block of the signal while there is something for this reader to do or to put right first, with what
 * follows from it by the button; a paper that needs nobody has the day it counts from there instead.
 */
import { computed } from 'vue';
import GroupReasons from './GroupReasons.vue';
import Tile from '../layout/Tile.vue';
import TileGrid from '../layout/TileGrid.vue';
import UiIcon from '../UiIcon.vue';
import UiButton from '../UiButton.vue';
import Way from '../records/Way.vue';
import FigureText from '../ui/FigureText.vue';
import { isolateFigures } from '../figureText.js';
import { asWritten } from '../../lib/bilingual.js';
import { said } from '../../lib/consolidation.js';
import { formatDate, formatDateTime, formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    paper: { type: Object, required: true },
    isEntry: { type: Boolean, default: false },
    group: { type: [Number, String], required: true },
});
const emit = defineEmits(['put-up', 'approve', 'refuse', 'take-back']);

const { t, locale } = useI18n();
const word = (key, params) => t(`consolidation.paper.${key}`, params);
const code = computed(() => props.paper.status.code);
const may = computed(() => props.paper.may ?? {});
const isInForce = computed(() => code.value === 'approved' && turn.value === null);
const lacks = computed(() => props.paper.still_missing ?? []);

/** A name in the other script leads the line, and the line still runs the way of the page. */
const way = computed(() => (locale.value === 'ar' ? '\u200f' : '\u200e'));
const byOn = (who, when) => (who || when ? way.value + word('byOn', { name: who ? asWritten(who) : word('somebody'), on: formatDateTime(when, locale.value) }) : null);
const steps = computed(() => {
    const { approval } = props.paper;
    const isDecided = ['approved', 'refused'].includes(code.value);

    return [
        { key: 'prepared', label: word('prepared'), at: 'done', when: byOn(props.paper.prepared_by, props.paper.prepared_at), note: props.paper.note },
        ...(code.value === 'discarded' ? [{ key: 'dropped', label: said(props.paper.status, locale.value), at: 'off' }] : [
            { key: 'asked', label: word('asked'), at: approval || isDecided ? 'done' : 'here', when: approval ? byOn(approval.asked_by, approval.asked_at) : null, note: approval?.note },
            { key: 'decided', label: word(code.value === 'refused' ? 'refusedBy' : 'approvedBy'), at: code.value === 'refused' ? 'late' : isDecided ? 'done' : approval ? 'here' : 'none', when: isDecided ? byOn(props.paper.decided_by, props.paper.decided_at) : null, note: props.paper.decision_note },
        ]),
    ];
});
const notes = computed(() => steps.value.filter(({ note }) => note));
const other = (entry) => ({ name: 'consolidation.entry', params: { group: props.group, paper: entry.id } });
const number = (n) => formatNumber(n, { locale: locale.value });
const from = computed(() => formatDate(props.paper.effective_from, locale.value));

/** What this reader can do about it now, and what it leads to. One thing at a time. */
const turn = computed(() => {
    if (may.value.decide) return { key: 'decide', title: word('yours'), body: word(props.isEntry ? 'approveEntryBody' : 'approveBody', { from: from.value }) };
    if (lacks.value.length > 0 && !may.value.take_back) return { key: 'lacks', title: word('lacks') };
    if (may.value.put_up) return { key: 'put', title: word('readyToPutUp'), body: word('putUpBody') };
    if (may.value.take_back) return { key: 'back', title: said(props.paper.status, locale.value), body: word('takeBackBody') };

    return null;
});
</script>

<template>
  <TileGrid>
    <!-- A paper that counts is past its way: the day it counts from leads, and that it is approved stands beside it. -->
    <Tile rank="lead" :wide="isInForce ? 12 : 8" :title="isInForce ? word(isEntry ? 'on' : 'from') : word('standing')" :class="{ 'is-in-force': isInForce }">
      <div class="lead">
      <div class="lead__says">
      <p class="stands big">{{ isInForce ? from : said(paper.status, locale) }}</p>
      <p v-if="isInForce" class="counts"><UiIcon name="done" :size="18" />{{ said(paper.status, locale) }}</p>
      <p class="means">{{ paper.decided_by_another ? said(paper.decided_by_another, locale) : word(`means.${paper.status.code}`) }}</p>
      <p v-if="turn" class="means"><span>{{ word(isEntry ? 'on' : 'from') }}</span> <b>{{ from }}</b></p>
      <p v-if="paper.reverses" class="about"><router-link :to="other(paper.reverses)">{{ isolateFigures(word('reverses', { n: number(paper.reverses.number) })) }}</router-link></p>
      <p v-if="paper.reversed_by" class="about"><router-link :to="other(paper.reversed_by)">{{ isolateFigures(word(paper.reversed_by.status?.code === 'approved' ? 'reversedBy' : 'beingReversed', { n: number(paper.reversed_by.number) })) }}</router-link></p>
      </div>
      <Way class="goes" :label="word('standing')" :steps="steps" hue="violet" />
      </div>
      <div v-if="lacks.length > 0 && turn?.key !== 'lacks'" class="notes"><p class="means">{{ word('lacks') }}</p><GroupReasons :reasons="lacks" /></div>
      <dl v-if="notes.length > 0" class="notes">
        <div v-for="step in notes" :key="step.key"><dt>{{ step.label }}</dt><dd><bdi>{{ step.note }}</bdi></dd></div>
      </dl>
    </Tile>

    <Tile v-if="turn" rank="signal" :wide="4" :title="turn.title">
      <GroupReasons v-if="turn.key === 'lacks'" :reasons="lacks" />
      <p v-else class="follows">{{ turn.body }}</p>
      <template v-if="turn.key !== 'lacks'" #foot>
        <div class="acts">
          <template v-if="turn.key === 'decide'">
            <UiButton variant="primary" @click="emit('approve')">{{ word('approve') }}</UiButton>
            <UiButton variant="ghost" @click="emit('refuse')">{{ word('refuse') }}</UiButton>
          </template>
          <UiButton v-else-if="turn.key === 'put'" variant="primary" @click="emit('put-up')">{{ word('putUp') }}</UiButton>
          <UiButton v-else @click="emit('take-back')">{{ word('takeBack') }}</UiButton>
        </div>
      </template>
    </Tile>
    <Tile v-else-if="!isInForce" :wide="4" :title="word(isEntry ? 'on' : 'from')">
      <p class="from big">{{ from }}</p>
      <template v-if="isEntry" #foot><FigureText class="sum" :metric="paper.total" /></template>
    </Tile>
  </TileGrid>
</template>

<style scoped>
.stands { margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.means, .about { margin: var(--space-1) 0 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.about a { color: var(--text); font-weight: var(--weight-word); text-underline-offset: 4px; }
.goes { margin-block-start: var(--space-6); }
.counts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin: var(--space-2) 0 0; font-size: var(--type-2); font-weight: var(--weight-word); }
@media (max-width: 640px) { .stands { font-size: var(--type-5); } }
@media (min-width: 900px) {
    .is-in-force .lead { display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 7fr); align-items: end; gap: var(--space-7); }
    .is-in-force .goes { margin-block-start: 0; }
}
.notes { display: grid; gap: var(--space-3); margin: var(--space-5) 0 0; padding-block-start: var(--space-4); border-block-start: 1px solid var(--line); }
.notes dt { font-size: var(--type-1); color: var(--text-3); }
.notes dd { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); overflow-wrap: anywhere; }
.follows { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.from { margin: auto 0 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.sum { font-size: var(--type-3); font-weight: var(--weight-figure); }
</style>
