<script setup>
/* What a brief came to leads. Under it: when it was written and why, who took it on, and what can be done with it. A later edition is said first. */
import { computed, ref } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import ModelWords from '../ModelWords.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import Sheet from '../../layout/Sheet.vue';
import SeverityChip from '../SeverityChip.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { briefAt, FILES } from '../../../lib/strategy/office.js';
import { formatDateTime, formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAct } from '../../../composables/useAct.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({
    brief: { type: Object, required: true },
    /** `useBriefWork` of the page. */
    work: { type: Object, required: true },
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
const acts = computed(() => (props.brief.marks.acknowledged_at ? [] : [{ key: 'acknowledge', label: word('acts.acknowledge'), main: props.brief.kind === 'event', said: word('acts.acknowledged') }]));
const act = (key) => center.post(`/office/briefs/${props.brief.id}/${key}`, {});

const words = ref(null);
const putIntoWords = () => run(async () => { words.value = (await center.post(`/office/briefs/${props.brief.id}/words`, { language: locale.value })).data; });
</script>

<template>
  <Sheet :title="word('brief.cameTo')" quiet><div class="head">
    <p v-if="brief.later_edition" class="head__later" role="status">
      {{ word('brief.later') }} <OpenableLink :to="briefAt(brief.later_edition)">{{ word('brief.openLater') }}</OpenableLink>
    </p>
    <p class="head__came-to">{{ isolateFigures(sentenceOf(brief.came_to, locale)) }}</p>
    <div class="head__about"><SeverityChip v-if="brief.severity" :severity="brief.severity" /><span>{{ isolateFigures(about) }}</span></div>
    <p class="head__taken">{{ isolateFigures(taken) }}</p>
    <div class="head__acts">
      <DecisionBar :acts="acts" :act="act" @done="emit('done')" />
      <UiButton v-if="work.mayFollowUp.value" size="sm" :loading="work.dialog.opening.value === 'whole'" @click="work.followUp()">{{ word('acts.followUp') }}</UiButton>
      <UiButton v-if="auth.can('strategy.use_ai')" size="sm" :loading="busy" @click="putIntoWords">{{ word('acts.words') }}</UiButton>
      <template v-if="work.mayTakeAlong.value">
        <UiButton v-for="format in FILES" :key="format" size="sm" variant="ghost" :loading="work.fetching.value === format" @click="work.takeAlong(format)">{{ word('acts.file', { format: word(`acts.files.${format}`) }) }}</UiButton>
      </template>
    </div>
    <RefusalNote :reasons="refusals" />
    <ModelWords v-if="words" :words="words" :by="word('acts.wordsBy', { at: when(words.written_at) })" />
    <LegalDialog :dialog="work.dialog" />
  </div></Sheet>
</template>

<style scoped>
.head { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); padding: var(--space-6) var(--table-inset); }
.head__came-to { max-width: 48rem; margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: 400; color: var(--text); text-wrap: pretty; }
.head__about { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.head__taken { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.head__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-block-start: var(--space-2); }
.head__later { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--watch); }
.head__later a { font-weight: 500; text-decoration: underline; color: var(--text); }
@media (max-width: 640px) { .head { padding-block: var(--space-5); } .head__came-to { font-size: var(--type-3); } }
</style>
