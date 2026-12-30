<script setup>
/* What one company wants looked for on its own account, and what was asked for on it. No other company reads this. */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import EntityPicker from '../EntityPicker.vue';
import NothingYet from '../NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import SourceFacts from '../source/SourceFacts.vue';
import StateBlock from '../../StateBlock.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime, formatList } from '../../../lib/format.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { lawSearch as api } from '../../../api/endpoints.js';
import { DRAFTING_TONES } from '../../../lib/legalLaw.js';
import { languageName, LANGUAGES } from '../../../lib/legalSources.js';
import { useEntityResource, useLegalEntity } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';
import { useLegalEntityStore } from '../../../stores/legalEntities.js';

const props = defineProps({
    /** The places on record. */
    places: { type: Array, default: () => [] },
});

const { t, locale } = useI18n();
const words = (key, values) => t(`legal.lawSearch.company.${key}`, values);
const { entity, entityId } = useLegalEntity();
const directory = useLegalEntityStore();
const name = computed(() => (entity.value ? entity.value.display_name || entity.value.name : null));

const asked = ref({ page: 1, per_page: 10 });
const answer = useEntityResource((id, signal) => api.ofCompany(id, asked.value, signal), () => JSON.stringify(asked.value));
const wants = computed(() => answer.data.value?.data.preferences ?? null);
const meta = computed(() => answer.data.value?.meta ?? null);

const placeOf = (id) => inLocale(props.places.find((place) => place.id === id), 'name', locale.value);
const listed = (ones, all) => (ones?.length > 0 ? formatList(ones.filter(Boolean), locale.value) : all);
const facts = computed(() => [
    { key: 'on', label: words('search'), value: words(wants.value.is_on ? 'yes' : 'no') },
    { key: 'pay', label: words('pay'), value: words(wants.value.may_pay ? 'payYes' : 'payNo') },
    { key: 'topics', label: words('topics'), value: listed(wants.value.topics?.map((code) => said(meta.value.subjects.find((one) => one.code === code), locale.value)), words('everyTopic')) },
    { key: 'languages', label: words('languages'), value: listed(wants.value.languages?.map((code) => languageName(code, locale.value)), words('everyLanguage')) },
    { key: 'left', label: words('leftOut'), value: listed(wants.value.left_out_places.map(placeOf), words('noneLeftOut')) },
    { key: 'changed', label: words('changed'), value: wants.value.updated_by && words('changedBy', { name: asWritten(wants.value.updated_by), when: formatDateTime(wants.value.updated_at, locale.value) }) },
]);

const rows = computed(() => (answer.data.value?.data.asked_for ?? []).map((one) => ({
    key: one.id,
    name: inOneLine([inLocale(one.jurisdiction, 'name', locale.value), one.topic_name && said(one.topic_name, locale.value)], locale.value),
    to: one.jurisdiction && { name: 'legal.jurisdiction', params: { place: one.jurisdiction.id }, query: one.kind === 'walk' ? { walk: one.work_id } : {} },
    about: [
        words(`kinds.${one.kind}`),
        words(one.by_officer ? 'byOfficer' : 'askedBy', { name: one.asked_by ? asWritten(one.asked_by) : t('legal.source.somebody'), when: formatDateTime(one.asked_at, locale.value) }),
    ],
    state: one.state && said(one.state, locale.value),
    tone: DRAFTING_TONES[one.state?.code] ?? 'neutral',
})));

const doing = ref(null);
const subjects = computed(() => meta.value.subjects.map((one) => ({ value: one.code, label: said(one, locale.value) })));
const places = computed(() => props.places.map((place) => ({ value: String(place.id), label: inLocale(place, 'name', locale.value) })));
const allOrThese = (chosen) => (chosen?.length > 0 ? chosen : null);

const form = computed(() => doing.value && {
    wants: () => ({
        title: words('form', { name: asWritten(name.value) }),
        action: t('app.save'),
        size: 'lg',
        fields: [
            { key: 'is_on', type: 'yes_no', label: words('search'), required: true },
            { key: 'may_pay', type: 'yes_no', label: words('pay'), required: true },
            { key: 'topics', type: 'several', label: words('topics'), hint: words('emptyIsAll'), options: subjects.value },
            { key: 'languages', type: 'several', label: words('languages'), hint: words('emptyIsAll'), options: LANGUAGES.map((code) => ({ value: code, label: languageName(code, locale.value) })) },
            { key: 'left_out_places', type: 'several', label: words('leftOut'), options: places.value },
        ],
        held: { ...wants.value, topics: wants.value.topics ?? [], languages: wants.value.languages ?? [], left_out_places: wants.value.left_out_places.map(String) },
        send: (body) => api.prefer(entityId.value, {
            is_on: body.is_on ?? wants.value.is_on,
            may_pay: body.may_pay ?? wants.value.may_pay,
            topics: allOrThese(body.topics),
            languages: allOrThese(body.languages),
            left_out_places: (body.left_out_places ?? []).map(Number),
        }),
    }),
    ask: () => ({
        title: words('ask'),
        action: words('ask'),
        body: words('askBody', { name: asWritten(name.value) }),
        fields: [
            { key: 'jurisdiction_id', type: 'choice', label: words('place'), options: places.value, required: true, wide: true },
            { key: 'topic', type: 'choice', label: t('legal.place.subject'), placeholder: words('everyTopic'), options: subjects.value, wide: true },
        ],
        send: ({ jurisdiction_id: place, ...body }) => api.askForCompany(entityId.value, { ...body, jurisdiction_id: Number(place) }),
    }),
}[doing.value]());
</script>

<template>
  <Sheet>
    <SheetPart :title="words('heading')" :note="words('note')" beside>
      <template v-if="meta" #acts>
        <div class="acts">
          <UiButton v-if="meta.may_ask && wants.is_on" size="sm" variant="secondary" @click="doing = 'ask'">{{ words('ask') }}</UiButton>
          <UiButton v-if="meta.may_change" size="sm" @click="doing = 'wants'">{{ words('change') }}</UiButton>
        </div>
      </template>
      <div v-if="entityId !== null" class="whose"><EntityPicker /></div>
      <!-- Which companies there are is itself an answer that can be waited for, refused or fail. -->
      <NothingYet v-if="entityId === null && directory.state === 'ready'" :text="t('legal.frame.noEntityBody')" />
      <StateBlock v-else-if="entityId === null" :state="directory.state === 'idle' ? 'loading' : directory.state" :rows="4" @retry="directory.load()" />
      <ResourceState v-else :resource="answer" :rows="5"><SourceFacts :facts="facts" /></ResourceState>
    </SheetPart>
    <SheetPart v-if="meta" :title="words('asked')" beside>
      <RowList v-if="rows.length > 0" :rows="rows" bare />
      <NothingYet v-else :text="words('nothingAsked')" />
      <TablePager v-if="meta.last_page > 1" :meta="meta" :per-page-options="[10, 25, 50]" @page="asked = { ...asked, page: $event }" @per-page="asked = { page: 1, per_page: $event }" />
    </SheetPart>
  </Sheet>
  <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="answer.load()" />
</template>

<style scoped>
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-2); }
.whose { max-inline-size: 26rem; }
.whose:empty { display: none; }
</style>
