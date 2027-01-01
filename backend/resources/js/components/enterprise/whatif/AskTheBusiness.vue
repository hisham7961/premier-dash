<script setup>
/*
 * One question about the business. Before anything is tried the question itself leads, on black: its levers with what they are now, and
 * each account, company or way of buying on a piece of its own. Once it is tried the figure that decides takes the lead, drawn from the
 * careful to the hopeful case, and the same form stands beside it as it was filled, so that one value is changed and tried again.
 * The three cases are the server's. The answer can be kept as it was seen. Nothing here changes anything in the business.
 */
import { computed, nextTick, reactive, ref, watch } from 'vue';
import CaseBlocks from './CaseBlocks.vue';
import CasesDrawn from './CasesDrawn.vue';
import LeadArea from '../../layout/LeadArea.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import LeverRows from './LeverRows.vue';
import NoteLine from '../../ui/NoteLine.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import ResourceState from '../../ResourceState.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import Stretch from '../../marks/Stretch.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import UiSwitch from '../../UiSwitch.vue';
import { bodyOf, dayOfAll, drawnOf, formOf, missingIn, withPart } from '../../../lib/enterprise/whatif.js';
import { formatDate, formatDateRange } from '../../../lib/format.js';
import { unitOf } from '../../../lib/enterprise/figures.js';
import { isAvailable } from '../../../lib/metric.js';
import { refusalsOf } from '../../../lib/refusals.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useFilterStore } from '../../../stores/filters.js';
import { glide } from '../../../lib/motion.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useResource } from '../../../composables/useResource.js';
import { whatIfModels as api } from '../../../api/whatIfModels.js';

const props = defineProps({
    model: { type: String, required: true },
    companies: { type: String, required: true },
    /** Kept ones that the question of the group may be put together from. */
    scenarios: { type: Array, default: () => [] },
    /** A kept one that this try begins with and names. */
    follows: { type: Object, default: null },
});
const emit = defineEmits(['kept']);
const { t, locale } = useI18n();
const filters = useFilterStore();
const word = (key, values) => t(`enterprise.whatif.${key}`, values);
const said = (one) => sentenceOf(one, locale.value);

const about = reactive({ of: { ...props.follows?.asked.of }, from: [...(props.follows?.asked.from ?? [])], startsOn: '' });
const days = computed(() => {
    if (props.follows) return { start: props.follows.asked.start, end: props.follows.asked.end, currency: props.follows.asked.currency };
    const { range, start, end, currency } = filters.query;

    return { ...(range === 'custom' ? { start, end } : { range }), ...(currency ? { currency } : {}) };
});
const asked = computed(() => ({ ...days.value, ...(Object.values(about.of).some(Boolean) ? { of: about.of } : {}), ...(about.from.length > 0 ? { from: about.from } : {}) }));
const question = useResource((signal) => api.question(props.model, { companies: props.companies, ...asked.value }, signal), { ready: () => true, also: () => asked.value });
const told = computed(() => question.data.value?.data ?? null);

const inHand = useNarrow();
const form = ref(null);
const hasOwnCases = ref(false);
const isBusy = ref(false);
const refused = ref([]);
const outcome = ref(null);
const partName = ref('');
const top = ref(null);
const dialog = useDialog((answer) => { if (answer?.data) emit('kept', answer.data); });

watch(() => JSON.stringify([props.model, props.companies, asked.value]), () => question.load(), { immediate: true });
watch(told, (now) => { if (now) { form.value = formOf(now, props.follows); outcome.value = null; refused.value = []; } });

