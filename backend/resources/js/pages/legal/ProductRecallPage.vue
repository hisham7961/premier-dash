<script setup>
/*
 * One case of taking a product back. Since when it is open leads, over the way it goes with the day of every step it took; beside it who
 * has to be told next or the step it can take, and what still lies with us of its batches. Under them who does what, what is said to
 * whom, the duties and the letters, and every decision with its reason; what holds nothing yet is one quiet piece.
 *
 * Nothing here leaves the platform. An approved text is one a person may use.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import CaseFollows from '../../components/legal/products/CaseFollows.vue';
import CaseBatches from '../../components/legal/products/CaseBatches.vue';
import CaseNext from '../../components/legal/products/CaseNext.vue';
import CaseTexts from '../../components/legal/products/CaseTexts.vue';
import CaseWork from '../../components/legal/products/CaseWork.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NotYetRecorded from '../../components/legal/products/NotYetRecorded.vue';
import OpenableName from '../../components/OpenableName.vue';
import PageComing from '../../components/layout/PageComing.vue';
import RecordState from '../../components/legal/RecordState.vue';
import Stations from '../../components/marks/Stations.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import UiButton from '../../components/UiButton.vue';
import { productFiles as api } from '../../api/endpoints.js';
import { useAuthStore } from '../../stores/auth.js';
import { useCaseActs } from '../../components/legal/products/useCaseActs.js';
import { useCaseFollows } from '../../components/legal/products/useCaseFollows.js';
import { useChoices } from '../../composables/useChoices.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useDialog } from '../../composables/useDialog.js';
import { formatDate, formatDateTime, formatList } from '../../lib/format.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { daysBetween } from '../../lib/legalDuty.js';
import { daysText, RECALL_WAY } from '../../lib/legalProducts.js';
import { isolateFigures } from '../../components/figureText.js';
import { today } from '../../lib/legalRisk.js';
import { useI18n } from '../../i18n/index.js';
import { useTerminologyStore } from '../../stores/terminology.js';

const AUDIENCES = ['authority', 'customers', 'distributors', 'public'];

const { t, tn, locale } = useI18n();
const terminology = useTerminologyStore();
terminology.load();
const auth = useAuthStore();
const route = useRoute();
const choices = useChoices();
const id = computed(() => Number(route.params.recall));

const resource = useCompanyResource((signal) => api.recall(id.value, signal), () => id.value);
const recall = computed(() => resource.data.value?.data ?? null);
const dialog = useDialog(() => resource.load());
const { opening } = dialog;
const acts = useCaseActs(dialog);
/** What lies in the books of the batches of this product. Where it cannot be read the case still names its batches. */
const batches = useCompanyResource((signal) => api.batches(recall.value.product_id, signal), () => recall.value?.product_id ?? null, () => recall.value !== null);
const stock = computed(() => batches.data.value?.data ?? null);
const follows = useCaseFollows(() => recall.value, (body) => api.addToRecall(id.value, 'letters', body));

const mayWrite = computed(() => auth.can('legal.manage_obligations') && !recall.value?.is_settled);
const mayApprove = computed(() => auth.can('legal.approve_actions') && !recall.value?.is_settled);

const state = (value) => t(`legal.products.recalls.state.${value}`);
const audience = (value) => t(`legal.products.recalls.audience.${value}`);

const facts = computed(() => [
    { key: 'markets', label: t('legal.products.recalls.markets'), isWord: true, text: recall.value.markets.length > 0 ? formatList(recall.value.markets.map((row) => inLocale(row, 'name', locale.value)), locale.value) : t('legal.shared.notRecorded') },
    { key: 'kind', label: t('legal.shared.kind'), text: t(`legal.products.recalls.kind.${recall.value.kind}`), isWord: true },
]);
/** Since when it is open; of one that is over, how long ago that was decided. */
const since = computed(() => {
    const { settled_at: settled, opened_at: opened } = recall.value;

    return { label: settled ? state(recall.value.state) : t('legal.products.recalls.opened'), says: isolateFigures(daysText(-daysBetween(today(new Date(settled ?? opened)), today()), { t, tn })) };
});

