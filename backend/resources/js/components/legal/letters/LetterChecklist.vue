<script setup>
/*
 * What has to go with the answer: each thing the authority asked for, and the paper that is it.
 *
 * A required item nobody has found keeps the list incomplete, and so does one whose paper has since
 * been replaced. "There is none" is an answer somebody gives, and not what an empty row means.
 */
import { computed, ref } from 'vue';
import OpenableName from '../../OpenableName.vue';
import ActDialog from '../ActDialog.vue';
import ActForm from '../ActForm.vue';
import DocumentChoice from '../documents/DocumentChoice.vue';
import Paper from '../Paper.vue';
import ReadList from '../ReadList.vue';
import ReadRow from '../ReadRow.vue';
import RefusalNote from '../RefusalNote.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inLanguage, named, titleOf } from '../../../lib/legalWords.js';
import { isolateFigures } from '../../figureText.js';
import { legal as api } from '../../../api/endpoints.js';
import { mayChange } from '../../../lib/letterSteps.js';
import { useLetterActs } from './useLetterActs.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ letter: { type: Object, required: true } });
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const { busy, refusals, run, forget, here, answered, mayFile } = useLetterActs(props, emit);

const items = computed(() => props.letter.requirements);
const mayDecide = computed(() => mayFile.value && !props.letter.masked && mayChange(props.letter));

const progress = computed(() => {
    const { required, satisfied, complete } = props.letter.checklist;
    if (items.value.length === 0) return t('legal.letter.checklist.none');
    if (required === 0) return null;

    return complete ? t('legal.letter.checklist.complete') : t('legal.letter.checklist.progress', {
        done: formatNumber(satisfied, { locale: locale.value }), total: formatNumber(required, { locale: locale.value }),
    });
});

/** An item marked found whose paper is no longer in use is not found any more. */
const standing = (item) => (item.state === 'satisfied' && !item.is_answered ? 'outstanding' : item.state);
const TONES = { outstanding: 'warning', satisfied: 'positive', missing: 'danger' };
const tone = (item) => (item.is_required ? TONES[standing(item)] : { satisfied: 'positive' }[standing(item)] ?? 'neutral');
const name = (item) => (props.letter.masked ? t('legal.letter.checklist.withheld') : inLanguage(locale.value, item.title, item.title_ar));

const acting = ref(null);
function decide(item, payload) {
    acting.value = item.id;

    return run(() => api.decideRequirement(...here(), item.id, payload));
}
const removing = ref(null);
function askRemove(item) {
    forget();
    removing.value = item;
}
async function remove() {
    acting.value = removing.value.id;
    if (await run(() => api.removeRequirement(...here(), acting.value))) removing.value = null;
}

const choosing = ref(null);
const chosen = ref({ document: '', note: '' });
function choose(item) {
    forget();
    chosen.value = { document: item.document?.id ?? '', note: item.note ?? '' };
    choosing.value = item;
}
async function save() {
    if (await decide(choosing.value, { state: 'satisfied', legal_document_id: Number(chosen.value.document), note: chosen.value.note || null })) choosing.value = null;
}

const adding = ref(false);
const passages = computed(() => (props.letter.paper?.demands ?? []).filter((demand) => demand.quote).map((demand) => ({ value: demand.id, label: demand.quote })));
const fields = computed(() => [
    { key: 'title', type: 'both', label: t('legal.letter.checklist.item'), required: 'either' },
    ...(passages.value.length > 0 ? [{ key: 'finding_id', type: 'choice', label: t('legal.letter.checklist.passage'), placeholder: t('legal.letter.checklist.noPassage'), options: passages.value, wide: true }] : []),
    { key: 'is_required', type: 'yes_no', label: t('legal.letter.checklist.required'), start: 'yes' },
]);
/** Written in one language, it is called that in both until somebody writes the other. */
const add = (body) => api.actOnLetter(...here(), 'requirements', {
    ...body, title: body.title ?? body.title_ar, ...(body.finding_id ? { finding_id: Number(body.finding_id) } : {}),
});
</script>

