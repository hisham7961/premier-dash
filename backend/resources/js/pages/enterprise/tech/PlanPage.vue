<script setup>
/*
 * One plan of a project. What of it stands, what does nobody know, and what can I say of it now? Every item is a house in one line, as wide as it
 * weighs and as high as the steps it has to come through, under the figure they come to. Beside it on lime stands what waits for somebody: the yes
 * of a second person, or an item nobody has said was seen at work. Who wrote the plan and why stands under that, and under both the items one
 * by one, with what shows each.
 */
import { computed, nextTick, ref } from 'vue';
import { useRoute } from 'vue-router';
import ApprovalsLink from '../../../components/enterprise/ApprovalsLink.vue';
import DropMenu from '../../../components/ui/DropMenu.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FactList from '../../../components/legal/FactList.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import Skyline from '../../../components/marks/Skyline.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiIcon from '../../../components/UiIcon.vue';
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import { amidLine, asWritten, calledBy, inOneLine } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { glide } from '../../../lib/motion.js';
import { onSignal } from '../../../lib/signal.js';
import { useApprovalsWay } from '../../../composables/useApprovalsWay.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useTechnologyWords } from '../../../lib/enterprise/technology.js';

const route = useRoute();
const { locale } = useI18n();
const { word, say, day, signed, shownAs } = useTechnologyWords();
const api = useEnterpriseApi();
const at = computed(() => `/project-plans/${route.params.plan}`);
const answer = useEnterpriseResource((ask) => ask(at.value));
const plan = computed(() => answer.data.value?.data);
const items = computed(() => plan.value?.items ?? []);
const mayAct = computed(() => Boolean(answer.data.value?.meta?.may_propose && plan.value?.state.value === 'holds'));
const line = (parts) => inOneLine(parts.filter(Boolean), locale.value);
const nameOf = (one) => `${one.code} ${one.title}`;

/* Each step is one of four: shown, followed from the days, not there yet, or not told. */
const KINDS = ['shown', 'inferred', 'not', 'untold'];
const LOOKS = { shown: 'full', inferred: 'open', not: 'empty', untold: 'unknown' };
const kindOf = ({ is_shown: isShown, is_inferred: isInferred }) => (isShown === null ? 'untold' : !isShown ? 'not' : isInferred ? 'inferred' : 'shown');
/** The steps of an item in words, those of one kind together. */
const stepsOf = (one) => KINDS.map((kind) => [kind, one.steps.filter((step) => kindOf(step) === kind)]).filter(([, its]) => its.length > 0)
    .map(([kind, its]) => word('stepsAs', { state: word(`stepWords.${kind}`), steps: line(its.map(({ title }) => say(title))) }));
const doneAs = (one) => word(one.is_done === null ? 'isUntold' : one.is_done ? 'isDone' : 'isOpen');
const floors = computed(() => (items.value[0]?.steps ?? []).map(({ key, title }) => ({ key, name: say(title) })));
const houses = computed(() => items.value.map((one) => ({
    key: one.id, name: one.code, weight: one.weight, says: [asWritten(nameOf(one)), doneAs(one), ...stepsOf(one)].join('. '),
    floors: one.steps.slice(0, one.steps.findIndex(({ key }) => key === one.needs.value) + 1).map((step) => LOOKS[kindOf(step)]),
})));

/** Where every item stands at the same steps they are said once under all of them. */
const stepsOfAll = computed(() => { const [first, ...rest] = items.value.map((one) => stepsOf(one).join('. ')); return rest.length > 0 && rest.every((one) => one === first) ? first : null; });

