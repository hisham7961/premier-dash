<script setup>
/*
 * What a brief came to, as the piece that leads: its gravest finding, or where nothing presses the figures of its days, over the course
 * they ran. Under it when it was written and why, who took it on, and what can be done with it. A later edition is said first.
 */
import { computed, ref } from 'vue';
import BriefLines from './BriefLines.vue';
import DecisionBar from '../DecisionBar.vue';
import DropMenu from '../../ui/DropMenu.vue';
import EvidenceList from '../EvidenceList.vue';
import FigureText from '../../ui/FigureText.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import ModelWords from '../ModelWords.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import OpenableName from '../../OpenableName.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import SeverityChip from '../SeverityChip.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { briefAt, dayOfPoint, evidenceOf, FILES, figuresOf, gravestOf, notesOfPoint } from '../../../lib/strategy/office.js';
import { formatDate, formatDateTime, formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAct } from '../../../composables/useAct.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({
    brief: { type: Object, required: true },
    /** `useBriefWork` of the page. */
    work: { type: Object, required: true },
    /** The page is not about this brief alone: its own name stands over it, with the way to its page. */
    named: { type: Boolean, default: false },
    grips: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['done']);

const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const { busy, refusals, run } = useAct();
const word = (key, values) => t(`strategy.office.${key}`, values);
const when = (value) => formatDateTime(value, locale.value);
const about = computed(() => formatList([
    word('brief.written', { at: when(props.brief.made_at) }), word(`brief.because.${props.brief.because}`), word('brief.edition', { n: formatNumber(props.brief.edition, { locale: locale.value }) }),
], locale.value));
const taken = computed(() => {
    const { acknowledged_at: at, acknowledged_by: by, is_mine: isMine } = props.brief.marks;
    if (!at) return word('acts.notTaken');

    return isMine ? word('acts.takenByYou', { at: when(at) }) : word('acts.takenBy', { name: asWritten(by), at: when(at) });
});
const isNarrow = useNarrow('row');
const gravest = computed(() => gravestOf(props.brief.sections));
const figures = computed(() => (gravest.value ? [] : figuresOf(props.brief.sections, (one) => sentenceOf(one, locale.value)).slice(0, 3)
    .map((one) => ({ ...one, day: dayOfPoint(one.fact, { t, locale: locale.value }), notes: notesOfPoint(one.fact, sentenceOf(one.fact.said, locale.value), { t, locale: locale.value }) }))));
const acts = computed(() => (props.brief.marks.acknowledged_at ? [] : [{ key: 'acknowledge', label: word('acts.acknowledge'), main: props.brief.kind === 'event', said: word('acts.acknowledged') }]));
const act = (key) => center.post(`/office/briefs/${props.brief.id}/${key}`, {});
const title = computed(() => (props.named ? sentenceOf(props.brief.title, locale.value) : word(gravest.value ? 'brief.gravest' : 'brief.cameTo')));

const words = ref(null);
const putIntoWords = () => run(async () => { words.value = (await center.post(`/office/briefs/${props.brief.id}/words`, { language: locale.value })).data; });
</script>

