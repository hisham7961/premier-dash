<script setup>
/*
 * One question about the company. What was found already is asked first as "is it so?", and a box to
 * write in is there only for what nobody has said. It can be left open and come back to. It has no ground of its own: it is said on the piece that leads the page.
 */
import { computed } from 'vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import PlainForm from '../../legal/PlainForm.vue';
import ProposalList from './ProposalList.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import { REGISTERS } from '../../../lib/strategy/know.js';
import { formatFacts } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAct } from '../../../composables/useAct.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useKnow } from '../../../composables/useKnow.js';
import { useRegisterForms } from '../../../composables/useRegisterForms.js';
import { useStatementForm } from '../../../composables/useStatementForm.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({
    /** One of `questions`: `{ section, key, ask, why, needed, unknown_key, waiting, state }`. */
    question: { type: Object, required: true },
    /** Whether another one follows. */
    hasNext: { type: Boolean, default: false },
});
const emit = defineEmits(['next', 'changed']);
const { t, locale } = useI18n();
const know = useKnow();
const api = useStrategyApi();
const forms = useRegisterForms(know);
const statements = useStatementForm(know);
const { busy, refusals, run } = useAct();
const word = (key, more) => t(`strategy.know.onboarding.${key}`, more);

const WORDS = ['alias', 'keyword'];
const register = computed(() => REGISTERS[props.question.section] ?? null);
const path = computed(() => register.value?.path ?? '/facts');
const isMine = (row) => {
    const { section, key } = props.question;
    if (section === 'assets' || section === 'aliases') return WORDS.includes(row.kind) === (section === 'aliases');

    return register.value !== null || key === null || row.key === key || row.key.startsWith(`${key}-`);
};
/** What is said already and what waits, for this question alone. */
const said = useStrategyResource(async (ask) => {
    const of = register.value ? {} : { section: props.question.section };
    const [proposed, confirmed] = await Promise.all(['proposed', 'confirmed'].map((state) => ask(path.value, { state, ...of })));

    return { data: { proposed: proposed.data.filter(isMine), confirmed: confirmed.data.filter(isMine) } };
}, { also: () => [props.question.section, props.question.key] });

function again() { said.load(); emit('changed'); }
const dialog = useDialog(again);

const confirmed = computed(() => (said.data.value?.data.confirmed ?? []).map((one) => {
    if (register.value) return { key: one.id, name: one.address ?? inLocale(one, 'name', locale.value) };
    const words = know.wordsOf(one);

    return { key: one.id, to: `/strategy/knowledge?fact=${one.id}`, name: words.text ?? t('strategy.parts.notKnown'), about: [formatFacts([words.title, ...words.notes], locale.value)] };
}));
const id = computed(() => `${props.question.section}|${props.question.key ?? ''}`);
/** A part that can hold several takes another. What there is one of is corrected where it stands. */
const takesOne = computed(() => props.question.key !== null);
const asks = computed(() => know.may.value.profile && register.value === null && !(takesOne.value && ['done', 'to_confirm'].includes(props.question.state)));
const form = computed(() => statements.about({ section: props.question.section, key: props.question.key }));
const mayEnter = computed(() => (['assets', 'aliases'].includes(props.question.section) ? know.may.value.assets : know.may.value.profile));
const enter = () => dialog.ask({ brands: forms.addBrand, offers: forms.addOffer(), assets: forms.addAsset(), aliases: forms.addAsset({ what: 'word' }) }[props.question.section]);

function answered() {
    again();
    if (takesOne.value) emit('next');
}
async function nobodyKnows() {
    if (await run(() => api.post('/facts', { section: props.question.section, key: props.question.unknown_key, is_unknown: true }))) { emit('changed'); emit('next'); }
}
</script>

<template>
  <section class="question" :class="{ 'question--one': said.data.value?.data.proposed.length === 1 }">
    <p class="question__part">{{ know.nameOf('sections', question.section) }}</p>
    <h2>{{ sentenceOf(question.ask, locale) }}</h2>
    <p class="question__why">{{ sentenceOf(question.why, locale) }}</p>
    <ResourceState :resource="said" :rows="3">
      <div v-if="said.data.value" class="question__parts">
        <div v-if="confirmed.length > 0"><h3>{{ word('saidAlready') }}</h3><RowList :rows="confirmed.slice(0, 5)" /><p v-if="confirmed.length > 5" class="way"><router-link :to="register?.page ?? '/strategy/knowledge'">{{ word('seeAll') }}</router-link></p></div>
        <div v-if="said.data.value.data.proposed.length > 0"><h3>{{ word('isItSo') }}</h3><ProposalList :rows="said.data.value.data.proposed" :path="path" :may="mayEnter" @decided="again" /></div>
        <p v-if="question.state === 'not_known'" class="question__why">{{ word('notKnown') }}</p>
        <div v-if="asks">
          <h3>{{ word(takesOne || confirmed.length === 0 ? 'answer' : 'another') }}</h3>
          <PlainForm :action="word('save')" :fields="form.fields" :send="form.send" :said="t('strategy.know.form.added')" :about="id" @done="answered" />
        </div>
        <div v-if="register && mayEnter" class="ways"><UiButton size="sm" :loading="dialog.opening.value !== null" @click="enter">{{ word(`enter.${question.section}`) }}</UiButton><router-link :to="register.page">{{ word('toRegister') }}</router-link></div>
        <p v-if="!mayEnter" class="question__why">{{ word('mayNot') }}</p>
      </div>
    </ResourceState>
    <RefusalNote :reasons="refusals" />
    <footer>
      <UiButton v-if="know.may.value.profile && question.unknown_key && ['to_answer', 'to_confirm'].includes(question.state)" size="sm" variant="ghost" :loading="busy" @click="nobodyKnows">{{ word('nobody') }}</UiButton>
      <UiButton v-if="hasNext" size="sm" :variant="question.state === 'done' ? 'primary' : 'secondary'" @click="$emit('next')">{{ word(question.state === 'done' ? 'next' : 'later') }}</UiButton>
    </footer>
    <LegalDialog :dialog="dialog" />
  </section>
</template>

<style scoped>
/* What was found lies between the question and what else can be said to it, and one alone is read as large as an answer. */
.question { --box-inset: 0px; --box-ground: transparent; --table-inset: 0px; --table-ground: transparent; display: flex; flex-direction: column; gap: var(--space-4); min-width: 0; }
.question h2 { max-width: 40rem; margin: calc(-1 * var(--space-3)) 0 0; font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-lead); text-wrap: balance; color: var(--text); }
.question h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--text-3); }
.question__part, .question__why { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.question__why { max-width: 46rem; }
.question__parts { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); min-width: 0; }
.question footer { margin-block-start: auto; display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-2); padding-block-start: var(--space-2); }
.question footer:not(:has(button)) { display: none; }
.ways { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); }
.ways a, .way a { font-size: var(--type-1); font-weight: 500; color: var(--text); text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 0.3em; }
.way { margin: var(--space-2) 0 0; }
.question--one .proposals :deep(.rows__text) { flex-basis: 100%; }
.question--one .proposals :deep(.rows__name) { font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
.question--one .proposals :deep(.rows__acts) { margin-block-start: var(--space-3); }
@media (max-width: 40rem) { .question h2 { font-size: var(--type-4); } }
</style>
