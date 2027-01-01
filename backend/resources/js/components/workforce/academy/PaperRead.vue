<script setup>
/*
 * One paper read in full: how far it is on its way into use, what has to be done to move it on beside the button that does it, its
 * words as employees are told them, and what else is known of it. It stands beside the list of papers and on a page of its own.
 */
import { computed } from 'vue';
import FactList from '../../legal/FactList.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Piece from '../../layout/Piece.vue';
import RoundWay from '../../layout/RoundWay.vue';
import Stations from '../../marks/Stations.vue';
import StateMark from '../shared/StateMark.vue';
import UiButton from '../../UiButton.vue';
import UiIcon from '../../UiIcon.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { markOf } from '../../../lib/workforce/academy.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { usePaperActs } from '../../../composables/usePaperActs.js';

const props = defineProps({
    paper: { type: Object, required: true },
    /** It stands beside its list: its name leads to its own page. */
    beside: { type: Boolean, default: false },
});
/** What was done to it, with the paper as it is now or the newer one. */
const emit = defineEmits(['done']);

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.academy.papers.${key}`, values);
const openable = useOpenable();
const { dialog, add, act, forWhom } = usePaperActs((answer) => emit('done', answer.data));
const own = computed(() => openable(`/workforce/academy/materials/${props.paper.id}`));

/** What moves it on stands first, what ends it last. */
const acts = computed(() => ['read', 'approve'].filter((one) => props.paper.may[one] && !(one === 'read' && props.paper.may.approve)));
const text = computed(() => props.paper.text ?? props.paper.proposed?.text ?? null);
const orders = computed(() => props.paper.attempts_to_give_orders || props.paper.proposed?.attempts_to_give_orders || 0);
const isOnItsWay = computed(() => ['draft', 'read'].includes(props.paper.state.key));
const moment = (value) => (value ? formatDateTime(value, locale.value) : null);
const day = (value) => (value ? formatDate(value, locale.value) : null);
const by = (who) => (who ? asWritten(who.name) : null);
/** Who did each step and when. A step nobody took yet is ahead, and the one that waits is where it stands now. */
const way = computed(() => {
    const it = props.paper;
    const over = !isOnItsWay.value && Boolean(it.ended_at);

    return [
        { key: 'added', name: word('step.added'), when: moment(it.created_at), note: by(it.made_by), state: 'done' },
        { key: 'read', name: word('step.read'), when: moment(it.read_at), note: by(it.read_by), state: it.read_at ? 'done' : over ? 'unknown' : 'now' },
        { key: 'used', name: word('step.used'), when: moment(it.approved_at), note: by(it.approved_by), state: it.approved_at ? 'done' : over ? 'unknown' : it.read_at ? 'now' : 'ahead' },
        ...(over ? [{ key: 'ended', name: word('step.ended'), when: moment(it.ended_at), note: it.ended_why === 'replaced' ? t('workforce.academy.replaced') : it.ended_why, state: 'done' }] : []),
    ];
});
const facts = computed(() => {
    const it = props.paper;

    return [
        { key: 'for', label: word('for'), value: forWhom(it), sentence: true },
        { key: 'kind', label: t('workforce.academy.kind'), value: it.kind[locale.value], sentence: true },
        { key: 'version', label: t('workforce.academy.employee.version'), value: String(it.version) },
        { key: 'language', label: word('language'), value: word(`languages.${it.language}`), sentence: true },
        { key: 'from', label: word('from'), value: day(it.effective_from), sentence: true },
        { key: 'until', label: word('until'), value: it.effective_from ? day(it.until) ?? word('noEnd') : null, sentence: true },
        { key: 'needs', label: word('needs'), value: formatList(it.needs_said.map(({ name }) => name[locale.value]), locale.value), sentence: true },
        { key: 'one', label: word('approvedBy'), value: it.by_one_person ? t('workforce.academy.onePerson') : null, sentence: true },
    ].filter(({ value }) => value);
});
const ways = computed(() => [['memory', props.paper.knowledge_id, '/workforce/memory'], ['before', props.paper.replaces_id, '/workforce/academy/materials']].filter(([, id]) => id).map(([key, id, to]) => ({ key, to: `${to}/${id}` })));
defineExpose({ add, dialog });
</script>

<template>
  <div class="paper">
    <div class="paper__in">
      <Piece class="paper__head" :hue="acts.length > 0 ? 'lime' : null" :cuts="beside && own ? { te: [60, 60] } : {}" :class="{ 'on-signal': acts.length > 0 }">
        <div v-if="beside || acts.length === 0" class="paper__name"><h2 v-if="beside"><bdi>{{ paper.title }}</bdi></h2><StateMark v-if="acts.length === 0" :told="markOf('state', paper.standing)" /></div>
        <p v-if="isOnItsWay" class="paper__says">{{ word(`way.${paper.state.key}`) }}<template v-if="paper.waits_for_another">{{ ' ' }}{{ t('workforce.academy.anotherApproves') }}</template></p>
        <div v-if="acts.length > 0 || paper.may.replace || paper.may.end" class="paper__acts">
          <UiButton v-for="one in acts" :key="one" variant="primary" @click="act(one, paper, { today: paper.today })">{{ word(`act.${one}`) }}</UiButton>
          <UiButton v-if="paper.may.read && paper.may.approve" variant="ghost" @click="act('read', paper)">{{ word('act.read') }}</UiButton>
          <UiButton v-if="paper.may.replace" :loading="dialog.opening.value === 'add'" @click="add(paper)">{{ word('act.replace') }}</UiButton>
          <UiButton v-if="paper.may.end" :variant="acts.length > 0 ? 'ghost' : 'danger-quiet'" @click="act('end', paper)">{{ word('act.end') }}</UiButton>
        </div>
        <template v-if="beside && own" #cut><RoundWay :to="own" :label="t('record.openAlone')" /></template>
      </Piece>
      <Piece class="paper__way"><Stations :items="way" :label="word('about')" /></Piece>
      <Piece class="paper__sheet">
        <component :is="beside ? 'h3' : 'h2'" class="paper__title">{{ word('words') }}</component>
        <p v-if="paper.state.key === 'draft' || paper.read_at" class="paper__note">{{ word(paper.state.key === 'draft' ? 'wordsNote' : 'wordsKept') }}</p>
        <p v-if="orders > 0" class="paper__orders" role="note"><UiIcon name="alert" :size="18" />{{ isolateFigures(tn('workforce.academy.papers.orders', orders)) }}</p>
        <div v-if="text" class="paper__words" :dir="paper.language === 'ar' ? 'rtl' : 'ltr'" :lang="paper.language" tabindex="0" role="region" :aria-label="word('words')">{{ text }}</div>
        <p v-else>{{ paper.proposed?.state[locale] ?? word('emptyWords') }}</p>
        <p v-if="paper.proposed?.cut_off" class="paper__note">{{ word('cut') }}</p>
      </Piece>
      <Piece class="paper__about">
        <FactList :facts="facts" />
        <p v-if="ways.length > 0" class="paper__ways"><OpenableLink v-for="{ key, to } in ways" :key="key" :to="to">{{ word(key) }}</OpenableLink></p>
        <p class="paper__note">{{ word('gave') }}</p>
      </Piece>
    </div>
    <LegalDialog :dialog="dialog" />
  </div>
</template>

<style scoped>
.paper { container-type: inline-size; }
.paper__in { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--frame-gap); }
.paper__about .paper__note { margin-block-start: var(--space-2); }
.paper__title + .paper__note { margin-block-start: calc(var(--space-2) * -1); }
.paper p, .paper h2, .paper h3 { margin: 0; line-height: var(--leading-body); }
.paper__head { display: grid; gap: var(--space-3); padding: var(--space-5); }
.paper__name { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); padding-inline-end: var(--space-7); }
.paper__name h2 { font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.paper__says { max-inline-size: 60ch; font-size: var(--type-2); }
.paper__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.paper__way { padding: var(--space-4) var(--space-5); }
.paper__sheet, .paper__about { display: grid; align-content: start; gap: var(--space-3); padding: var(--space-5); }
.paper .paper__title { font-size: var(--type-2); font-weight: var(--weight-name); }
.paper .paper__note { font-size: var(--type-1); color: var(--text-3); }
.paper__orders { display: flex; align-items: flex-start; gap: var(--space-2); padding: var(--space-3) var(--space-4); border-radius: var(--corner-small); background: color-mix(in srgb, var(--coral) 26%, transparent); font-size: var(--type-1); }
/* Words in the other language keep their own direction and stand where the reading begins, not across the panel from their name. */
.paper__words { max-block-size: 60vh; overflow-y: auto; inline-size: fit-content; max-inline-size: min(68ch, 100%); padding-block: var(--space-2); font-size: var(--type-3); line-height: var(--leading-read); white-space: pre-line; overflow-wrap: anywhere; }
.paper__ways { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); }
.paper__ways a { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); text-decoration-line: underline; }
/* Under the paper what is known of it is a strip of two facts to a line, and not a column of one. */
@container (max-width: 59.99rem) { .paper__about :deep(.facts) { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-3) var(--space-5); } .paper__about :deep(.facts__row) { grid-template-columns: minmax(0, 1fr); align-content: start; } }
/* On a page of its own what is known of it stands beside the paper. */
@container (min-width: 60rem) { .paper__in { grid-template-columns: minmax(0, 1fr) 20rem; grid-template-rows: auto auto 1fr; } .paper__about { grid-column: 2; grid-row: 1 / 4; align-self: start; } }
</style>
