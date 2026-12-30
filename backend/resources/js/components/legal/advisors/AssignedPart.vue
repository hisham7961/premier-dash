<script setup>
/*
 * What an adviser was given to see under one engagement, for whoever manages it: the list, giving a
 * record or a page about the whole entity, and taking one back. An engagement names the kinds that
 * may be given and opens none of them, so an empty list means that they see nothing.
 */
import { computed, watch } from 'vue';
import AssignedRows from './AssignedRows.vue';
import FoldedPart from '../FoldedPart.vue';
import LegalDialog from '../LegalDialog.vue';
import NothingYet from '../NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { calledBy, inLocale } from '../../../lib/bilingual.js';
import { legalAdvisers as api } from '../../../api/endpoints.js';
import { recordLine } from '../../../lib/advice.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    entity: { type: Number, required: true },
    engagement: { type: Number, required: true },
    /** Whether the engagement stands or is still to begin. */
    open: { type: Boolean, required: true },
    /** Of twelve columns. */
    wide: { type: Number, default: 12 },
    tall: { type: Number, default: 1 },
});
/** Taking a record back takes back a question about it, which the page shows. */
const emit = defineEmits(['changed', 'held']);

/** What a page about the whole entity is called among the kinds. */
const PAGE = 'register';

const { t, tn, locale } = useI18n();
const word = (key, params) => t(`legal.adviser.assign.${key}`, params);
const list = useCompanyResource((signal) => api.assigned(props.entity, props.engagement, signal), () => `${props.entity}/${props.engagement}`);
const given = computed(() => list.data.value?.data ?? []);
const meta = computed(() => list.data.value?.meta ?? null);
const LIVE = ['standing', 'not_begun'];
const live = computed(() => given.value.filter(({ state }) => LIVE.includes(state)));
/** The latest are what somebody looks for here; the rest stand behind how many they are. */
const LATEST = 6;
const parts = computed(() => [
    { key: 'latest', rows: live.value.length > LATEST + 1 ? live.value.slice(0, LATEST) : live.value },
    { key: 'more', rows: live.value.length > LATEST + 1 ? live.value.slice(LATEST) : [], isFolded: true },
].filter(({ rows }) => rows.length > 0));
const over = computed(() => given.value.filter(({ state }) => !LIVE.includes(state)));

watch(list.data, (answer) => { if (answer) emit('held', live.value.length); }, { immediate: true });

const dialog = useDialog(() => { list.load(); emit('changed'); });

const may = (rows) => rows.filter(({ area }) => meta.value.may_be_given.includes(area));
const kinds = computed(() => may(meta.value.choices.kinds).map((one) => ({ value: one.key, label: inLocale(one, 'name', locale.value) })));
const pages = computed(() => may(meta.value.choices.pages).map((one) => ({ value: one.key, label: inLocale(one, 'name', locale.value) })));

const find = (kind) => async (words) => (words.length < 2 ? [] : (await api.assignable(props.entity, props.engagement, { kind, q: words })).data)
    .map((row) => ({ value: row.id, label: inLocale(row, 'title', locale.value), note: recordLine(row, { t, locale: locale.value }) }));

const assign = () => ({
    title: word('act'),
    body: word('body'),
    action: word('send'),
    said: word('said'),
    fields: [
        { key: 'kind', type: 'choice', label: word('kind'), options: [...kinds.value, ...(pages.value.length > 0 ? [{ value: PAGE, label: word('page') }] : [])], required: true, wide: true },
        ...kinds.value.map(({ value: kind }) => ({ key: `of_${kind}`, type: 'pick', label: word('which'), hint: word('whichHint'), search: find(kind), when: (values) => values.kind === kind, required: true })),
        { key: 'pages', type: 'several', label: word('pages'), hint: word('pagesHint'), options: pages.value, when: (values) => values.kind === PAGE, required: true },
        { key: 'purpose', type: 'long', label: word('purpose'), hint: word('purposeHint') },
        { key: 'until', type: 'date', label: word('last'), hint: word('lastHint') },
        ...(meta.value.may_allow_copies ? [{ key: 'copies', type: 'yes_no', label: word('copies'), hint: word('copiesHint'), start: 'no', required: true }] : []),
    ],
    send: ({ kind, purpose, until, copies, pages: named, ...of }) => api.assign(props.entity, props.engagement, {
        kind, purpose, until, copies: copies === true || copies === 'yes', ...(kind === PAGE ? { pages: named } : { subject_ids: [of[`of_${kind}`]] }),
    }),
});

const named = (one) => inLocale(one, 'title', locale.value) ?? word('nameWithheld');
const takeBack = (one) => ({
    title: word('takeBack'),
    about: named(one),
    note: inLocale(one.kind_label, 'name', locale.value),
    body: word('takeBackBody'),
    action: word('takeBack'),
    danger: true,
    said: word('takenBack'),
    fields: [{ key: 'reason', type: 'long', label: t('legal.adviser.why'), required: true }],
    send: (body) => api.takeAssignedBack(props.entity, props.engagement, one.id, body),
});
</script>

<template>
  <Tile :title="word('title')" :wide="wide" :tall="tall">
    <template v-if="open && meta && (kinds.length > 0 || pages.length > 0)" #acts>
      <UiButton size="sm" variant="secondary" @click="dialog.ask(assign)">{{ word('act') }}</UiButton>
    </template>
    <p v-if="open" class="says">{{ word('subtitle') }}</p>
    <ResourceState :resource="list" :rows="2">
      <NothingYet v-if="live.length === 0" stays :text="word(open ? 'none' : 'noneStands')" />
      <template v-for="part in parts" v-else :key="part.key">
        <component :is="part.isFolded ? FoldedPart : 'div'" v-bind="part.isFolded ? { label: tn('legal.adviser.assign.more', part.rows.length) } : {}">
          <AssignedRows :given="part.rows" :among="live">
            <template v-if="open" #acts="{ given: one }">
              <UiButton size="sm" variant="ghost" :aria-label="calledBy(word('takeBack'), named(one))" @click="dialog.ask(() => takeBack(one))">{{ word('takeBack') }}</UiButton>
            </template>
          </AssignedRows>
        </component>
      </template>
      <FoldedPart v-if="over.length > 0" :label="tn('legal.adviser.assign.over', over.length)"><AssignedRows :given="over" /></FoldedPart>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </Tile>
</template>

<style scoped>
.says { max-width: 46rem; margin: 0 0 var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
