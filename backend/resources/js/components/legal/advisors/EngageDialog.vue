<script setup>
/*
 * Engaging an adviser for one entity: whom, in what field and for what, between which days, and
 * what is opened to them. Nothing is ticked but the parts their field usually needs, and those can
 * be unticked: what is not asked for here stays closed.
 */
import { computed, ref, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import FoldedPart from '../FoldedPart.vue';
import NothingYet from '../NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import TickList from '../TickList.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import UiTextArea from '../../UiTextArea.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { legalAdvisers as api } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { useResource } from '../../../composables/useResource.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    /** The entity they would work for, and what it is called. */
    entity: { type: Number, default: null },
    whose: { type: String, default: null },
    /** `meta` of the engagements of that entity: what can be chosen, and the last day there may be. */
    meta: { type: Object, required: true },
    /** The adviser it opens with, by number. */
    adviser: { type: Number, default: null },
});
const emit = defineEmits(['close', 'done']);

const { t, locale } = useI18n();
const { busy, refusals, run, forget } = useAct();
const people = useResource((signal) => api.all(signal));
const asked = ref({});
/** Once somebody has chosen the parts themselves, another field does not choose them again. */
const chosen = ref(false);

watch(() => props.open, (open) => {
    if (!open) return;
    forget();
    chosen.value = false;
    asked.value = { adviser_id: props.adviser ?? '', discipline: '', purpose: '', from: props.meta.today, until: '', areas: [], opens: [], copies: 'no' };
    people.load();
}, { immediate: true });

const named = (rows) => rows.map((row) => ({ value: row.key, label: inLocale(row, 'name', locale.value), body: inLocale(row, 'means', locale.value) }));
const beyondThem = (key) => props.meta.beyond_you.includes(key);
const ticks = (rows) => named(rows).map((row) => ({ ...row, disabled: beyondThem(row.value) }));
/** What a list of choices is for and, where some of it cannot be ticked, why. */
const hint = (name, rows, why = 'beyond') => [name, ...(rows.some(({ key }) => beyondThem(key)) ? [why] : [])].map((one) => t(`legal.adviser.engage.${one}`)).join(' ');
const whom = computed(() => (people.data.value?.data ?? []).filter(({ active }) => active));
const usual = computed(() => props.meta.choices.disciplines.find(({ key }) => key === asked.value.discipline)?.usual_areas ?? []);
watch(usual, (areas) => { if (!chosen.value) asked.value.areas = areas.filter((area) => !beyondThem(area)); });

const setAreas = (areas) => {
    chosen.value = true;
    asked.value.areas = areas;
};

/** What is withheld as it stands now and whether a file is handed over, in one line, so that nobody has to open it to know. */
const closed = computed(() => {
    const withheld = props.meta.choices.categories.filter(({ key }) => !asked.value.opens?.includes(key)).map((row) => inLocale(row, 'name', locale.value));

    return [
        withheld.length > 0 ? t('legal.adviser.engage.closedNow', { what: formatList(withheld, locale.value) }) : t('legal.adviser.nothingClosed'),
        t(`legal.adviser.engage.${asked.value.copies === 'yes' ? 'mayCopy' : 'readOnly'}`),
    ].join(' ');
});

const missing = computed(() => [
    [asked.value.adviser_id, 'who'], [asked.value.discipline, 'field'], [asked.value.purpose?.trim(), 'purpose'],
    [asked.value.from, 'from'], [asked.value.until, 'until'], [asked.value.areas?.length, 'parts'],
].filter(([value]) => !value).map(([, name]) => t(`legal.adviser.engage.${name}`)));

async function send() {
    if (missing.value.length > 0) {
        refusals.value = [t('legal.form.needed', { fields: formatList(missing.value, locale.value) })];

        return;
    }

    let answer = null;
    const { purpose, copies, ...rest } = asked.value;
    if (!await run(async () => { answer = await api.engage(props.entity, { ...rest, purpose: purpose.trim(), copies: copies === 'yes' }); })) return;

    emit('done', answer);
    emit('close');
}
</script>

<template>
  <ActDialog
    :open="open"
    size="lg"
    :title="t('legal.adviser.engage.title')"
    :body="t('legal.adviser.engage.body', { entity: asWritten(whose) })"
    :action="t(meta.needs_a_second_person ? 'legal.adviser.engage.ask' : 'legal.adviser.engage.act')"
    :busy="busy"
    :refusals="refusals"
    @close="emit('close')"
    @done="send"
  >
    <ResourceState :resource="people" :rows="4">
      <NothingYet v-if="whom.length === 0" :text="t('legal.adviser.engage.nobody')">
        <router-link :to="{ name: 'legal.advisors' }" class="invite">{{ t('legal.adviser.invite.title') }}</router-link>
      </NothingYet>
      <template v-else>
        <div class="pair">
          <UiField :label="t('legal.adviser.engage.who')" for-id="engage-who" required>
            <UiSelect id="engage-who" v-model="asked.adviser_id" :options="whom.map((one) => ({ value: one.id, label: one.name }))" :placeholder="t('legal.frame.choose')" />
          </UiField>
          <UiField :label="t('legal.adviser.engage.field')" for-id="engage-field" required>
            <UiSelect id="engage-field" v-model="asked.discipline" :options="named(meta.choices.disciplines)" :placeholder="t('legal.frame.choose')" />
          </UiField>
        </div>
        <UiField :label="t('legal.adviser.engage.purpose')" for-id="engage-purpose" required :hint="t('legal.adviser.engage.purposeHint')">
          <UiTextArea id="engage-purpose" v-model="asked.purpose" :rows="2" />
        </UiField>
        <div class="pair">
          <UiField :label="t('legal.adviser.engage.from')" for-id="engage-from" required>
            <UiInput id="engage-from" v-model="asked.from" type="date" :min="meta.today" />
          </UiField>
          <UiField :label="t('legal.adviser.engage.until')" for-id="engage-until" required :hint="isolateFigures(t('legal.adviser.engage.untilHint', { date: formatDate(meta.latest_end, locale) }))">
            <UiInput id="engage-until" v-model="asked.until" type="date" :min="asked.from" :max="meta.latest_end" />
          </UiField>
        </div>
        <TickList :model-value="asked.areas" :legend="t('legal.adviser.engage.parts')" :hint="hint('partsHint', meta.choices.areas)" :options="ticks(meta.choices.areas)" @update:model-value="setAreas" />
        <FoldedPart :label="t('legal.adviser.engage.closed')" :says="closed">
          <div class="within">
            <TickList v-model="asked.opens" :legend="t('legal.adviser.engage.kinds')" :hint="hint('kindsHint', meta.choices.categories)" :options="ticks(meta.choices.categories)" />
            <p v-if="asked.opens.includes('accounting')" class="note">{{ inLocale(meta.notes.accounts, 'text', locale) }}</p>
            <UiField :label="t('legal.adviser.engage.copies')" for-id="engage-copies" :hint="hint('copiesHint', [{ key: 'copies' }], 'noCopies')">
              <UiSelect id="engage-copies" v-model="asked.copies" :options="[{ value: 'no', label: t('legal.adviser.engage.readOnly') }, { value: 'yes', label: t('legal.adviser.engage.mayCopy'), disabled: beyondThem('copies') }]" />
            </UiField>
          </div>
        </FoldedPart>
        <p v-if="meta.needs_a_second_person" class="note">{{ t('legal.adviser.engage.second') }}</p>
      </template>
    </ResourceState>
  </ActDialog>
</template>

<style scoped>
.pair { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr)); gap: var(--space-3); }
.within { display: grid; gap: var(--space-4); }
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.invite { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
</style>
