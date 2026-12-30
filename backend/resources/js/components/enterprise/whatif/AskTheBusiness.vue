<script setup>
/*
 * One question about the business: what the facts say, what somebody moves, and the three cases beside each other as
 * the server worked them out. It can be kept as it was seen. Nothing here changes anything in the business.
 *
 * What came of it stands over the form once there is any, and the reader is taken to it; the form under it stays as it
 * was filled, so that one figure is changed and tried again.
 */
import { computed, nextTick, reactive, ref, watch } from 'vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import LeverRows from './LeverRows.vue';
import NoteLine from '../../ui/NoteLine.vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import ResourceState from '../../ResourceState.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import UiSwitch from '../../UiSwitch.vue';
import ViewBlock from '../ViewBlock.vue';
import { bodyOf, formOf, missingIn, withPart } from '../../../lib/enterprise/whatif.js';
import { formatDateRange } from '../../../lib/format.js';
import { refusalsOf } from '../../../lib/refusals.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useFilterStore } from '../../../stores/filters.js';
import { motionAllowed } from '../../../lib/motion.js';
import { useI18n } from '../../../i18n/index.js';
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

const form = ref(null);
const hasOwnCases = ref(false);
const isBusy = ref(false);
const refused = ref([]);
const outcome = ref(null);
const partName = ref('');
const answer = ref(null);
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
        answer.value?.scrollIntoView?.({ block: 'start', behavior: motionAllowed() ? 'smooth' : 'auto' });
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
  <ResourceState :resource="question" :rows="8">
    <div v-if="told && form" class="ask">
      <p class="ask__about">{{ said(told.about) }}<template v-if="follows">{{ ' ' }}{{ word('followsOn', { name: follows.name }) }}</template></p>

      <div v-for="choice in told.choices" :key="choice.key" class="ask__choice">
        <SegmentedTabs v-if="choice.options.length > 1 && choice.options.length < 4" :model-value="choice.value ?? ''" :aria-label="said(choice.title)" :options="choice.options.map((one) => ({ value: one.value, label: said(one.title) || one.title }))" @update:model-value="(value) => { about.of = { ...about.of, [choice.key]: value }; }" />
        <UiField v-else-if="choice.options.length > 1" :label="said(choice.title)">
          <UiSelect :model-value="choice.value" :options="choice.options.map((one) => ({ value: one.value, label: said(one.title) || one.title }))" @update:model-value="(value) => { about.of = { ...about.of, [choice.key]: value }; }" />
        </UiField>
      </div>

      <!-- That an answer came is said to whoever does not see it stand above the form. -->
      <p class="sr-only" aria-live="polite">{{ outcome && !isBusy ? word('result') : '' }}</p>
      <section v-if="outcome" ref="answer" class="ask__result" :class="{ 'ask__result--old': isOld }" :aria-label="word('result')">
        <header class="ask__head">
          <h2>{{ word('result') }}</h2>
          <span class="ask__added">{{ formatDateRange(outcome.told.starts_on, outcome.told.ends_on, locale) }}</span>
          <UiButton v-if="!isOld" size="sm" @click="keep">{{ word('keep') }}</UiButton>
        </header>
        <ViewBlock v-for="block in outcome.told.blocks" :key="block.key" :block="block" />
        <p class="ask__method">{{ said(outcome.told.method) }}</p>
      </section>
      <Sheet v-if="told.takes_scenarios && areas.length > 0" :title="word('from')" :notes="[word('fromHow')]"><SheetPart>
        <ul class="ask__areas">
          <li v-for="one in areas" :key="one.id"><label><input type="checkbox" :checked="about.from.includes(one.id)" @change="take(one.id, $event.target.checked)"> <span><bdi>{{ one.name }}</bdi> <small>{{ one.about }}</small></span></label></li>
        </ul>
      </SheetPart></Sheet>

      <Sheet :title="word('levers')" :notes="[word('leversHow')]"><SheetPart>
        <div class="ask__form">
          <LeverRows v-if="told.levers.length > 0" :levers="told.levers" :now="nowOfTheWhole" :middle="form.whole" :careful="hasOwnCases ? form.careful.whole : null" :hopeful="hasOwnCases ? form.hopeful.whole : null" :currency="told.currency" :missing="refused.length > 0 ? missing : []" :called="said(told.title)" />
          <section v-for="part in form.parts" :key="part.key" class="ask__part">
            <header class="ask__head">
              <h3><bdi>{{ part.name }}</bdi></h3>
              <span v-if="part.isOwn" class="ask__added">{{ word('added') }}</span>
              <UiButton v-if="part.isOwn" variant="ghost" size="sm" @click="drop(part.key)">{{ word('removePart') }}</UiButton>
            </header>
            <LeverRows :levers="told.levers_of_a_part" :now="part.now" :middle="part.values" :careful="hasOwnCases ? valuesOf('careful', part.key) : null" :hopeful="hasOwnCases ? valuesOf('hopeful', part.key) : null" :currency="told.currency" :missing="refused.length > 0 ? missingOf(part) : []" :called="part.name" />
            <div v-if="hasBounds" class="ask__bounds">
              <UiField v-for="end in ['least', 'most']" :key="end" :label="word(end)"><UiInput v-model="boundsOf(part.key)[end]" inputmode="decimal" numeric /></UiField>
            </div>
          </section>
          <div v-if="told.adds_parts" class="ask__add">
            <UiField :label="`${word('addPart')}: ${said(told.part)}`"><UiInput v-model="partName" :placeholder="word('partName')" @keydown.enter.prevent="add" /></UiField>
            <UiButton :disabled="partName.trim() === ''" @click="add">{{ word('addPart') }}</UiButton>
          </div>
          <div class="ask__own">
            <UiSwitch v-model="hasOwnCases" :label="word('ownCases')" />
            <small v-if="hasOwnCases">{{ word('ownCasesHow') }}</small>
          </div>
          <div class="ask__bounds">
            <UiField :label="word('startsOn')"><UiInput v-model="about.startsOn" type="date" /></UiField>
            <UiField :label="word('by')"><UiInput v-model="form.by" /></UiField>
          </div>
        </div>
        <RefusalNote :reasons="refused" class="ask__refused" />
        <div class="ask__acts"><UiButton variant="primary" :loading="isBusy" @click="run">{{ isBusy ? word('running') : word('run') }}</UiButton></div>
      </SheetPart></Sheet>

      <NoteLine v-if="told.notes.length > 0 && !outcome" :notes="[word('days'), ...told.notes.map(said)].map((one, at) => (at === 0 ? `${one}:` : one))" />
      <LegalDialog :dialog="dialog" />
    </div>
  </ResourceState>
