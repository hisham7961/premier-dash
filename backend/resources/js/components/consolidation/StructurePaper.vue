<script setup>
/*
 * Who belongs to the group and how each company is taken in, and which of the companies that look like
 * one business kept twice are. A draft is written one company at a time, each saved as it is stated.
 */
import { computed } from 'vue';
import DataTable from '../DataTable.vue';
import LegalDialog from '../legal/LegalDialog.vue';
import NothingYet from '../legal/NothingYet.vue';
import PageSection from '../PageSection.vue';
import RowList from '../legal/RowList.vue';
import UiButton from '../UiButton.vue';
import { asWritten } from '../../lib/bilingual.js';
import { asCell, choicesOf, companyOptions, inSentence, isAbout, memberSent, rulingSent, said } from '../../lib/consolidation.js';
import { formatDate, formatList } from '../../lib/format.js';
import { decimalsOf, formatPercent } from '../../lib/money.js';
import { isolateFigures } from '../figureText.js';
import { consolidation as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useGroup } from '../../composables/useGroup.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    paper: { type: Object, required: true },
    /** A draft this reader may change. */
    editable: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const { id, group } = useGroup();
const word = (key, params) => t(`consolidation.structure.${key}`, params);
const dialog = useDialog((answer) => emit('changed', answer));

const percent = (share) => formatPercent(share, { locale: locale.value, decimals: decimalsOf(share, 0) });

/* ── The companies ── */
const stated = computed(() => props.paper.members.map((member) => ({ ...member, id: member.company.id })));
const missing = computed(() => {
    const named = new Set(props.paper.members.map(({ company }) => company.id));

    return props.editable ? group.value.companies.filter((company) => !named.has(company.id)).map((company) => ({ id: company.id, company, isMissing: true })) : [];
});
const rows = computed(() => [...stated.value, ...missing.value]);

const columns = computed(() => [
    { key: 'company', label: word('company'), primary: true },
    { key: 'ownership', label: word('ownership'), numeric: true },
    { key: 'control', label: word('control') },
    { key: 'method', label: word('method') },
    { key: 'since', label: word('since') },
    ...(props.editable ? [{ key: 'act', label: '', align: 'end' }] : []),
]);

function since({ joined_on: joined, left_on: left }) {
    return formatList([joined ? word('joined', { on: formatDate(joined, locale.value) }) : null, left ? word('left', { on: formatDate(left, locale.value) }) : null], locale.value);
}

/** The whole structure goes back each time, with one company or one pair put right in it. */
const send = (changes) => api.change(id.value, 'structures', props.paper.id, {
    effective_from: props.paper.effective_from,
    note: props.paper.note,
    members: props.paper.members.map(memberSent),
    rulings: props.paper.rulings.map(rulingSent),
    ...changes,
});

const state = (row) => dialog.ask(async () => {
    const { data: options } = await api.options();
    const methods = Object.fromEntries(options.controls.map((control) => [control.code, control.methods]));
    const isHead = row.company.id === group.value.head?.id;
    const held = row.isMissing ? {} : memberSent(row);
    const isIn = ({ method }) => Boolean(method) && method !== 'excluded';

    return {
        title: word('stateTitle', { company: asWritten(row.company.name) }),
        action: t('app.save'),
        held: isHead ? { ownership: '100', control: 'head', method: 'full', ...held } : held,
        fields: [
            { key: 'control', type: 'choice', label: word('control'), required: true, wide: true, options: choicesOf(options.controls.filter(({ code }) => (code === 'head') === isHead), locale.value) },
            { key: 'method', type: 'choice', label: word('method'), required: true, wide: true, hint: word('methodHint'), options: ({ control }) => choicesOf(methods[control] ?? [], locale.value) },
            { key: 'ownership', type: 'percent', label: word('ownership'), hint: word('ownershipHint'), required: true },
            { key: 'joined_on', type: 'date', label: word('joinedOn'), hint: word('joinedHint'), when: () => !isHead },
            { key: 'left_on', type: 'date', label: word('leftOn'), when: () => !isHead },
            { key: 'investment', type: 'choice', label: word('investment'), wide: true, hint: word('investmentHint'), options: choicesOf(options.investments, locale.value), when: (values) => !isHead && isIn(values) },
            { key: 'basis', type: 'long', label: word('basis'), hint: word('basisHint') },
        ],
        send: (body) => send({
            members: [...props.paper.members.filter(({ company }) => company.id !== row.company.id).map(memberSent), Object.fromEntries(Object.entries({ company_id: row.company.id, ...body }).filter(([, value]) => value !== null))],
        }),
        said: word('saved'),
    };
}, `state-${row.company.id}`);

/* ── One business kept twice ── */
const lookAlike = computed(() => (props.editable ? group.value.one_company_twice.filter(({ company, other }) => !props.paper.rulings.some((ruling) => isAbout(ruling, company, other))) : []));
const pairs = computed(() => [
    ...props.paper.rulings.map((ruling) => ({
        key: `${ruling.company.id}-${ruling.other.id}`,
        name: word('pair', { company: asWritten(ruling.company.name), other: asWritten(ruling.other.name) }),
        about: [
            ruling.counts ? word('counts', { company: asWritten(ruling.counts.name) }) : null,
            ruling.left_out ? word('leftOut', { company: asWritten(ruling.left_out.name) }) : null,
        ],
        quote: ruling.basis,
        state: said(ruling.verdict, locale.value),
        tone: 'neutral',
        ruling,
    })),
    ...lookAlike.value.map(({ company, other, signs }) => ({
        key: `${company.id}-${other.id}`,
        name: word('pair', { company: asWritten(company.name), other: asWritten(other.name) }),
        about: [t('consolidation.overview.twiceBody', { signs: formatList(signs.map((sign) => inSentence(sign, locale.value)), locale.value) })],
        state: word('undecided'),
        tone: 'warning',
        ruling: { company, other },
    })),
]);