<template>
  <Tile rank="lead" :title="title" :wide="7" :grips="grips"><div class="head">
    <p v-if="brief.later_edition" class="head__later" role="status">
      {{ word('brief.later') }} <OpenableLink :to="briefAt(brief.later_edition)">{{ word('brief.openLater') }}</OpenableLink>
    </p>
    <div v-if="gravest" class="head__gravest">
      <p class="head__finding"><OpenableName v-if="gravest.fact.link" :to="gravest.fact.link">{{ isolateFigures(sentenceOf(gravest.fact.said, locale)) }}</OpenableName><template v-else>{{ isolateFigures(sentenceOf(gravest.fact.said, locale)) }}</template></p>
      <p class="head__about"><SeverityChip :severity="gravest.severity" /><span>{{ sentenceOf(gravest.section.title, locale) }}</span><span v-if="gravest.fact.on">{{ formatDate(gravest.fact.on, locale) }}</span></p>
    </div>
    <div v-else-if="figures.length > 0" class="head__figures">
      <article v-for="one in figures" :key="one.key">
        <p v-if="one.name" class="head__name">{{ one.name }}</p>
        <p v-if="one.name" class="head__figure"><OpenableName v-if="one.fact.link" :to="one.fact.link"><FigureText :metric="one.metric" /></OpenableName><FigureText v-else :metric="one.metric" /></p>
        <p class="head__says">{{ isolateFigures(one.says) }}</p>
        <p v-for="note in one.notes" :key="note" class="head__says">{{ isolateFigures(note) }}</p>
        <p v-if="one.day || one.fact.severity === 'medium'" class="head__about"><SeverityChip v-if="one.fact.severity === 'medium'" severity="medium" /><span v-if="one.day" :class="{ 'is-old': one.fact.stale }">{{ isolateFigures(one.day) }}</span></p>
        <FoldedPart v-if="evidenceOf(brief.evidence, one.fact) || work.mayFollowUp.value" :label="word('brief.evidence')">
          <EvidenceList v-if="evidenceOf(brief.evidence, one.fact)" :evidence="evidenceOf(brief.evidence, one.fact)" />
          <UiButton v-if="work.mayFollowUp.value" size="sm" :aria-label="word('acts.followUpOf', { what: sentenceOf(one.fact.said, locale) })" :loading="work.dialog.opening.value === one.key" @click="work.followUp(one.fact)">{{ word('acts.followUp') }}</UiButton>
        </FoldedPart>
      </article>
    </div>
    <BriefLines v-if="brief.lines.length > 0" class="head__lines" :lines="brief.lines" :height="isNarrow ? 190 : named ? 250 : 190" first />
    <p class="head__came-to" :class="{ 'is-alone': !gravest && figures.length === 0 }">{{ isolateFigures(sentenceOf(brief.came_to, locale)) }}</p>
    <p class="head__about"><SeverityChip v-if="brief.severity && !gravest" :severity="brief.severity" /><span>{{ isolateFigures(about) }}</span> <span>{{ isolateFigures(taken) }}</span></p>
    <div class="head__acts">
      <DecisionBar :acts="acts" :act="act" @done="emit('done')" />
      <UiButton v-if="work.mayFollowUp.value" size="sm" :loading="work.dialog.opening.value === 'whole'" @click="work.followUp()">{{ word('acts.followUp') }}</UiButton>
      <UiButton v-if="auth.can('strategy.use_ai')" size="sm" :loading="busy" @click="putIntoWords">{{ word('acts.words') }}</UiButton>
      <DropMenu v-if="work.mayTakeAlong.value" class="head__files" :label="word('acts.takeAlong')">
        <template #opener>{{ word('acts.takeAlong') }}</template>
        <UiButton v-for="format in FILES" :key="format" size="sm" variant="ghost" :loading="work.fetching.value === format" @click="work.takeAlong(format)">{{ word('acts.file', { format: word(`acts.files.${format}`) }) }}</UiButton>
      </DropMenu>
      <OpenableLink v-if="named" class="head__way" :to="briefAt(brief.id)">{{ word('brief.toPage') }}</OpenableLink>
    </div>
    <RefusalNote :reasons="refusals" />
    <ModelWords v-if="words" :words="words" :by="word('acts.wordsBy', { at: when(words.written_at) })" />
    <LegalDialog :dialog="work.dialog" />
  </div></Tile>
</template>

<style scoped>
.head { flex: 1 1 auto; display: flex; flex-direction: column; gap: var(--space-3); min-width: 0; }
.head p { margin: 0; }
.head__finding { max-width: 44rem; font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-lead); text-wrap: balance; overflow-wrap: anywhere; }
.head__finding a, .head__figure a { color: inherit; text-decoration: none; }
.head__finding a:hover, .head__figure a:hover { text-decoration: underline; }
.head__gravest { display: grid; gap: var(--space-2); }
.head__figures { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr)); gap: var(--space-4) var(--space-6); }
.head__name { font-size: var(--type-1); color: var(--text-2); }
.head__figure { font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-figure); }
.head__says { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.head__lines { margin-block: auto; }
.head__came-to, .head__about { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.head__came-to.is-alone { font-size: var(--type-4); line-height: var(--leading-head); color: var(--text); }
.head__about .is-old { color: var(--critical); font-weight: var(--weight-word); }
.head__about { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); color: var(--text-3); }
.head__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.head__later { font-size: var(--type-2); line-height: var(--leading-body); color: var(--watch); }
.head__later a, .head__way { font-weight: var(--weight-word); text-decoration: underline; text-underline-offset: 0.3em; color: var(--text); }
.head__way { margin-inline-start: auto; font-size: var(--type-1); }
@media (max-width: 640px) { .head__finding { font-size: var(--type-4); } }
</style>
