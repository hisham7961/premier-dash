<script setup>
/*
 * Writing the clauses of a template or a draft: in order, in the languages of the text, and the rule
 * one rests on where it rests on one.
 *
 * It saves a version and overwrites none. If somebody saved another meanwhile the server says so,
 * and what was typed here stays on screen.
 */
import { computed, nextTick, ref } from 'vue';
import RefusalNote from '../RefusalNote.vue';
import TwoLanguages from '../TwoLanguages.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import UiTextArea from '../../UiTextArea.vue';
import { blankClause, isChanged, openedForWriting, writtenOut } from '../../../lib/contractTexts.js';
import { contractTexts as api } from '../../../api/endpoints.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { moved } from '../../../lib/letterWriting.js';
import { named } from '../../../lib/legalWords.js';
import { useAct } from '../../../composables/useAct.js';
import { useResource } from '../../../composables/useResource.js';
import { useUnsaved } from '../../../composables/useUnsaved.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The text with the version these words start from. */
    text: { type: Object, required: true },
});
const emit = defineEmits(['close', 'changed']);

const { t, locale } = useI18n();
const { busy, refusals, run } = useAct();
const word = (key, values) => t(`legal.contractText.writing.${key}`, values);

const opened = openedForWriting(props.text.clauses);
const clauses = ref(openedForWriting(props.text.clauses));
const basedOn = props.text.version;

const changed = computed(() => isChanged(opened, clauses.value));
const mayLeave = useUnsaved(() => changed.value && !busy.value);

/** The places that fill themselves, which only a template has to name. */
const vocabulary = useResource((signal) => api.words(signal), { immediate: props.text.kind === 'template' });
const places = computed(() => (vocabulary.data.value?.data.places ?? []).map((place) => `[${inLocale(place, 'name', props.text.language === 'both' ? locale.value : props.text.language)}]`));

const rules = computed(() => {
    const offered = props.text.rules.map((rule) => ({ value: String(rule.rule_version_id), label: t('legal.contractText.versionOf', { title: inLocale(rule, 'title', locale.value), n: rule.version }) }));
    // One that is no longer in force stays named until somebody takes it off the clause.
    const old = props.text.clauses.map(({ rests_on: rule }) => rule).filter((rule) => rule && !rule.in_force)
        .map((rule) => ({ value: String(rule.rule_version_id), label: `${inLocale(rule, 'title', locale.value)} (${t('legal.contractText.clause.noLongerInForce')})` }));

    return [...offered, ...old];
});

const nth = (at) => word('clause', { n: formatNumber(at + 1, { locale: locale.value }) });
const list = ref(null);

async function add() {
    clauses.value = [...clauses.value, blankClause()];
    await nextTick();
    list.value?.lastElementChild?.querySelector?.('input')?.focus();
}
const remove = (at) => { clauses.value = clauses.value.filter((_, index) => index !== at); };
const shift = (at, by) => { clauses.value = moved(clauses.value, at, by); };

const save = () => run(async () => emit('changed', await api.act(props.text.legal_entity_id, props.text.id, 'versions', { based_on_version: basedOn, clauses: writtenOut(clauses.value) })));
async function leave() {
    if (await mayLeave()) emit('close');
}

const one = computed(() => (props.text.language === 'ar' ? { heading: 'heading_ar', words: 'text_ar', direction: 'rtl' } : { heading: 'heading', words: 'text', direction: 'ltr' }));
</script>

<template>
  <form class="writing" @submit.prevent>
    <p v-if="text.state === 'awaiting_approval'" class="writing__note">{{ word('waits') }}</p>
    <p v-else-if="text.state === 'approved'" class="writing__note">{{ word(text.kind === 'draft' ? 'approved' : 'approvedTemplate') }}</p>
    <p v-if="places.length > 0" class="writing__note">{{ word('places', { places: formatList(places.map(named), locale) }) }}</p>

    <ol ref="list" class="writing__all">
      <li v-for="(clause, at) in clauses" :key="clause.box" class="one">
        <div class="one__head">
          <h3>{{ isolateFigures(nth(at)) }}</h3>
          <div class="one__acts">
            <UiButton size="sm" variant="ghost" :disabled="at === 0" :aria-label="`${t('legal.letter.write.up')}: ${nth(at)}`" @click="shift(at, -1)">{{ t('legal.letter.write.up') }}</UiButton>
            <UiButton size="sm" variant="ghost" :disabled="at === clauses.length - 1" :aria-label="`${t('legal.letter.write.down')}: ${nth(at)}`" @click="shift(at, 1)">{{ t('legal.letter.write.down') }}</UiButton>
            <UiButton size="sm" variant="ghost" :disabled="clauses.length === 1" :aria-label="`${t('legal.letter.write.remove')}: ${nth(at)}`" @click="remove(at)">{{ t('legal.letter.write.remove') }}</UiButton>
          </div>
        </div>
        <template v-if="text.language === 'both'">
          <TwoLanguages v-model:english="clause.heading" v-model:arabic="clause.heading_ar" :label="word('heading')" :required="false" />
          <TwoLanguages v-model:english="clause.text" v-model:arabic="clause.text_ar" :label="word('words')" long :lines="6" :required="false" />
        </template>
        <template v-else>
          <UiField :label="word('heading')" :for-id="`clause-heading-${clause.box}`">
            <UiInput :id="`clause-heading-${clause.box}`" v-model="clause[one.heading]" :dir="one.direction" />
          </UiField>
          <UiField :label="word('words')" :for-id="`clause-words-${clause.box}`">
            <UiTextArea :id="`clause-words-${clause.box}`" v-model="clause[one.words]" :rows="6" />
          </UiField>
        </template>
        <UiField v-if="rules.length > 0" class="one__rule" :label="word('rule')" :for-id="`clause-rule-${clause.box}`">
          <UiSelect :id="`clause-rule-${clause.box}`" v-model="clause.rule" :placeholder="word('noRule')" :options="rules" />
        </UiField>
      </li>
    </ol>

    <UiButton size="sm" variant="secondary" @click="add">{{ word('add') }}</UiButton>

    <RefusalNote :reasons="refusals" />
    <div class="writing__foot">
      <p v-if="changed">{{ t('legal.letter.write.unsaved') }}</p>
      <UiButton variant="secondary" @click="leave">{{ t('legal.letter.write.discard') }}</UiButton>
      <UiButton type="submit" variant="primary" :loading="busy" :disabled="!changed" @click.prevent="save">{{ t('legal.letter.write.save') }}</UiButton>
    </div>
  </form>
</template>

<style scoped>
.writing { display: grid; justify-items: start; gap: var(--space-3); }
.writing__note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-muted); }
.writing__all { display: grid; gap: var(--space-3); width: 100%; margin: 0; padding: 0; list-style: none; }
.one {
    display: grid;
    gap: var(--space-3);
    padding: var(--space-4) var(--space-4);
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.one__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.one__head h3 { margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text); }
.one__acts { display: flex; flex-wrap: wrap; margin-inline: auto calc(-1 * var(--space-3)); }
.one__rule { max-width: 28rem; }
/* It stays in reach while a long contract is being written. */
.writing__foot {
    position: sticky;
    inset-block-end: 0;
    z-index: 2;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: flex-end;
    gap: var(--space-2);
    width: 100%;
    padding-block: var(--space-3);
    background: var(--bg);
    border-block-start: 1px solid var(--border);
}
.writing__foot p { flex: 1 1 12rem; margin: 0; font-size: var(--type-1); color: var(--text-muted); }
</style>