const moved = computed(() => (form.value === null ? null : bodyOf(form.value, { ...asked.value, ...(about.startsOn ? { starts_on: about.startsOn } : {}) })));
// What was worked out from other values is not the answer to these.
const isOld = computed(() => outcome.value !== null && outcome.value.of !== JSON.stringify(moved.value));
const nowOfTheWhole = computed(() => Object.fromEntries(told.value.levers.map(({ key, now }) => [key, now])));
const missing = computed(() => missingIn(told.value.levers, nowOfTheWhole.value, form.value.whole));
const missingOf = (part) => missingIn(told.value.levers_of_a_part, part.now, part.values);
const valuesOf = (one, key) => { form.value[one].parts[key] ??= {}; return form.value[one].parts[key]; };
const boundsOf = (key) => { form.value.bounds[key] ??= {}; return form.value.bounds[key]; };
const hasBounds = computed(() => props.model === 'marketing_budget');
const areas = computed(() => props.scenarios.filter((one) => one.is_open && one.model !== 'group').map((one) => ({ id: one.id, name: one.name, about: `${said(one.question)} ${formatDateRange(one.starts_on, one.ends_on, locale.value)}` })));

const day = computed(() => dayOfAll([nowOfTheWhole.value, ...form.value.parts.map(({ now }) => now)]));
const drawn = computed(() => (outcome.value === null ? null : drawnOf(outcome.value.told.blocks)));
/** An answer that is not known is two lines: the form keeps the whole width under them, for what it lacks is said there. */
const isAnswered = computed(() => isAvailable(drawn.value?.middle));
const against = computed(() => outcome.value.told.blocks.find(({ key }) => key === 'against') ?? null);
/** Beside the form stand the three cases, which four columns hold; the wider tables have the whole width under both. */
const blocks = computed(() => {
    const its = outcome.value.told.blocks;
    // Where nothing could be worked out, the lead says so with its reason, and a table of the same words adds nothing.
    const isKnown = its.some(({ key, questions }) => key === 'cases' && questions.some(({ values }) => Object.values(values).some(isAvailable)));

    const beside = isKnown ? 'cases' : 'to_know';

    return { beside: its.filter(({ key }) => key === beside).map((block) => (drawn.value ? { ...block, says: null } : block)), under: its.filter((block) => ![beside, 'cases'].includes(block.key) && block !== against.value) };
});
/** The sentence of the cases is said with their figure, so the table goes without it. */
const casesSay = computed(() => said(outcome.value.told.blocks.find(({ key }) => key === 'cases')?.says));
const facts = computed(() => (isAvailable(drawn.value.middle) ? ['careful', 'hopeful'] : []).map((key) => ({ key, label: word(key), metric: drawn.value[key], kind: unitOf(drawn.value[key]) })));

/** Beside an answer stands what each part is about; many values of many parts are put away under it until somebody wants them. */
const isLong = computed(() => isAnswered.value && form.value.parts.length * told.value.levers_of_a_part.length > 12);

/** How the parts compare in what they are about, as long as each is known: a bar on each, against the longest. */
const longest = computed(() => {
    const [first] = told.value.levers_of_a_part;
    const values = form.value.parts.map(({ now }) => Number(now[first?.key]?.value ?? 0));

    return values.filter((value) => value > 0).length < 2 ? null : { key: first.key, of: Math.max(...values) };
});
const shareOf = (part) => (longest.value === null || !(Number(part.now[longest.value.key]?.value) > 0) ? null : { size: `${(Number(part.now[longest.value.key].value) / longest.value.of) * 100}%`, look: part.now[longest.value.key].state === 'estimated' ? 'open' : 'full' });

function add() {
    if (partName.value.trim() === '') return;
    form.value = withPart(form.value, partName.value.trim());
    partName.value = '';
}
const drop = (key) => { form.value = { ...form.value, parts: form.value.parts.filter((part) => part.key !== key) }; };
const take = (id, on) => { about.from = on ? [...about.from, id] : about.from.filter((one) => one !== id); };