<template>
  <Paper :title="t('legal.letter.checklist.title')" :subtitle="progress ? isolateFigures(progress) : null">
    <template #actions>
      <UiButton v-if="mayDecide" size="sm" variant="ghost" @click="adding = true">{{ t('legal.letter.checklist.add') }}</UiButton>
    </template>

    <ReadList v-if="items.length > 0">
      <ReadRow v-for="item in items" :key="item.id" :name="name(item)" :passage="item">
        <template #marks>
          <StatusChip :tone="tone(item)" :label="t(`legal.letter.checklist.state.${standing(item)}`)" />
          <span v-if="!item.is_required" class="optional">{{ t('legal.letter.checklist.optional') }}</span>
        </template>
        <p v-if="item.document" class="line">
          <OpenableName :to="{ name: 'legal.document', params: { document: item.document.id }, query: { entity: letter.legal_entity_id } }">
            <bdi v-if="titleOf(item.document, locale)">{{ titleOf(item.document, locale) }}</bdi>
            <template v-else>{{ t('legal.document.nameWithheld') }}</template>
          </OpenableName>
        </p>
        <p v-if="item.state === 'satisfied' && !item.is_answered" class="line line--stale">{{ t(`legal.letter.checklist.${item.document?.is_privileged ? 'privileged' : 'stale'}`) }}</p>
        <p v-if="item.note && !letter.masked" class="line"><bdi>{{ item.note }}</bdi></p>
        <p v-if="item.decided_by" class="line">{{ isolateFigures(t('legal.document.decided', { who: named(item.decided_by), when: formatDate(item.decided_at, locale) })) }}</p>
        <RefusalNote v-if="acting === item.id && !choosing && !removing" :reasons="refusals" />

        <template v-if="mayDecide" #acts>
          <template v-if="item.state === 'outstanding'">
            <UiButton size="sm" variant="secondary" @click="choose(item)">{{ t('legal.letter.checklist.choose') }}</UiButton>
            <UiButton size="sm" variant="ghost" @click="decide(item, { state: 'missing' })">{{ t('legal.letter.checklist.missing') }}</UiButton>
            <UiButton size="sm" variant="ghost" @click="askRemove(item)">{{ t('legal.letter.checklist.remove') }}</UiButton>
          </template>
          <UiButton v-else-if="item.state === 'satisfied'" size="sm" variant="ghost" @click="choose(item)">{{ t('legal.letter.checklist.change') }}</UiButton>
          <UiButton v-if="item.state !== 'outstanding'" size="sm" variant="ghost" @click="decide(item, { state: 'outstanding' })">{{ t('legal.letter.checklist.reopen') }}</UiButton>
        </template>
      </ReadRow>
    </ReadList>
  </Paper>

  <ActDialog
    :open="choosing !== null"
    :title="t('legal.letter.checklist.choose')"
    :action="t('app.save')"
    :body="choosing ? name(choosing) : null"
    :busy="busy"
    :refusals="refusals"
    :disabled="!chosen.document"
    @close="choosing = null"
    @done="save"
  >
    <DocumentChoice v-if="choosing" v-model="chosen.document" :entity="letter.legal_entity_id" :first="choosing.document ? [choosing.document] : []" />
    <UiField :label="t('legal.letter.checklist.why')" for-id="checklist-note">
      <UiInput id="checklist-note" v-model="chosen.note" dir="auto" />
    </UiField>
  </ActDialog>

  <ActDialog
    :open="removing !== null"
    :title="t('legal.folder.removeAsked')"
    :action="t('legal.letter.checklist.remove')"
    :body="t('legal.folder.removeDoes')"
    :busy="busy"
    :refusals="refusals"
    danger
    @close="removing = null"
    @done="remove"
  ><p v-if="removing" class="asked"><bdi>{{ name(removing) }}</bdi></p></ActDialog>

  <ActForm :open="adding" :title="t('legal.letter.checklist.add')" :action="t('app.save')" :fields="fields" :send="add" @close="adding = false" @done="answered" />
</template>

<style scoped>
.asked { margin: 0; font-size: var(--type-3); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.line { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
.line a { font-weight: var(--weight-word); color: var(--brand-ink); text-decoration-line: underline; }
.line--stale { color: var(--warning-text); }
.optional { font-size: var(--type-1); color: var(--text-muted); }
</style>
