<script setup>
/*
 * Contacts in the books that may be a company of the group, for somebody to say once which company each of them is: each is asked about by
 * its name, with the companies it may be under it to press. Beneath them is what was said before, with who said it and how they knew, and
 * it can be said anew.
 */
import { computed } from 'vue';
import LegalDialog from '../legal/LegalDialog.vue';
import NothingYet from '../legal/NothingYet.vue';
import NoteLine from '../ui/NoteLine.vue';
import ResourceState from '../ResourceState.vue';
import Sheet from '../layout/Sheet.vue';
import SheetPart from '../layout/SheetPart.vue';
import Tile from '../layout/Tile.vue';
import TileGrid from '../layout/TileGrid.vue';
import UiButton from '../UiButton.vue';
import UiIcon from '../UiIcon.vue';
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

const rows = computed(() => (props.contacts.data.value?.data ?? []).map((contact) => {
    const { settled: before } = contact;

    return {
        key: contact.id, contact, name: nameOf(contact),
        books: contact.in_books_of.length > 0 ? word('inBooks', { companies: names(contact.in_books_of) }) : null,
        signs: contact.is_open && contact.signs.length > 0 ? word('signs', { signs: formatList(contact.signs.map((sign) => inSentence(sign, locale.value)), locale.value) }) : null,
        is: before ? (before.is ? word('is', { company: asWritten(before.is.name) }) : word('isNone')) : null,
        isNone: Boolean(before && !before.is),
        by: before ? word('saidBy', { name: asWritten(before.by), on: formatDate(before.at, locale.value) }) : null,
        quote: before?.note ?? null,
    };
}));
const open = computed(() => rows.value.filter(({ contact }) => contact.is_open));
const settled = computed(() => rows.value.filter(({ contact }) => !contact.is_open));

/** The companies it may be come first, and the rest of the group after them. */
function choices({ may_be: likely }) {
    const first = new Set(likely.map((company) => company.id));
    const all = companyOptions(group.value.companies, t);

    return [...all.filter(({ value }) => first.has(value)), ...all.filter(({ value }) => !first.has(value)), { value: NONE, label: word('none') }];
}

/** `as` is the company that was pressed: the form opens with it, and how it is known is still asked. */
const settle = (contact, as = null) => dialog.ask({
    held: as === null ? {} : { company: as },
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
      <NothingYet v-if="open.length === 0" :text="word('noneOpen')" />
      <TileGrid v-else>
        <Tile v-for="(row, n) in open" :key="row.key" :title="row.books ?? word('open')" :rank="n === 0 ? 'lead' : null" :wide="open.length === 1 ? 12 : 6">
          <p class="asks big"><bdi>{{ row.name }}</bdi></p>
          <p v-if="row.is" class="before">{{ word('saidBefore') }} {{ row.is }}. {{ row.by }}</p>
          <blockquote v-if="row.quote" class="before"><bdi>{{ row.quote }}</bdi></blockquote>
          <p v-if="row.signs" class="signs">{{ row.signs }}</p>
          <template v-if="settles" #foot>
            <div class="may">
              <span v-if="row.contact.may_be.length > 0">{{ word('isIt') }}</span>
              <UiButton v-for="company in row.contact.may_be" :key="company.id" size="sm" :variant="n === 0 ? 'primary' : undefined" @click="settle(row.contact, company.id)"><bdi>{{ company.name }}</bdi></UiButton>
              <UiButton size="sm" variant="ghost" :aria-label="word('settleTitle', { name: row.name })" @click="settle(row.contact)">{{ word(row.contact.may_be.length > 0 ? 'other' : 'settle') }}</UiButton>
            </div>
          </template>
          <template v-else-if="row.contact.may_be.length > 0" #foot><p class="before">{{ word('mayBe', { companies: names(row.contact.may_be, formatChoice) }) }}</p></template>
        </Tile>
      </TileGrid>
      <NoteLine v-if="open.length > 0" :notes="[word('body')]" />

      <Sheet v-if="settled.length > 0" :title="word('settled')">
        <SheetPart>
          <ul class="known">
            <li v-for="row in settled" :key="row.key">
              <div><b><bdi>{{ row.name }}</bdi></b><small v-if="row.books">{{ row.books }}</small></div>
              <UiIcon name="opens" class="mirror known__way" :size="18" />
              <div><b :class="{ 'known__none': row.isNone }">{{ row.is }}</b><small>{{ row.by }}</small><small v-if="row.quote" class="known__quote"><bdi>{{ row.quote }}</bdi></small></div>
              <UiButton v-if="settles" size="sm" variant="ghost" :aria-label="word('settleTitle', { name: row.name })" @click="settle(row.contact)">{{ t('app.edit') }}</UiButton>
            </li>
          </ul>
        </SheetPart>
      </Sheet>
    </div>
  </ResourceState>
  <LegalDialog :dialog="dialog" />
</template>

<style scoped>
.contacts { display: grid; gap: var(--frame-gap); }
.asks { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.signs, .before { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.may { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); font-size: var(--type-1); }
.known { margin: 0; padding: 0; list-style: none; }
.known li { display: grid; grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr) auto; align-items: center; gap: var(--space-4); padding-block: var(--space-4); }
.known li + li { border-block-start: 1px solid var(--line); }
.known b { display: block; font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.known small { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.known .known__quote { color: var(--text-2); }
.known__none { color: var(--text-2); }
.known__way { color: var(--text-3); }
@media (max-width: 640px) {
    .known li { grid-template-columns: minmax(0, 1fr); gap: var(--space-2); justify-items: start; }
    .known__way { display: none; }
}
</style>
