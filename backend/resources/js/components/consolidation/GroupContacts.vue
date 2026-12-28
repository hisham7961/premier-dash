<script setup>
/*
 * Contacts in the books that may be a company of the group, for somebody to say once which company
 * each of them is. Beneath them is what was said before, with who said it and how they knew, and it
 * can be said anew.
 */
import { computed } from 'vue';
import LegalDialog from '../legal/LegalDialog.vue';
import NothingYet from '../legal/NothingYet.vue';
import PageSection from '../PageSection.vue';
import ResourceState from '../ResourceState.vue';
import RowList from '../legal/RowList.vue';
import UiButton from '../UiButton.vue';
import { asWritten } from '../../lib/bilingual.js';
import { companyOptions, inSentence } from '../../lib/consolidation.js';
import { consolidation as api } from '../../api/endpoints.js';
import { formatChoice, formatDate, formatList } from '../../lib/format.js';
import { useDialog } from '../../composables/useDialog.js';
import { useGroup } from '../../composables/useGroup.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** What `api.contacts` answered. The page reads it for the number on its tab. */
    contacts: { type: Object, required: true },
});
const emit = defineEmits(['settled']);

const { t, locale } = useI18n();
const { id, group, may } = useGroup();
const word = (key, params) => t(`consolidation.contacts.${key}`, params);
const dialog = useDialog(() => emit('settled'));

const NONE = 'none';
const settles = computed(() => may.value.prepare && !group.value.archived_at);
const names = (companies, write = formatList) => write(companies.map(({ name }) => asWritten(name)), locale.value);
const nameOf = (contact) => (contact.name ? asWritten(contact.name) : word('noName'));

function about(contact) {
    const { settled: before } = contact;

    return [
        contact.in_books_of.length > 0 ? word('inBooks', { companies: names(contact.in_books_of) }) : null,
        contact.is_open && contact.may_be.length > 0 ? word('mayBe', { companies: names(contact.may_be, formatChoice) }) : null,
        contact.is_open && contact.signs.length > 0 ? word('signs', { signs: formatList(contact.signs.map((sign) => inSentence(sign, locale.value)), locale.value) }) : null,
        before && contact.is_open ? word('saidBefore') : null,
        before ? (before.is ? word('is', { company: asWritten(before.is.name) }) : word('isNone')) : null,
        before ? word('saidBy', { name: asWritten(before.by), on: formatDate(before.at, locale.value) }) : null,
    ];
}

const rows = computed(() => (props.contacts.data.value?.data ?? []).map((contact) => ({ key: contact.id, name: nameOf(contact), about: about(contact), quote: contact.settled?.note, contact })));
const open = computed(() => rows.value.filter(({ contact }) => contact.is_open));
const settled = computed(() => rows.value.filter(({ contact }) => !contact.is_open));

/** The companies it may be come first, and the rest of the group after them. */
function choices({ may_be: likely }) {
    const first = new Set(likely.map((company) => company.id));
    const all = companyOptions(group.value.companies, t);

    return [...all.filter(({ value }) => first.has(value)), ...all.filter(({ value }) => !first.has(value)), { value: NONE, label: word('none') }];
}

const settle = (contact) => dialog.ask({
    title: word('settleTitle', { name: nameOf(contact) }),
    action: t('app.save'),
    body: word('settleBody'),
    fields: [
        { key: 'company', type: 'choice', label: word('company'), required: true, wide: true, options: choices(contact) },
        { key: 'note', type: 'long', label: word('note'), required: true },
    ],
    send: ({ company, note }) => api.settleContact(id.value, { contact_id: contact.id, company_id: company === NONE ? null : Number(company), note }),
    said: word('saved'),
});
</script>

<template>
  <ResourceState :resource="contacts" :rows="5">
    <div class="contacts">
      <PageSection :title="word('open')" :subtitle="word('body')">
        <RowList v-if="open.length > 0" :rows="open">
          <template v-if="settles" #acts="{ row }">
            <UiButton size="sm" :aria-label="word('settleTitle', { name: row.name })" @click="settle(row.contact)">{{ word('settle') }}</UiButton>
          </template>
        </RowList>
        <NothingYet v-else :text="word('noneOpen')" />
      </PageSection>
      <PageSection v-if="settled.length > 0" :title="word('settled')">
        <RowList :rows="settled">
          <template v-if="settles" #acts="{ row }">
            <UiButton size="sm" variant="ghost" :aria-label="word('settleTitle', { name: row.name })" @click="settle(row.contact)">{{ t('app.edit') }}</UiButton>
          </template>
        </RowList>
      </PageSection>
    </div>
  </ResourceState>
  <LegalDialog :dialog="dialog" />
</template>

<style scoped>
.contacts { display: grid; gap: var(--space-5); }
</style>
