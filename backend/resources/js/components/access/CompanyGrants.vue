<script setup>
/*
 * What one person may do for named companies only: giving it, and taking it back.
 *
 * A permission from the role or decided for the person counts for every company they reach. One of
 * these counts for the company on its line and opens nothing in another. The server says what may be
 * given to whom, so nothing is offered here that would then be refused.
 */
import { computed, watch } from 'vue';
import LegalDialog from '../legal/LegalDialog.vue';
import ResourceState from '../ResourceState.vue';
import RowList from '../legal/RowList.vue';
import Sheet from '../layout/Sheet.vue';
import SheetPart from '../layout/SheetPart.vue';
import UiButton from '../UiButton.vue';
import { admin as api } from '../../api/endpoints.js';
import { inLocale } from '../../lib/bilingual.js';
import { today } from '../../lib/legalRisk.js';
import { isOver, useCompanyGrants } from '../../composables/useCompanyGrants.js';
import { useDialog } from '../../composables/useDialog.js';
import { useI18n } from '../../i18n/index.js';
import { useResource } from '../../composables/useResource.js';

const props = defineProps({
    /** Whose, by number. */
    person: { type: [String, Number], required: true },
    /** Whether whoever is reading may give and take back. */
    may: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, tn, locale } = useI18n();
const word = (key, slots) => t(`permissions.byCompany.${key}`, slots);
const shared = (key) => t(`legal.closing.people.${key}`);

const list = useResource((signal) => api.companyPermissions(props.person, signal));
watch(() => props.person, () => { list.clear(); list.load(); }, { immediate: true });

const holder = computed(() => list.data.value.data.user);
const grants = computed(() => list.data.value.data.grants);
/** For companies the reader does not hold: that there are some, and neither what nor where. */
const others = computed(() => list.data.value.data.other_grants ?? 0);
const offers = computed(() => (props.may ? list.data.value?.meta.can_give ?? [] : []));
/** An owner holds everything, and an adviser what an engagement opens. Neither is given anything here. */
const isGivenHere = computed(() => !holder.value.is_owner && !holder.value.from_outside);

const { rowOf, takeBack } = useCompanyGrants();
const given = computed(() => grants.value.filter((grant) => !isOver(grant)).map((grant) => rowOf(grant)));
const over = computed(() => grants.value.filter(isOver).map((grant) => rowOf(grant)));

const dialog = useDialog(() => { list.load(); emit('changed'); });
const companiesOf = ({ permission }) => (offers.value.find(({ key }) => key === permission)?.companies ?? []).map(({ id, name }) => ({ value: id, label: name }));

const give = () => ({
    title: word('give'),
    action: shared('giveAct'),
    body: word('giveBody'),
    said: shared('said'),
    fields: [
        { key: 'permission', type: 'choice', label: word('which'), options: offers.value.map((one) => ({ value: one.key, label: inLocale(one, 'label', locale.value) })), required: true, wide: true },
        { key: 'company_ids', type: 'several', label: shared('companies'), options: companiesOf, required: true, when: ({ permission }) => permission !== '' },
        { key: 'from', type: 'date', label: shared('from'), start: today(), required: true },
        { key: 'until', type: 'date', label: shared('until'), hint: word('untilHint') },
        { key: 'purpose', type: 'long', label: shared('purpose'), hint: word('purposeHint'), required: true },
    ],
    send: (body) => api.giveForCompanies(props.person, body),
});
</script>

<template>
  <ResourceState :resource="list" :rows="2">
    <Sheet v-if="isGivenHere" :title="word('title')" :notes="[word('note')]">
      <template v-if="offers.length > 0" #acts><UiButton size="sm" @click="dialog.ask(give())">{{ word('give') }}</UiButton></template>

      <SheetPart>
      <p v-if="given.length === 0" class="others">{{ word('none') }}</p>
      <RowList v-else bare :rows="given">
        <template v-if="may" #acts="{ row: { grant } }">
          <UiButton variant="secondary" size="sm" @click="dialog.ask(takeBack(grant, holder))">{{ shared('takeBack') }}</UiButton>
        </template>
      </RowList>
      <p v-if="others > 0" class="others">{{ tn('permissions.otherGrants', others) }}</p>
      <details v-if="over.length > 0" class="over">
        <summary>{{ tn('legal.closing.people.over', over.length) }}</summary>
        <RowList bare :rows="over" />
      </details>
      </SheetPart>
    </Sheet>
    <LegalDialog :dialog="dialog" />
  </ResourceState>
</template>

<style scoped>
.others { margin: 0; font-size: var(--type-1); color: var(--text-3); }
.others:not(:first-child) { margin-block-start: var(--space-3); }
.over { margin-block-start: var(--space-3); }
.over summary { width: fit-content; margin-block-end: var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--text-muted); cursor: pointer; }
.over summary:hover { color: var(--text); }
</style>