/** The way of the case: each step with the day it was taken. One it never took stays hatched. */
const way = computed(() => {
    const { state: now, history } = recall.value;
    const steps = now === 'not_needed' ? [...RECALL_WAY.slice(0, 3).filter((one) => history.some(({ to_state: to }) => to === one)), now] : RECALL_WAY;

    return steps.map((one) => {
        const taken = [...history].reverse().find(({ to_state: to, action }) => to === one && action !== 'extended');
        const isEnd = one === now && recall.value.is_settled;

        return { key: one, name: state(one), when: taken ? formatDate(taken.at, locale.value) : null, state: isEnd ? 'done' : one === now ? 'now' : taken && steps.indexOf(one) < steps.indexOf(now) ? 'done' : 'ahead' };
    });
});
const step = computed(() => ({ label: t('legal.products.recalls.move'), to: recall.value.may_move_to.map(state), may: mayWrite.value }));
const ended = computed(() => (recall.value.is_settled ? { how: state(recall.value.state), why: recall.value.history.at(-1)?.note ?? null, when: formatDate(recall.value.settled_at ?? recall.value.history.at(-1)?.at, locale.value) } : null));
const mayLetter = computed(() => auth.can('legal.manage_documents'));
/** The step stands on the lime by itself, and moves to the head where an authority has to be told first. */
const isToldFirst = computed(() => recall.value !== null && follows.next.value !== null);

const hasTexts = computed(() => recall.value.texts.length > 0);
const hasWork = computed(() => recall.value.tasks.length > 0);
const act = (may, key, label, run) => (may ? [{ key, label, do: run }] : []);
const lacks = computed(() => [
    !hasWork.value && { key: 'work', name: t('legal.products.recalls.work'), says: t('legal.products.recalls.workNone'), acts: act(mayWrite.value, 'task', t('legal.products.recalls.addTask'), addTask) },
    !hasTexts.value && {
        key: 'texts', name: t('legal.products.recalls.texts'), acts: act(mayWrite.value, 'text', t('legal.products.recalls.addText'), addText),
        says: [t('legal.products.recalls.textsNone'), inLocale(recall.value, 'transmission_note', locale.value)].filter(Boolean).join(' '),
    },
    ...follows.lacks(mayLetter.value),
].filter(Boolean));

const history = computed(() => [...recall.value.history].reverse());
const stepSaid = ({ action, from_state: from, to_state: to }) => t(`legal.products.recalls.action.${action}`, { from: from ? state(from) : '', to: to ? state(to) : '' });

/** Every window says which case it was opened for. */
const itself = () => ({ about: recall.value.title, note: asWritten(recall.value.reference) });

const move = () => dialog.ask({
    title: t('legal.products.recalls.move'),
    ...itself(),
    fields: [
        { key: 'state', type: 'choice', label: t('legal.products.recalls.moveTo'), options: recall.value.may_move_to.map((value) => ({ value, label: state(value) })), required: true, wide: true },
        { key: 'note', type: 'long', label: t('legal.shared.why'), required: true },
    ],
    send: (body) => api.changeRecall(id.value, body),
});

const widen = () => dialog.ask(async () => {
    const places = await choices.place();
    const already = new Set(recall.value.markets.map((row) => String(row.id)));

    return {
        title: t('legal.products.recalls.widen'),
        ...itself(),
        body: t('legal.products.recalls.widenIntro'),
        fields: [
            { ...places, key: 'jurisdiction_ids', type: 'several', label: t('legal.products.recalls.markets'), options: places.options.filter((row) => !already.has(String(row.value))) },
            { key: 'batches', type: 'words', label: t('legal.products.recalls.batches') },
            { key: 'note', type: 'long', label: t('legal.shared.why'), required: true },
        ],
        send: (body) => api.changeRecall(id.value, body),
    };
}, 'widen');

const addTask = () => acts.giveWork({ kind: 'recall_action', record: recall.value, send: (body) => api.addToRecall(id.value, 'tasks', body) });

const addText = () => dialog.ask({
    title: t('legal.products.recalls.addText'),
    ...itself(),
    body: t('legal.products.recalls.addTextIntro'),
    size: 'lg',
    fields: [
        { key: 'audience', type: 'choice', label: t('legal.products.recalls.audienceLabel'), options: AUDIENCES.map((value) => ({ value, label: audience(value) })), required: true },
        choices.language({ label: t('legal.products.file.language'), required: true, start: locale.value }),
        { key: 'body', type: 'long', label: t('legal.products.recalls.body'), required: true },
    ],
    send: (body) => api.addToRecall(id.value, 'texts', body),
});

/** The text a window is about: whom it is for, and how it begins. */
const itsWords = (text) => ({ about: audience(text.audience), note: text.body.length > 90 ? `${text.body.slice(0, 90)}…` : text.body });