async function run() {
    const body = moved.value;
    isBusy.value = true;
    refused.value = [];

    try {
        outcome.value = { of: JSON.stringify(body), body, told: (await api.run(props.model, props.companies, body)).data };
        await nextTick();
        top.value?.scrollIntoView?.({ block: 'start', behavior: glide() });
    } catch (error) {
        outcome.value = null;
        refused.value = refusalsOf(error, t, locale.value);
    } finally {
        isBusy.value = false;
    }
}

const keep = () => dialog.ask({
    title: word('keepTitle'), body: word('keepHow'), action: word('keep'), said: word('kept'),
    fields: [
        { key: 'name', label: word('name'), required: true }, { key: 'description', type: 'long', label: word('description') },
        { key: 'shared', type: 'choice', label: word('shared'), options: [{ value: 'no', label: word('ownNo') }, { value: 'yes', label: word('ownYes') }] },
    ],
    held: { shared: 'no' },
    send: ({ shared, ...body }) => api.keep(props.companies, { ...outcome.value.body, ...body, shared: shared === 'yes', model: props.model, ground: outcome.value.told.ground, ...(props.follows ? { follows: props.follows.id } : {}) }),
});
</script>

<template>
  <!-- Whose question it is can be changed where that of one company does not come. -->
  <div v-if="question.blocked.value && $slots.whose" class="ask__choices"><slot name="whose" /></div>
  <ResourceState :resource="question" :rows="8">
    <div v-if="told && form" ref="top" class="ask" :class="{ 'ask--told': isAnswered }">
      <!-- That an answer came is said to whoever does not see it take the lead. -->
      <p class="sr-only" aria-live="polite">{{ outcome && !isBusy ? word('result') : '' }}</p>

      <div v-if="outcome" class="ask__answer" :class="{ 'is-old': isOld }">
        <LeadArea v-if="drawn" :label="said(drawn.title)" :period="formatDateRange(outcome.told.starts_on, outcome.told.ends_on, locale)" :metric="drawn.middle" :kind="unitOf(drawn.middle)" :facts="facts" :finding="isOld ? word('changed') : isAnswered ? casesSay : null">
          <template v-if="!isOld" #acts><UiButton size="sm" @click="keep">{{ word('keep') }}</UiButton></template>
          <CasesDrawn :drawn="drawn" />
        </LeadArea>
        <CaseBlocks v-if="against" is-tried :blocks="[against]" />
      </div>

      <div class="ask__form" role="group" :aria-label="word('levers')">
        <Tile class="ask__question" :rank="outcome ? null : 'lead'" :title="outcome ? word('levers') : said(told.title)" :period="day ? word('asOf', { day: formatDate(day, locale) }) : null" :wide="12">
          <template v-if="!inHand" #acts><UiButton variant="signal" :loading="isBusy" @click="run">{{ isBusy ? word('running') : word('run') }}</UiButton></template>
          <RefusalNote v-if="!inHand" :reasons="refused" />
          <p v-if="!outcome" class="ask__about">{{ said(told.about) }}</p>
          <p v-if="follows" class="ask__about">{{ word('followsOn', { name: follows.name }) }}</p>
          <div v-if="$slots.whose || told.choices.some(({ options }) => options.length > 1)" class="ask__choices">
            <slot name="whose" />
            <template v-for="choice in told.choices" :key="choice.key">
              <SegmentedTabs v-if="choice.options.length > 1 && choice.options.length < 4" :model-value="choice.value ?? ''" :aria-label="said(choice.title)" :options="choice.options.map((one) => ({ value: one.value, label: said(one.title) || one.title }))" @update:model-value="(value) => { about.of = { ...about.of, [choice.key]: value }; }" />
              <UiField v-else-if="choice.options.length > 1" :label="said(choice.title)">
                <UiSelect :model-value="choice.value" :options="choice.options.map((one) => ({ value: one.value, label: said(one.title) || one.title }))" @update:model-value="(value) => { about.of = { ...about.of, [choice.key]: value }; }" />
              </UiField>
            </template>
          </div>
          <LeverRows v-if="told.levers.length > 0" :levers="told.levers" :now="nowOfTheWhole" :middle="form.whole" :careful="hasOwnCases ? form.careful.whole : null" :hopeful="hasOwnCases ? form.hopeful.whole : null" :currency="told.currency" :missing="refused.length > 0 ? missing : []" :called="said(told.title)" :day="day" />
          <p class="ask__how">{{ word('leversHow') }}</p>
        </Tile>

        <div v-if="form.parts.length > 0 || told.adds_parts || (told.takes_scenarios && areas.length > 0)" class="ask__parts" :class="{ 'is-one': form.parts.length === 1 && !told.adds_parts }">
          <Tile v-for="part in form.parts" :key="part.key" :title="part.name" :period="part.isOwn ? word('added') : null" :wide="12">
            <template v-if="part.isOwn" #acts><UiButton variant="ghost" size="sm" @click="drop(part.key)">{{ word('removePart') }}</UiButton></template>
            <LeverRows :levers="told.levers_of_a_part" :now="part.now" :middle="part.values" :careful="hasOwnCases ? valuesOf('careful', part.key) : null" :hopeful="hasOwnCases ? valuesOf('hopeful', part.key) : null" :currency="told.currency" :missing="refused.length > 0 ? missingOf(part) : []" :called="part.name" :day="day" :after="isLong ? outcome : null">
              <template v-if="hasBounds" #rest>
                <div class="ask__bounds"><UiField v-for="end in ['least', 'most']" :key="end" :label="word(end)"><UiInput v-model="boundsOf(part.key)[end]" inputmode="decimal" numeric /></UiField></div>
              </template>
              <template v-if="shareOf(part)" #lead><Stretch class="ask__share" hue="violet" :look="shareOf(part).look" :style="{ inlineSize: shareOf(part).size }" /></template>
            </LeverRows>
          </Tile>
          <Tile v-if="told.takes_scenarios && areas.length > 0" :title="word('from')" :wide="12">
            <p class="ask__about">{{ word('fromHow') }}</p>
            <ul class="ask__areas">
              <li v-for="one in areas" :key="one.id"><label><input type="checkbox" :checked="about.from.includes(one.id)" @change="take(one.id, $event.target.checked)"> <span><bdi>{{ one.name }}</bdi> <small>{{ one.about }}</small></span></label></li>
            </ul>
          </Tile>
        </div>

        <div class="ask__aside">
          <div v-if="told.adds_parts" class="ask__add">
            <UiField :label="`${word('addPart')}: ${said(told.part)}`"><UiInput v-model="partName" :placeholder="word('partName')" @keydown.enter.prevent="add" /></UiField>
            <UiButton :disabled="partName.trim() === ''" @click="add">{{ word('addPart') }}</UiButton>
          </div>
          <details class="ask__settings">
            <summary>{{ word('settings') }}</summary>
            <div class="ask__bounds">
              <UiField :label="word('startsOn')"><UiInput v-model="about.startsOn" type="date" /></UiField>
              <UiField :label="word('by')"><UiInput v-model="form.by" /></UiField>
            </div>
            <UiSwitch v-model="hasOwnCases" :label="word('ownCases')" />
            <small v-if="hasOwnCases">{{ word('ownCasesHow') }}</small>
          </details>
        </div>

        <!-- In a hand the act stays in sight however long the form is, and what was refused stands over it. -->
        <div v-if="inHand" class="ask__acts">
          <RefusalNote :reasons="refused" />
          <UiButton variant="signal" :loading="isBusy" @click="run">{{ isBusy ? word('running') : word('run') }}</UiButton>
        </div>
      </div>

      <div v-if="outcome" class="ask__rest" :class="{ 'is-old': isOld }">
        <CaseBlocks is-tried :blocks="blocks.beside" />
      </div>
      <div v-if="outcome" class="ask__more" :class="{ 'is-old': isOld }">
        <CaseBlocks is-tried :blocks="blocks.under" />
        <p class="ask__method">{{ said(outcome.told.method) }}</p>
      </div>

      <NoteLine v-if="told.notes.length > 0 && !outcome" class="ask__notes" :notes="told.notes.map((one, at) => (at === 0 ? `${word('days')}: ${said(one)}` : said(one)))" />
      <LegalDialog :dialog="dialog" />
    </div>
  </ResourceState>
