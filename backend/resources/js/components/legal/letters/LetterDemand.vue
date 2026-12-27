<script setup>
/*
 * What a letter asks for, in its own words, and whether a person agrees that this is what it asks.
 *
 * Until somebody does, nothing on the page treats it as settled.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import PageSection from '../../PageSection.vue';
import QuoteText from '../QuoteText.vue';
import RefusalNote from '../RefusalNote.vue';
import UiButton from '../../UiButton.vue';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { legal as api } from '../../../api/endpoints.js';
import { mayChange } from '../../../lib/letterSteps.js';
import { useLetterActs } from './useLetterActs.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ letter: { type: Object, required: true } });
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const { busy, refusals, act, here, answered, forget, mayFile } = useLetterActs(props, emit);

const asked = computed(() => props.letter.requested_action);
/** Each line of it beside the place in the letter it came from, where there is one for each. */
const lines = computed(() => {
    const said = (locale.value === 'ar' && props.letter.requested_action_ar) || asked.value || '';
    const places = props.letter.requested_action_places ?? [];
    const each = said.split('\n').filter((line) => line.trim() !== '');

    return each.map((quote, at) => ({ quote, cited_page: places.length === each.length ? places[at].page : null, cited_line: places.length === each.length ? places[at].line : null }));
});

const subtitle = computed(() => {
    if (props.letter.masked) return t('legal.letter.demand.withheld');
    if (!asked.value) return null;

    return props.letter.requested_action_reviewed_at
        ? t('legal.letter.demand.confirmed', { when: formatDate(props.letter.requested_action_reviewed_at, locale.value) })
        : t('legal.letter.demand.unconfirmed');
});

const mayDecide = computed(() => mayFile.value && !props.letter.masked && mayChange(props.letter));
const review = (answer = {}) => ({ field: 'requested_action', saw_value: asked.value, ...answer });

const writing = ref(false);
function write() {
    forget();
    writing.value = true;
}
</script>

<template>
  <PageSection :title="t('legal.letter.demand.title')" :subtitle="subtitle ? isolateFigures(subtitle) : null">
    <template #actions>
      <div v-if="mayDecide" class="acts">
        <UiButton v-if="asked && !letter.requested_action_reviewed_at" size="sm" variant="secondary" :loading="busy" @click="act('extraction-review', review())">{{ t('legal.letter.demand.confirm') }}</UiButton>
        <UiButton size="sm" variant="ghost" @click="write">{{ t(asked ? 'legal.letter.demand.edit' : 'legal.letter.demand.note') }}</UiButton>
      </div>
    </template>

    <p v-if="!asked" class="none">{{ t('legal.letter.demand.none') }}</p>
    <div v-else-if="!letter.masked" class="asked">
      <QuoteText v-for="(line, at) in lines" :key="at" :passage="line" />
    </div>
    <RefusalNote v-if="!writing" :reasons="refusals" />
  </PageSection>

  <ActForm
    :open="writing"
    :title="t(asked ? 'legal.letter.demand.edit' : 'legal.letter.demand.note')"
    :action="t('app.save')"
    :fields="[{ key: 'value', type: 'long', label: t('legal.letter.demand.words'), required: true }]"
    :held="{ value: asked ?? '' }"
    :send="(body) => api.actOnLetter(...here(), 'extraction-review', review(body))"
    @close="writing = false"
    @done="answered"
  />
</template>

<style scoped>
.none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.asked { display: grid; gap: var(--space-3); }
.asked :deep(blockquote) { font-size: var(--type-2); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block: calc(-1 * var(--space-1)); margin-inline-end: calc(-1 * var(--space-3)); }
</style>