const askText = (text) => dialog.ask({
    title: t('legal.shared.askApproval'), ...itsWords(text), body: t('legal.shared.askIntro'), action: t('legal.shared.ask'), said: t('legal.shared.asked'),
    send: () => api.recallText(id.value, text.id, 'approval-request'),
});
const approveText = (text) => dialog.ask({
    title: t('legal.products.recalls.useApproval'), ...itsWords(text), body: inLocale(recall.value, 'transmission_note', locale.value), action: t('legal.products.recalls.useApproval'),
    send: () => api.recallText(id.value, text.id, 'approve', { approval_id: text.approval.id }),
});
const withdrawText = (text) => dialog.ask({
    title: t('legal.products.recalls.withdrawText'), ...itsWords(text), body: t('legal.products.recalls.withdrawIntro'), action: t('legal.products.recalls.withdrawText'), danger: true,
    send: () => api.recallText(id.value, text.id, 'withdraw'),
});
</script>

<template>
  <LegalPage :title="recall ? t('legal.products.recalls.titled', { title: asWritten(recall.title) }) : t('legal.products.tabs.recalls')" :whose="recall ? t('legal.products.recalls.numbered', { reference: asWritten(recall.reference) }) : false">
    <template v-if="recall && isToldFirst && mayWrite && recall.may_move_to.length > 0" #actions>
      <UiButton @click="move">{{ t('legal.products.recalls.move') }}</UiButton>
    </template>

    <RecordState :resource="resource" :title="t('legal.products.recalls.missing')" :body="t('legal.products.recalls.missingWhy')">
      <template #coming="{ state: how, closed }"><PageComing :state="how" :told="closed" form="step" @retry="resource.load()" /></template>
      <LeadArea form="step" stacked :beside-first="isToldFirst" :label="since.label" :statement="since.says" :facts="facts" class="since">
        <template #change>
          <p class="of"><OpenableName :to="`/legal/products/${recall.product_id}`"><bdi>{{ recall.product }}</bdi></OpenableName></p>
          <p v-if="recall.adverse_event" class="from">
            {{ t('legal.products.recalls.fromReport') }}
            <router-link :to="`/legal/products/reports/${recall.adverse_event.id}`" class="num">{{ recall.adverse_event.reference }}</router-link>
          </p>
          <p class="why"><bdi>{{ recall.reason }}</bdi></p>
        </template>
        <Stations :items="way" :label="t('legal.shared.status')" :hue="recall.is_settled ? 'teal' : 'coral'" />
        <template #beside="{ grips }"><CaseNext :follows="follows" :may-write="mayLetter" :step="step" :ended="ended" :grips="grips" @move="move" /></template>
        <template #others><CaseBatches :batches="recall.batches" :stock="stock" :may-widen="mayWrite" :opening="opening === 'widen'" @widen="widen" /></template>
      </LeadArea>

      <TileGrid>
        <CaseWork v-if="hasWork" :title="t('legal.products.recalls.work')" :tasks="recall.tasks" :may-write="mayWrite" :opening="opening === 'task'" :wide="hasTexts ? 5 : 12" @add="addTask" @done="resource.load()" />
        <CaseTexts
          v-if="hasTexts" :recall="recall" :audiences="AUDIENCES" :may-write="mayWrite" :may-approve="mayApprove" :tall="hasWork ? 2 : 1" :wide="7"
          @add="addText" @ask="askText" @approve="approveText" @withdraw="withdrawText"
        />
        <Tile :title="t('legal.products.recalls.history')" :wide="hasTexts ? 5 : 12">
          <ol class="trail">
            <li v-for="(row, at) in history" :key="at">
              <p class="trail__what">{{ stepSaid(row) }}</p>
              <p v-if="row.note && row.note !== recall.reason" class="trail__note"><bdi>{{ row.note }}</bdi></p>
              <p class="trail__who"><bdi>{{ row.by }}</bdi> <bdi>{{ formatDateTime(row.at, locale) }}</bdi></p>
            </li>
          </ol>
        </Tile>
        <CaseFollows :follows="follows" :may-write="mayLetter" />
        <NotYetRecorded v-if="lacks.length > 0" :parts="lacks" :opening="opening ?? (follows.busy.value ? 'letter' : null)" />
      </TileGrid>
    </RecordState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
/* How long it has been open is what the page is opened for. */
.since :deep(.area__figure--words) { font-size: var(--type-6); line-height: var(--leading-tight); }
.of, .from, .why { margin: 0; font-size: var(--type-1); }
.why { flex-basis: 100%; max-width: 46ch; line-height: var(--leading-body); color: var(--text-2); }
.of { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.of :deep(a), .from a { color: var(--text); text-underline-offset: 3px; }
.trail { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; container-type: inline-size; }
.trail li { display: grid; gap: 0 var(--space-5); }
.trail p { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); }
.trail .trail__what { font-size: var(--type-2); font-weight: var(--weight-name); }
.trail .trail__who { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); color: var(--text-2); }
@container (min-width: 640px) {
    .trail li { grid-template-columns: 17rem minmax(0, 1fr) auto; align-items: baseline; }
    .trail__who { grid-column: 3; }
}
</style>