</template>

<style scoped>
.ask { display: grid; gap: var(--space-4); }
.ask__about, .ask__method { margin: 0; line-height: var(--leading-body); }
.ask__method, .ask__added, .ask__areas small, .ask__own small { font-size: var(--type-1); color: var(--text-3); }
.ask__form { display: grid; gap: var(--space-6); container-type: inline-size; }
.ask__part { display: grid; gap: var(--space-4); padding-block-start: var(--space-4); }
.ask__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.ask__head h2, .ask__head h3 { margin: 0; }
.ask__head h2 { font-size: var(--type-3); }
.ask__head h3 { font-size: var(--type-2); }
.ask__bounds, .ask__add { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-3); }
.ask__bounds > * { flex: 1 1 200px; max-inline-size: 280px; }
.ask__own { display: grid; gap: var(--space-1); }
.ask__areas { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.ask__areas label { display: flex; gap: var(--space-2); align-items: baseline; min-block-size: 28px; }
.ask__acts { margin-block-start: var(--space-4); }
.ask__refused { margin-block-start: var(--space-3); }
/* A column and no grid: a block of a view asks for twelve columns, and would make them here, the head one of them. */
.ask__result { display: flex; flex-direction: column; gap: var(--space-4); min-inline-size: 0; scroll-margin-block-start: var(--space-8); }
.ask__result--old { opacity: .55; }
</style>