const TONES = { true: 'positive', false: 'warning' };
const pressed = ref(null);
const rows = computed(() => items.value.map((one) => ({
    key: one.id, id: `item-${one.id}`, marked: pressed.value === one.id, one, name: nameOf(one), state: doneAs(one), tone: TONES[one.is_done] ?? 'neutral',
    about: [
        line([word('doneAt', { step: say(one.needs.title) }), amidLine(word('weightOf', { n: formatNumber(one.weight, { locale: locale.value }) }))]),
        stepsOfAll.value ? null : stepsOf(one).join('. '), one.shown_by.length > 0 ? word('shownWith', { what: line(one.shown_by.map(shownAs)) }) : null,
        one.seen ? word('seenBy', { name: one.seen.by, day: day(one.seen.at), how: one.seen.how }) : null,
    ],
})));
function press(key) {
    pressed.value = key;

    return nextTick(() => document.getElementById(`item-${key}`)?.scrollIntoView?.({ block: 'nearest', behavior: glide() }));
}

/* What waits: a yes, or what only somebody who saw it can say, or what the plan never named. */
const way = useApprovalsWay();
/** So many of them are named beside the drawing. All of them stand under it. */
const MOST = 3;
const unseen = computed(() => (plan.value?.state.value === 'holds' ? items.value.filter((one) => one.needs.value === 'seen' && !one.seen && !one.is_done) : []));
const unnamed = computed(() => (plan.value?.state.value === 'holds' ? items.value.filter((one) => one.shown_by.length === 0 && !one.is_done) : []));
/** Nothing would ever show these, whatever becomes of the plan: whoever answers it is told before it holds. */
const nameless = computed(() => items.value.filter((one) => one.shown_by.length === 0));
const waits = computed(() => (plan.value?.approval_id ? 'answer' : unseen.value.length > 0 ? 'seen' : unnamed.value.length > 0 ? 'named' : null));
const facts = computed(() => [
    { key: 'why', label: word('why'), value: plan.value.why }, { key: 'version', label: word('state'), value: line([say(plan.value.state.title), word('version', { n: plan.value.version })]), sentence: true },
    { key: 'since', label: word('days'), value: line([plan.value.since ? word('sinceDay', { day: day(plan.value.since) }) : null, plan.value.until ? word('untilDay', { day: day(plan.value.until) }) : null]), sentence: true },
    { key: 'signed', label: word('people'), value: signed(plan.value), sentence: true },
]);

const dialog = useDialog(answer.load);
const end = () => dialog.ask({ title: word('endTitle'), about: plan.value.name, note: plan.value.project.name, action: word('end'), body: word('endPlanMeans'), said: word('ended'), fields: [], send: () => api.post(`${at.value}/end`, {}) });
const see = (one) => dialog.ask({ title: word('seenTitle'), about: nameOf(one), note: word('doneAt', { step: say(one.needs.title) }), action: word('seenAct'), body: word('seenMeans'), said: word('seenSaid'), fields: [{ key: 'how', type: 'long', label: word('how'), hint: word('howHint'), required: true, wide: true }], send: (typed) => api.post(`${at.value}/items/${one.id}/seen`, typed) });
const calledAt = (one) => calledBy(word('seenAct'), `${word('seenAct')}: ${asWritten(one.code)}`);
</script>

