<script setup>
/*
 * What an adviser was given to see under one engagement, for whoever manages it: the list, giving a
 * record or a page about the whole entity, and taking one back. An engagement names the kinds that
 * may be given and opens none of them, so an empty list means that they see nothing.
 */
import { computed } from 'vue';
import AssignedRows from './AssignedRows.vue';
import FoldedPart from '../FoldedPart.vue';
import LegalDialog from '../LegalDialog.vue';
import NothingYet from '../NothingYet.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import UiButton from '../../UiButton.vue';
import { inLocale } from '../../../lib/bilingual.js';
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
});
/** Taking a record back takes back a question about it, which the page shows. */
const emit = defineEmits(['changed']);

/** What a page about the whole entity is called among the kinds. */
const PAGE = 'register';

const { t, tn, locale } = useI18n();
const word = (key, params) => t(`legal.adviser.assign.${key}`, params);
const list = useCompanyResource((signal) => api.assigned(props.entity, props.engagement, signal), () => `${props.entity}/${props.engagement}`);
const given = computed(() => list.data.value?.data ?? []);
const meta = computed(() => list.data.value?.meta ?? null);
const LIVE = ['standing', 'not_begun'];
const live = computed(() => given.value.filter(({ state }) => LIVE.includes(state)));
const over = computed(() => given.value.filter(({ state }) => !LIVE.includes(state)));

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

const takeBack = (one) => ({
    title: word('takeBack'),
    body: word('takeBackBody'),
    action: word('takeBack'),
    danger: true,
    said: word('takenBack'),
    fields: [{ key: 'reason', type: 'long', label: t('legal.adviser.why'), required: true }],
    send: (body) => api.takeAssignedBack(props.entity, props.engagement, one.id, body),
});
</script>

<template>
  <PageSection :title="word('title')" :subtitle="open ? word('subtitle') : null">
    <template v-if="open && meta && (kinds.length > 0 || pages.length > 0)" #actions>
      <UiButton variant="secondary" @click="dialog.ask(assign)">{{ word('act') }}</UiButton>
    </template>
    <ResourceState :resource="list" :rows="2">
      <NothingYet v-if="live.length === 0" :text="word(open ? 'none' : 'noneStands')" />
      <AssignedRows v-else :given="live">
        <template #acts="{ given: one }">
          <UiButton v-if="open" size="sm" variant="ghost" @click="dialog.ask(() => takeBack(one))">{{ word('takeBack') }}</UiButton>
        </template>
      </AssignedRows>
      <FoldedPart v-if="over.length > 0" :label="tn('legal.adviser.assign.over', over.length)"><AssignedRows :given="over" /></FoldedPart>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </PageSection>
</template>
