<script setup>
/* What somebody wishes for themselves, in every office or in one. It is theirs alone, opens nothing and is no fact. */
import { computed } from 'vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageSection from '../../../components/PageSection.vue';
import RowList from '../../../components/legal/RowList.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { useWorkforceStore } from '../../../stores/workforce.js';
import { useI18n } from '../../../i18n/index.js';

/** In a list of choices an empty answer is none, and here it is one: every office. */
const EVERYWHERE = 'every';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.memory.preferences.${key}`, values);
const mine = useWorkforceApi();
const store = useWorkforceStore();
const said = useWorkforceResource((ask) => ask('/preferences'));
const dialog = useDialog(() => said.load());

const all = computed(() => said.data.value?.data ?? []);
const meta = computed(() => said.data.value?.meta ?? null);
const isFull = computed(() => meta.value !== null && all.value.length >= meta.value.at_most);
const offices = computed(() => store.offices.filter(store.isOpenFor));
const nameOf = (id) => inLocale(offices.value.find((one) => one.id === id), 'name', locale.value);
const languages = computed(() => ['ar', 'en'].map((value) => ({ value, label: t(`workforce.memory.preview.languages.${value}`) })));

/** What holds everywhere first, then office by office. */
const groups = computed(() => [...new Set([null, ...all.value.map((one) => one.office_id)])].map((office) => ({
    key: office ?? EVERYWHERE,
    title: office === null ? word('everywhere') : nameOf(office) ? word('of', { office: asWritten(nameOf(office)) }) : word('closed'),
    note: office !== null && all.value.some((one) => one.office_id === office && meta.value.one_of.includes(one.kind) && all.value.some((other) => other.office_id === null && other.kind === one.kind)) ? word('more') : null,
    rows: all.value.filter((one) => one.office_id === office).map((one) => ({
        key: one.id, one, name: word(`kinds.${one.kind}`),
        ...(one.kind === 'language' ? { about: [languages.value.find(({ value }) => value === one.text)?.label] } : { quote: one.text }),
    })),
})).filter(({ rows }) => rows.length > 0));

const form = (one = null) => ({
    title: word(one ? 'changeTitle' : 'addTitle'), action: word('save'), said: word('saved'),
    held: one ? { kind: one.kind, language: one.kind === 'language' ? one.text : null, text: one.kind === 'language' ? null : one.text, office: one.office_id ?? EVERYWHERE } : { office: EVERYWHERE },
    fields: [
        ...(one ? [] : [{ key: 'kind', type: 'choice', label: word('kind'), options: meta.value.kinds.map((value) => ({ value, label: word(`kinds.${value}`) })), required: true }]),
        { key: 'office', type: 'choice', label: word('where'), options: [{ value: EVERYWHERE, label: word('everywhere') }, ...offices.value.map(({ id }) => ({ value: id, label: nameOf(id) }))], required: true },
        { key: 'language', type: 'choice', label: word('language'), options: languages.value, required: true, when: ({ kind }) => (one?.kind ?? kind) === 'language' },
        ...meta.value.kinds.filter((kind) => kind !== 'language').map((kind) => (
            { key: 'text', type: 'long', label: word('text'), hint: [word(`hints.${kind}`), meta.value.one_of.includes(kind) && word('one')].filter(Boolean).join(' '), required: true, when: (now) => (one?.kind ?? now.kind) === kind }
        )),
    ],
    send: ({ kind = one?.kind, office, language, text }) => {
        const body = { kind, text: kind === 'language' ? language : text, office_id: office === EVERYWHERE ? null : Number(office) };

        return one ? mine.put(`/preferences/${one.id}`, body) : mine.post('/preferences', body);
    },
});
const remove = (one) => dialog.ask({ title: word('removeTitle'), body: word('removeBody'), action: word('remove'), said: word('removed'), danger: true, fields: [], send: () => mine.delete(`/preferences/${one.id}`) });
const add = () => dialog.ask(form());
const number = (n) => formatNumber(n, { locale: locale.value });
</script>

<template>
  <WorkforcePage :title="t('workforce.memory.pages.preferences')" :subtitle="word('subtitle')">
    <template v-if="all.length > 0 && !isFull" #actions><UiButton variant="primary" @click="add">{{ word('add') }}</UiButton></template>
    <WorkforceRegion plain quiet :title="t('workforce.memory.pages.preferences')" :resource="said">
      <NothingYet v-if="all.length === 0" :text="word('none')"><UiButton variant="primary" @click="add">{{ word('add') }}</UiButton></NothingYet>
      <PageSection v-for="group in groups" :key="group.key" class="where" :title="group.title" :subtitle="group.note">
        <RowList :rows="group.rows">
          <template #acts="{ row }">
            <UiButton v-if="group.title !== word('closed')" size="sm" :aria-label="`${word('change')}: ${row.name}`" @click="dialog.ask(form(row.one))">{{ word('change') }}</UiButton>
            <UiButton size="sm" variant="ghost" :aria-label="`${word('remove')}: ${row.name}`" @click="remove(row.one)">{{ word('remove') }}</UiButton>
          </template>
          <template #within="{ row }"><p class="when">{{ isolateFigures(word('said', { when: formatDateTime(row.one.said_at, locale) })) }}</p></template>
        </RowList>
      </PageSection>
      <p v-if="all.length > 0" class="when when--all">{{ isolateFigures(isFull ? word('full', { most: number(meta.at_most) }) : word('count', { n: number(all.length), most: number(meta.at_most) })) }}</p>
    </WorkforceRegion>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.where + .where { margin-block-start: var(--space-5); }
.when { margin: var(--space-1) 0 0; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.when--all { margin-block-start: var(--space-3); }
</style>