<template>
  <EnterprisePage :title="plan?.name ?? word('pages.plan')" :subtitle="plan ? line([plan.project.name, say(plan.state.title)]) : null">
    <template v-if="mayAct" #actions>
      <DropMenu :label="calledBy(word('moreActs'), plan.name)">
        <template #opener>{{ word('moreActs') }}<UiIcon name="down" :size="14" /></template>
        <button type="button" @click="end">{{ word('end') }}</button>
      </DropMenu>
    </template>
    <ResourceState :resource="answer" page>
      <template #coming="{ state, again }"><PageComing :state="state" form="step" :wide="8" :rows="[390]" @retry="again" /></template>
      <Gripping form="step" stacked :wide="waits ? 8 : 12" :rows="waits === 'answer' ? [390, 0] : [230, 150]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('built')" :wide="12" :grips="grips">
            <p class="far"><ViewFigure :metric="plan.progress" /></p>
            <p v-if="plan.progress?.basis" class="basis">{{ say({ text: plan.progress.basis, text_ar: plan.progress.basis_ar }) }}</p>
            <Skyline class="sky" :floors="floors" :houses="houses" :chosen="pressed" :label="word('built')" @press="press" />
          </Tile>
        </template>
        <template v-if="waits" #beside="{ grips }">
          <Tile v-if="waits === 'answer'" v-bind="onSignal(way !== null)" class="waits" :title="say(plan.state.title)" :wide="12" :grips="grips">
            <p class="waits__why" dir="auto">{{ plan.why }}</p>
            <p>{{ signed(plan) }}</p>
            <p>{{ word('version', { n: plan.version }) }}</p>
            <div class="acts"><ApprovalsLink act /></div>
          </Tile>
          <Tile v-else-if="waits === 'seen'" v-bind="onSignal(mayAct)" class="waits" :title="word('nextUnseen')" :wide="12" :grips="grips">
            <ul>
              <li v-for="one in unseen.slice(0, MOST)" :key="one.id">
                <p class="waits__name"><bdi>{{ one.title }}</bdi></p>
                <UiButton v-if="mayAct" :variant="unseen.length === 1 ? 'primary' : 'secondary'" :size="unseen.length === 1 ? 'md' : 'sm'" :aria-label="calledAt(one)" @click="see(one)">{{ word('seenAct') }}</UiButton>
              </li>
            </ul>
            <p v-if="unseen.length > MOST">{{ word('andMore', { n: formatNumber(unseen.length - MOST, { locale }) }) }}</p>
            <p class="waits__foot">{{ word('seenMeans') }}</p>
          </Tile>
          <Tile v-else class="waits" :title="word('nothingNamed')" :wide="12" :grips="grips">
            <ul><li v-for="one in unnamed.slice(0, MOST)" :key="one.id"><p class="waits__name"><bdi>{{ one.title }}</bdi></p></li></ul>
            <p v-if="unnamed.length > MOST">{{ word('andMore', { n: formatNumber(unnamed.length - MOST, { locale }) }) }}</p>
            <p class="waits__foot">{{ word('nothingNamedMeans') }}</p>
          </Tile>
        </template>
        <template v-if="waits !== 'answer'" #default><Tile :title="word('ofPlan')" :wide="12"><FactList class="facts" :facts="facts" /></Tile></template>
      </Gripping>
      <Tile class="under" :title="word('items')" :wide="12">
        <RowList :rows="rows" bare>
          <template v-if="mayAct" #acts="{ row }"><UiButton v-if="!row.one.seen" size="sm" variant="secondary" :aria-label="calledAt(row.one)" @click="see(row.one)">{{ word('seenAct') }}</UiButton></template>
        </RowList>
        <p v-if="stepsOfAll" class="unnamed">{{ word('atEveryItem', { steps: stepsOfAll }) }}</p>
        <p v-if="nameless.length > 0" class="unnamed">{{ word('nothingShowsAt', { items: line(nameless.map(({ code }) => code)) }) }}</p>
      </Tile>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.far { margin: var(--space-3) 0 0; font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.basis { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.sky { margin-block-start: auto; padding-block-start: var(--space-5); }
.waits p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.waits .waits__why { margin-block: var(--space-4) var(--space-3); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.waits ul { display: grid; gap: var(--space-4); margin: var(--space-4) 0; padding: 0; list-style: none; }
.waits li { display: grid; justify-items: start; gap: var(--space-3); }
.waits .waits__name { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.waits .waits__foot { margin-block-start: auto; }
.acts { margin-block-start: auto; padding-block-start: var(--space-4); }
.under { margin-block-start: var(--space-4); }
.unnamed { margin: var(--space-4) 0 0; font-size: var(--type-1); color: var(--text-2); }
.facts { margin-block-start: var(--space-3); }
@media (max-width: 640px) { .far { font-size: var(--type-5); } }
</style>