</template>

<style scoped>
/* Columns and no grids: a piece asks for its share of twelve columns, and would make them here. */
.ask, .ask__form, .ask__answer, .ask__rest, .ask__more, .ask__parts { display: flex; flex-direction: column; gap: var(--frame-gap); min-inline-size: 0; }
.ask { scroll-margin-block-start: calc(var(--frame-bar) + var(--space-3)); }
.ask__question { --control-ground: var(--up); }
.ask__about, .ask__method, .ask__how { margin: 0; line-height: var(--leading-body); }
.ask__about { max-inline-size: 76ch; font-size: var(--type-1); color: var(--text-2); }
.ask__how { margin-block-start: var(--space-4); }
.ask__how, .ask__method, .ask__areas small, .ask__settings small { font-size: var(--type-0); color: var(--text-3); }
.ask__choices { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-3) var(--space-5); margin-block-start: var(--space-3); }
.ask__choices :deep(.field) { flex: 0 1 340px; min-inline-size: 0; }
.ask__question :deep(.levers) { margin-block-start: var(--space-4); }
.ask__share { grid-column: 1 / -1; block-size: 10px; min-inline-size: 10px; }
.ask__bounds, .ask__add { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-3); }
.ask__bounds > * { flex: 1 1 140px; max-inline-size: 280px; }
.ask__add > :first-child { flex: 1 1 200px; max-inline-size: 280px; }
.tile .ask__bounds { margin-block-start: var(--space-4); }
.ask__aside { display: flex; flex-wrap: wrap; align-items: start; justify-content: space-between; gap: var(--space-4) var(--space-6); padding-inline: var(--space-4); }
.ask__settings { flex: 1 1 280px; max-inline-size: 580px; }
.ask__settings summary { min-block-size: var(--frame-touch); align-content: center; font-size: var(--type-1); font-weight: var(--weight-name); cursor: pointer; }
.ask__settings small { display: block; margin-block-start: var(--space-2); }
.ask__settings[open] > .ask__bounds { margin-block: var(--space-2) var(--space-3); }
.ask__areas { display: grid; gap: var(--space-2); margin: var(--space-3) 0 0; padding: 0; list-style: none; }
.ask__areas label { display: flex; gap: var(--space-2); align-items: baseline; min-block-size: 28px; }
.ask__acts { position: sticky; inset-block-end: var(--space-3); z-index: 4; display: grid; justify-items: start; gap: var(--space-2); inline-size: fit-content; max-inline-size: 100%; align-self: center; padding: var(--space-2); border-radius: var(--corner-tile); background: var(--float); }
.is-old :deep(.area__figure), .is-old :deep(.area__facts), .is-old :deep(.area__drawing), :is(.ask__rest, .ask__more).is-old { opacity: .55; }
@media (min-width: 900px) { .ask:not(.ask--told) .ask__parts:not(.is-one) { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr)); } }
/* The answer and the form beside each other; what stands under the answer begins where it ends, however long the form is. */
.ask__parts > .tile { grid-column: auto; }
@media (min-width: 1100px) {
    .ask--told { display: grid; align-items: start; grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); grid-template-rows: auto 1fr auto; }
    .ask--told > .ask__answer { grid-area: 1 / 1; }
    .ask--told > .ask__form { grid-area: 1 / 2 / 3 / 3; }
    .ask--told > .ask__rest { grid-area: 2 / 1; }
    .ask--told > .ask__more { grid-area: 3 / 1 / 4 / 3; }
}
</style>
