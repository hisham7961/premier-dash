<script setup>
/*
 * What somebody wishes for themselves, in every office or in one: what they said, on threads out from them, and beside it what they said nothing about yet.
 * It is theirs alone, opens nothing and is no fact.
 */
import { computed } from 'vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import UiButton from '../../../components/UiButton.vue';
import WishesKept from '../../../components/workforce/memory/WishesKept.vue';
import WishesOpen from '../../../components/workforce/memory/WishesOpen.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { asWritten, inLocale, inOneLine } from '../../../lib/bilingual.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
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

/** By what they are about, in the order of the server; what holds everywhere before the word for one office, which goes before it there. */
const wishes = computed(() => (meta.value?.kinds ?? []).flatMap((kind) => {
    const its = all.value.filter((one) => one.kind === kind).sort((one, other) => (one.office_id ?? 0) - (other.office_id ?? 0));

    return its.map((one) => {
        const office = nameOf(one.office_id);

        return {
            key: one.id, one, name: word(`kinds.${kind}`), text: kind === 'language' ? languages.value.find(({ value }) => value === one.text)?.label : one.text, closed: one.office_id !== null && !office,
            where: one.office_id === null ? word('everywhere') : office ? word('of', { office: asWritten(office) }) : word('closed'), said: word('said', { when: formatDateTime(one.said_at, locale.value) }),
            first: one.office_id !== null && meta.value.one_of.includes(kind) && its[0].office_id === null,
        };
    });
}));
/** What nothing was said about. Where something was said of each, those that may be said several times. */
const unsaid = computed(() => (meta.value?.kinds ?? []).filter((kind) => !all.value.some((one) => one.kind === kind)));
const several = computed(() => (meta.value?.kinds ?? []).filter((kind) => !meta.value.one_of.includes(kind)));
const toSay = computed(() => (unsaid.value.length > 0 ? unsaid.value : several.value));
/** More of them than a piece beside is tall for: they take the whole width, and what can still be said stands under them. */
const isLong = computed(() => all.value.length > 3);
const room = computed(() => ({ n: all.value.length, most: meta.value.at_most, says: isFull.value ? word('full', { most: number(meta.value.at_most) }) : word('count', { n: number(all.value.length), most: number(meta.value.at_most) }) }));

/** @param {object|null} one what is changed, @param {string|null} about what a new one is about, where that was pressed */
const form = (one = null, about = null) => ({
    title: word(one ? 'changeTitle' : 'addTitle'), about: one && word(`kinds.${one.kind}`), action: word('save'), said: word('saved'),
    held: one ? { kind: one.kind, language: one.kind === 'language' ? one.text : null, text: one.kind === 'language' ? null : one.text, office: one.office_id ?? EVERYWHERE } : { kind: about, office: EVERYWHERE },
    fields: [
        ...(one ? [] : [{ key: 'kind', type: 'choice', label: word('kind'), options: meta.value.kinds.map((value) => ({ value, label: word(`kinds.${value}`) })), required: true }]),
        { key: 'language', type: 'choice', label: word('language'), options: languages.value, required: true, when: ({ kind }) => (one?.kind ?? kind) === 'language' },
        ...meta.value.kinds.filter((kind) => kind !== 'language').map((kind) => (
            { key: 'text', type: 'long', label: word('text'), hint: [word(`hints.${kind}`), meta.value.one_of.includes(kind) && word('one')].filter(Boolean).join(' '), required: true, when: (now) => (one?.kind ?? now.kind) === kind }
        )),
        { key: 'office', type: 'choice', label: word('where'), options: [{ value: EVERYWHERE, label: word('everywhere') }, ...offices.value.map(({ id }) => ({ value: id, label: nameOf(id) }))], required: true },
    ],
    send: ({ kind = one?.kind, office, language, text }) => {
        const body = { kind, text: kind === 'language' ? language : text, office_id: office === EVERYWHERE ? null : Number(office) };

        return one ? mine.put(`/preferences/${one.id}`, body) : mine.post('/preferences', body);
    },
});
const remove = (one) => dialog.ask({ title: word('removeTitle'), about: inOneLine([word(`kinds.${one.kind}`), asWritten(one.kind === 'language' ? languages.value.find(({ value }) => value === one.text)?.label : one.text)], locale.value), body: word('removeBody'), action: word('remove'), said: word('removed'), danger: true, fields: [], send: () => mine.delete(`/preferences/${one.id}`) });
const add = (about = null) => dialog.ask(form(null, about));
const number = (n) => formatNumber(n, { locale: locale.value });
</script>

<template>
  <WorkforcePage :title="t('workforce.memory.pages.preferences')" :subtitle="word('subtitle')">
    <template v-if="all.length > 0 && !isFull" #actions><UiButton variant="primary" @click="add()">{{ word('add') }}</UiButton></template>
    <ResourceState :resource="said">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="step" :wide="7" :rows="[180, 200]" @retry="again" /></template>
      <Gripping v-if="meta" form="step" :wide="7" :rows="[180, 200]">
        <template #lead="{ grips }">
          <WishesKept :wishes="wishes" :room="all.length > 0 ? room : null" :unsaid="unsaid.length" :grips="grips" @change="dialog.ask(form($event))" @remove="remove"><UiButton variant="primary" @click="add()">{{ word('add') }}</UiButton></WishesKept>
        </template>
        <template v-if="!isFull && !isLong" #beside="{ grips }"><WishesOpen :kinds="toSay" :is-open="unsaid.length > 0" :grips="grips" @say="add" /></template>
        <WishesOpen v-if="!isFull && isLong" :kinds="toSay" :is-open="unsaid.length > 0" @say="add" />
      </Gripping>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>