const others = (ruling) => props.paper.rulings.filter((one) => !ruling || !isAbout(one, ruling.company, ruling.other)).map(rulingSent);

/** `ruling` is the pair in hand, or null where the reader names two companies themselves. */
const rule = (ruling) => dialog.ask(async () => {
    const { data: options } = await api.options();
    const all = companyOptions(group.value.companies, t);
    const isNew = ruling === null;
    const chosen = ({ company_id: one, other_company_id: two }) => (isNew ? all.filter(({ value }) => [one, two].includes(String(value))) : companyOptions([ruling.company, ruling.other], t));

    return {
        title: isNew ? word('newPair') : word('pairTitle'),
        action: t('app.save'),
        body: word('pairBody'),
        held: isNew ? {} : { verdict: ruling.verdict?.code, counts_company_id: ruling.counts?.id, basis: ruling.basis },
        fields: [
            ...(isNew ? [
                { key: 'company_id', type: 'choice', label: word('oneCompany'), required: true, options: all },
                { key: 'other_company_id', type: 'choice', label: word('otherCompany'), required: true, options: ({ company_id: one }) => all.filter(({ value }) => String(value) !== one) },
            ] : []),
            { key: 'verdict', type: 'choice', label: word('verdict'), required: true, wide: true, options: choicesOf(options.verdicts, locale.value) },
            { key: 'counts_company_id', type: 'choice', label: word('whichCounts'), hint: word('whichCountsHint'), required: true, wide: true, options: chosen, when: ({ verdict }) => verdict === 'same' },
            { key: 'basis', type: 'long', label: word('basis') },
        ],
        send: (body) => {
            const [one, two] = isNew ? [Number(body.company_id), Number(body.other_company_id)] : [ruling.company.id, ruling.other.id];

            return send({ rulings: [...others(ruling), {
                company_id: one, other_company_id: two, verdict: body.verdict,
                ...(body.counts_company_id ? { counts_company_id: Number(body.counts_company_id) } : {}),
                ...(body.basis ? { basis: body.basis } : {}),
            }] });
        },
        said: word('saved'),
    };
}, 'pair');

const forget = (ruling) => dialog.ask({
    title: word('forgetTitle'),
    action: word('forget'),
    body: word('pair', { company: asWritten(ruling.company.name), other: asWritten(ruling.other.name) }),
    danger: true,
    send: () => send({ rulings: others(ruling) }),
    said: word('saved'),
});
</script>

<template>
  <PageSection :title="word('members')" :subtitle="editable ? word('membersBody') : null" :framed="rows.length > 0">
    <DataTable v-if="rows.length > 0" :columns="columns" :rows="rows">
      <template #cell-company="{ row }">
        <bdi class="name">{{ row.company.name }}</bdi>
        <span v-if="row.isMissing" class="aside aside--open">{{ word('notStated') }}</span>
        <span v-if="row.investment" class="aside">{{ said(row.investment, locale) }}</span>
        <span v-if="row.basis" class="aside"><bdi>{{ row.basis }}</bdi></span>
      </template>
      <template #cell-ownership="{ row }"><template v-if="row.ownership">{{ percent(row.ownership) }}</template></template>
      <template #cell-control="{ row }">{{ asCell(row.control, locale) }}</template>
      <template #cell-method="{ row }">{{ asCell(row.method, locale) }}</template>
      <template #cell-since="{ row }">{{ isolateFigures(since(row)) }}</template>
      <template #cell-act="{ row }">
        <UiButton size="sm" :variant="row.isMissing ? 'secondary' : 'ghost'" :loading="dialog.opening.value === `state-${row.company.id}`" :aria-label="word('stateTitle', { company: row.company.name })" @click="state(row)">{{ row.isMissing ? word('state') : t('app.edit') }}</UiButton>
      </template>
    </DataTable>
    <NothingYet v-else :text="word('none')" />
  </PageSection>

  <PageSection v-if="pairs.length > 0 || editable" :title="word('pairs')" :subtitle="word('pairsBody')">
    <template v-if="editable" #actions><UiButton size="sm" @click="rule(null)">{{ word('newPair') }}</UiButton></template>
    <RowList v-if="pairs.length > 0" :rows="pairs">
      <template v-if="editable" #acts="{ row }">
        <UiButton size="sm" :variant="row.ruling.verdict ? 'ghost' : 'secondary'" @click="rule(row.ruling)">{{ row.ruling.verdict ? t('app.edit') : word('decide') }}</UiButton>
        <UiButton v-if="row.ruling.verdict" size="sm" variant="ghost" @click="forget(row.ruling)">{{ word('forget') }}</UiButton>
      </template>
    </RowList>
    <NothingYet v-else :text="word('noPairs')" />
  </PageSection>

  <LegalDialog :dialog="dialog" />
</template>

<style scoped>
.name { font-weight: 500; }
.aside { display: block; max-width: 34rem; font-size: var(--type-0); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.aside--open { font-weight: 500; color: var(--warning-text); }
</style>
