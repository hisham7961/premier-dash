<script setup>
/*
 * What is still missing before this connector can be handed in, and what do I do next?
 *
 * Its ten steps lead as the pins of a plug, each full or with its count of what is missing, and any of them is taken in hand
 * there. The next act stands beside them: the lines that wait for a yes, the first step that lacks something, or handing it in.
 * Below, the step in hand is written with the try beside it, so that what was just written is seen on an answer.
 */
import { computed, nextTick, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AlertBanner from '../../../components/AlertBanner.vue';
import BigFigure from '../../../components/enterprise/opening/BigFigure.vue';
import DropMenu from '../../../components/ui/DropMenu.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import ProposedLines from '../../../components/enterprise/builder/ProposedLines.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import StepForm from '../../../components/enterprise/builder/StepForm.vue';
import StepPins from '../../../components/enterprise/builder/StepPins.vue';
import Tile from '../../../components/layout/Tile.vue';
import TryOut from '../../../components/enterprise/builder/TryOut.vue';
import UiButton from '../../../components/UiButton.vue';
import UiIcon from '../../../components/UiIcon.vue';
import { calledBy } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { motionAllowed } from '../../../lib/motion.js';
import { useAct } from '../../../composables/useAct.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useUiStore } from '../../../stores/ui.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const word = (key, more) => t(`enterprise.builder.writing.${key}`, more);
const say = (one) => sentenceOf(one, locale.value);
const route = useRoute();
const opens = useOpenable();
const router = useRouter();
const ui = useUiStore();
const center = useEnterpriseApi();
const at = `/builder/proposals/${route.params.proposal}`;

const read = useEnterpriseResource((ask) => ask(at));
const known = useEnterpriseResource((ask) => ask('/builder/beginnings'));
/** What an act answered with stands until the page is read again. */
const answered = ref(null);
const one = computed(() => (answered.value ?? read.data.value)?.data ?? null);
const isReading = computed(() => one.value?.state === 'reading');
useWhileUnderWay(() => isReading.value, async () => { await read.load(); answered.value = null; }, 4000);

const mayWrite = computed(() => one.value.may.includes('write'));
const n = (value) => formatNumber(value, { locale: locale.value });
const name = computed(() => one.value.names[locale.value] ?? one.value.key);
const wrong = computed(() => one.value.steps.find(({ problems }) => problems.length > 0) ?? null);
const toLookAt = computed(() => one.value.lines.filter(({ state }) => ['waiting', 'stood'].includes(state)).length);
/** What is in hand: what the reader took, or else the lines that wait, or else the first step that lacks something. */
const LINES = 'lines';
const taken = ref(null);
const inHand = computed(() => ((taken.value === LINES ? one.value.lines.length > 0 : taken.value !== null) ? taken.value : toLookAt.value > 0 ? LINES : wrong.value?.key ?? 'system'));
const step = computed(() => one.value.steps.find(({ key }) => key === inHand.value) ?? null);
const nth = computed(() => one.value.steps.indexOf(step.value) + 1);
const hand = ref(null);
async function take(key) {
    taken.value = key;
    await nextTick();
    const place = hand.value?.getBoundingClientRect?.();
    if (place && place.top > window.innerHeight * 0.7) hand.value.scrollIntoView({ block: 'start', behavior: motionAllowed() ? 'smooth' : 'auto' });
}
/** The one next step. Nothing written yet begins with what is written elsewhere. */
const next = computed(() => {
    if (!mayWrite.value) return null;
    if (one.value.waiting > 0) return 'lines';
    if (one.value.datasets.length === 0 && one.value.pages.length === 0) return 'words';

    return wrong.value ? 'step' : 'handIn';
});
/** What it became, for a reader who may open that. */
const made = computed(() => (one.value.became ? opens({ path: `/enterprise/connectors/written/${one.value.became.id}`, query: route.query }) : null));
const isReady = computed(() => mayWrite.value && one.value.problems === 0);
const lock = computed(() => one.value.lock_version);
const { busy, refusals, run } = useAct();
const doing = (act, said = null) => run(async () => { answered.value = await act(); if (said) ui.toast(said, 'success'); });

const keep = (part) => doing(() => center.put(`${at}/steps/${inHand.value}`, { part: JSON.stringify(part), lock_version: lock.value }), word('kept'));
const answer = (its) => doing(() => center.post(`${at}/lines`, { ...its, lock_version: lock.value }));

const dialog = useDialog((its) => { answered.value = its; });
const handing = useDialog(({ data }) => router.replace({ path: `/enterprise/connectors/written/${data.id}`, query: route.query }));
const dropping = useDialog(() => router.replace({ path: '/enterprise/connectors/written', query: route.query }));

const describe = () => dialog.ask({
    title: word('describe'), body: word('describeMeans'), action: word('readIt'), said: null, size: 'lg',
    fields: [{ key: 'file', type: 'file', accept: '.json,.yaml,.yml', label: word('file') }, { key: 'text', type: 'long', label: word('text'), wide: true }],
    send: async ({ file, text }) => center.post(`${at}/description`, { text: file instanceof Blob ? await file.text() : text ?? '', lock_version: lock.value }),
});
const lookUp = () => dialog.ask({
    title: word('pages'), body: word('pagesMean'), action: word('readThem'), said: null,
    fields: [{ key: 'addresses', type: 'long', label: word('addresses'), hint: word('addressesHint'), required: true, wide: true }],
    send: ({ addresses }) => center.post(`${at}/pages`, { addresses: addresses.split('\n').map((line) => line.trim()).filter(Boolean), lock_version: lock.value }),
});
const handIn = () => handing.ask({
    title: word('handIn'), about: name.value, body: word('handInMeans'), action: word('handIn'), said: word('handedIn'),
    fields: [{ key: 'because', type: 'long', label: word('because'), required: true, wide: true }], send: (body) => center.post(`${at}/version`, { ...body, lock_version: lock.value }),
});
const drop = () => dropping.ask({ title: word('drop'), about: name.value, body: word('dropMeans'), action: word('drop'), danger: true, said: null, send: () => center.delete(at) });

const pages = computed(() => one.value.pages.map((page) => ({ key: page.address, name: page.title ?? page.address, about: [page.title ? page.address : null, page.why ? say(page.why) : null], state: word(page.read ? 'wasRead' : page.why ? 'notRead' : 'isRead'), tone: page.read ? 'positive' : page.why ? 'warning' : 'info' })));
const found = computed(() => [...one.value.open.map(({ code, says }) => ({ key: code, says: say(says) })), ...one.value.left_out.map(({ why, says, times }) => ({ key: why, says: `${say(says)}: ${n(times)}` }))]);
</script>

<template>
  <ResourceState v-if="one === null || !known.data.value" :resource="one === null ? read : known" page />
  <EnterprisePage v-else :title="name">
    <template #actions>
      <UiButton v-if="mayWrite && next !== 'words'" size="sm" @click="describe">{{ word('describe') }}</UiButton>
      <DropMenu v-if="mayWrite || one.may.includes('drop')" :label="calledBy(word('more'), name)">
        <template #opener>{{ word('more') }}<UiIcon name="down" :size="14" /></template>
        <button v-if="mayWrite && next !== 'words'" type="button" @click="lookUp">{{ word('pages') }}</button>
        <button v-if="one.may.includes('drop')" type="button" @click="drop">{{ word('drop') }}</button>
      </DropMenu>
    </template>
    <AlertBanner v-if="refusals.length > 0" tone="danger"><p v-for="line in refusals" :key="line" class="line">{{ line }}</p></AlertBanner>

    <Gripping form="step" :wide="8" :rows="[260, 60]">
      <template #lead="{ grips }">
        <Tile rank="lead" :title="word('missing')" :wide="12" :grips="grips">
          <p v-if="one.problems > 0" class="count"><BigFigure class="big" :metric="{ state: 'ok', value: one.problems }" kind="count" /> <span>{{ tn('enterprise.builder.writing.thingsMissing', one.problems) }}</span></p>
          <p v-else class="whole">{{ word('nothingMissing') }}</p>
          <StepPins class="pins" :steps="one.steps" :chosen="inHand" @choose="take" />
        </Tile>
      </template>
      <template #beside="{ grips }">
        <Tile v-if="isReading" hue="teal" :title="say(one.state_label)" :wide="12" :grips="grips"><p class="next">{{ word('reading') }}</p></Tile>
        <Tile v-else-if="next === null" hue="graphite" :title="one.became ? word('next') : t('enterprise.builder.version.state')" :wide="12" :grips="grips">
          <p class="next">{{ say(one.state_label) }}</p>
          <div v-if="made" class="act"><UiButton variant="primary" :to="made">{{ word('becameVersion', { n: one.became.version }) }}</UiButton></div>
        </Tile>
        <Tile v-else v-bind="onSignal(true)" :title="word('next')" :wide="12" :grips="grips">
          <template v-if="next === 'lines'">
            <p class="next">{{ isolateFigures(tn('enterprise.builder.list.linesWait', one.waiting)) }}</p>
            <p class="says">{{ word('proposedSays') }}</p>
          </template>
          <template v-else-if="next === 'words'"><p class="next">{{ word('fromWords') }}</p><p class="says">{{ word('fromWordsSays') }}</p></template>
          <template v-else-if="next === 'step'"><p class="next">{{ say(wrong.name) }}</p><p class="says">{{ say(wrong.problems[0].where) }}. {{ say(wrong.problems[0].says) }}</p></template>
          <template v-else><p class="next">{{ word('readyToHandIn') }}</p><p class="says">{{ word('handInMeans') }}</p></template>
          <div class="act">
            <UiButton v-if="next === 'lines'" variant="primary" @click="take(LINES)">{{ word('lookAtLines') }}</UiButton>
            <template v-else-if="next === 'words'"><UiButton variant="primary" @click="describe">{{ word('describe') }}</UiButton><UiButton variant="ghost" @click="lookUp">{{ word('pages') }}</UiButton></template>
            <UiButton v-else-if="next === 'step'" variant="primary" :aria-label="calledBy(word('openStep'), say(wrong.name))" @click="take(wrong.key)">{{ word('openStep') }}</UiButton>
            <UiButton v-if="isReady" :variant="next === 'handIn' ? 'primary' : 'ghost'" @click="handIn">{{ word('handIn') }}</UiButton>
          </div>
        </Tile>
      </template>
    </Gripping>

    <div class="bench" :class="{ 'bench--alone': !mayWrite && found.length === 0 && pages.length === 0 }">
      <div ref="hand" class="bench__hand">
        <Tile v-if="inHand === LINES" :title="word('proposed')" :wide="12"><ProposedLines :lines="one.lines" :steps="one.steps" :busy="busy" :may-write="mayWrite" @answer="answer" /></Tile>
        <Tile v-else :title="say(step.name)" :period="word('nth', { n: n(nth), all: n(one.steps.length) })" :wide="12">
          <template v-if="one.lines.length > 0" #acts><UiButton size="sm" variant="ghost" @click="take(LINES)">{{ isolateFigures(word('linesOf', { n: n(one.lines.length) })) }}</UiButton></template>
          <StepForm :key="inHand" :step="step" :known="known.data.value.data.datasets" :busy="busy" :may-write="mayWrite" @keep="keep" />
        </Tile>
      </div>
      <div class="bench__side">
        <Tile v-if="found.length > 0" :title="word('open')" :wide="12"><ul class="open"><li v-for="its in found" :key="its.key">{{ isolateFigures(its.says) }}</li></ul></Tile>
        <Tile v-if="mayWrite" :title="word('try')" :wide="12"><p class="says says--try">{{ word('trySays') }}</p><TryOut :proposal="one" :at="at" @matched="answered = $event; taken = LINES" /></Tile>
        <Tile v-if="pages.length > 0" :title="word('pagesRead')" :wide="12"><p class="says says--try">{{ word('pagesReadSay') }}</p><RowList :rows="pages" bare /></Tile>
      </div>
    </div>
    <LegalDialog :dialog="dialog" /><LegalDialog :dialog="handing" /><LegalDialog :dialog="dropping" />
  </EnterprisePage>
</template>

<style scoped>
.line { margin: 0; }
.count { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-2); color: var(--text-2); }
.count :deep(.big) { font-size: var(--type-7); color: var(--text); }
.whole { margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.pins { margin-block: auto 0; padding-block-start: var(--space-5); }
.next { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); text-wrap: balance; }
.says { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.says--try { margin: 0 0 var(--space-4); color: var(--text-muted); }
.act { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-5); }
.bench { display: grid; grid-template-columns: minmax(0, 1.75fr) minmax(0, 1fr); align-items: start; gap: var(--space-2); }
.bench--alone { grid-template-columns: minmax(0, 1fr); }
.bench__hand { min-inline-size: 0; scroll-margin-block-start: 140px; }
.bench__side { display: grid; gap: var(--space-2); min-inline-size: 0; }
.open { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-body); }
.open li { padding-inline-start: var(--space-4); border-inline-start: 4px solid var(--amber-hue); }
@media (max-width: 1080px) { .bench { grid-template-columns: minmax(0, 1fr); } }
</style>
