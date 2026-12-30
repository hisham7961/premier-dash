<script setup>
/*
 * Who belongs to the group and how much of each it owns, each company a band filled as far as that, with how it is controlled and taken in
 * under it; and which of the companies that look like one business kept twice are. A draft is written one company at a time, each saved as
 * it is stated: what is not stated yet stands first and open.
 */
import { computed } from 'vue';
import HeldCompanies from './HeldCompanies.vue';
import LegalDialog from '../legal/LegalDialog.vue';
import NothingYet from '../legal/NothingYet.vue';
import Sheet from '../layout/Sheet.vue';
import SheetPart from '../layout/SheetPart.vue';
import StatusChip from '../StatusChip.vue';
import UiButton from '../UiButton.vue';
import { asWritten, calledBy } from '../../lib/bilingual.js';
import { asCell, choicesOf, companyOptions, inSentence, isAbout, memberSent, rulingSent, said } from '../../lib/consolidation.js';
import { formatDate, formatFacts, formatList } from '../../lib/format.js';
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

/* ── The companies ── */
const stated = computed(() => props.paper.members.map((member) => ({ ...member, id: member.company.id })));
const missing = computed(() => {
    const named = new Set(props.paper.members.map(({ company }) => company.id));

    return props.editable ? group.value.companies.filter((company) => !named.has(company.id)).map((company) => ({ id: company.id, company, isMissing: true })) : [];
});
function since({ joined_on: joined, left_on: left }) {
    return formatList([joined ? word('joined', { on: formatDate(joined, locale.value) }) : null, left ? word('left', { on: formatDate(left, locale.value) }) : null], locale.value);
}

const rows = computed(() => [...missing.value, ...stated.value].map((member) => ({
    key: member.id, member, name: member.company.name, isHead: member.company.id === group.value.head?.id,
    mark: formatFacts([member.company.currency, member.company.connection ? asWritten(member.company.connection.name) : null], locale.value),
    share: member.ownership ?? null,
    out: member.method?.code === 'excluded' || Boolean(member.left_on),
    says: member.isMissing ? [] : [
        member.company.id === group.value.head?.id || !member.control ? asCell(member.method, locale.value) : formatFacts([asCell(member.control, locale.value), said(member.method, locale.value)], locale.value),
        since(member), member.investment ? said(member.investment, locale.value) : null,
    ],
})));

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
        about: [],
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
  <Sheet :title="word('members')" :notes="editable ? [word('membersBody')] : []">
    <SheetPart>
      <HeldCompanies v-if="rows.length > 0" :label="word('members')" :items="rows">
        <template v-if="editable" #acts="{ item }">
          <UiButton size="sm" :variant="item.member.isMissing ? 'primary' : 'ghost'" :loading="dialog.opening.value === `state-${item.key}`" :aria-label="calledBy(item.member.isMissing ? word('state') : t('app.edit'), word('stateTitle', { company: item.name }), item.name)" @click="state(item.member)">{{ item.member.isMissing ? word('state') : t('app.edit') }}</UiButton>
        </template>
        <template #under="{ item }"><blockquote v-if="item.member.basis" class="rests"><bdi>{{ item.member.basis }}</bdi></blockquote></template>
      </HeldCompanies>
      <NothingYet v-else :text="word('none')" />
    </SheetPart>
  </Sheet>

  <Sheet v-if="pairs.length > 0 || editable" :title="word('pairs')" :notes="pairs.length > 0 ? [word('pairsBody')] : []">
    <template v-if="editable" #acts><UiButton size="sm" @click="rule(null)">{{ word('newPair') }}</UiButton></template>
    <SheetPart>
      <ul v-if="pairs.length > 0" class="pairs">
        <li v-for="pair in pairs" :key="pair.key" :class="{ 'is-open': !pair.ruling.verdict }">
          <div class="pairs__names">
            <span v-for="company in [pair.ruling.company, pair.ruling.other]" :key="company.id" :class="{ 'is-out': pair.ruling.left_out?.id === company.id }"><b><bdi>{{ company.name }}</bdi></b><small v-if="pair.ruling.counts?.id === company.id || pair.ruling.left_out?.id === company.id">{{ word(pair.ruling.counts?.id === company.id ? 'itCounts' : 'itIsOut') }}</small></span>
          </div>
          <div class="pairs__says">
            <StatusChip :tone="pair.tone" :label="pair.state" />
            <p v-for="line in pair.about" :key="line">{{ line }}</p>
            <blockquote v-if="pair.quote"><bdi>{{ pair.quote }}</bdi></blockquote>
          </div>
          <div v-if="editable" class="pairs__acts">
            <UiButton size="sm" :variant="pair.ruling.verdict ? 'ghost' : 'primary'" @click="rule(pair.ruling)">{{ pair.ruling.verdict ? t('app.edit') : word('decide') }}</UiButton>
            <UiButton v-if="pair.ruling.verdict" size="sm" variant="ghost" @click="forget(pair.ruling)">{{ word('forget') }}</UiButton>
          </div>
        </li>
      </ul>
      <NothingYet v-else :text="word('noPairs')" />
    </SheetPart>
  </Sheet>

  <LegalDialog :dialog="dialog" />
</template>

<style scoped>
.rests { max-inline-size: 60ch; margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.pairs { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.pairs li { display: grid; gap: var(--space-3); }
.pairs__names { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-1); }
.pairs__names span { display: grid; align-content: center; min-block-size: 64px; padding: var(--space-3) var(--space-4); border-radius: var(--corner-inner); background: var(--violet-fill); color: var(--violet-on); overflow-wrap: anywhere; }
.pairs__names b { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.pairs__names small { font-size: var(--type-1); }
.pairs__names .is-out, .is-open .pairs__names span { background: repeating-linear-gradient(135deg, color-mix(in srgb, var(--violet) 34%, transparent) 0 2px, transparent 2px 9px), var(--up); color: var(--text); }
.pairs__says { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.pairs__says p { margin: 0; }
.pairs__says blockquote { flex-basis: 100%; margin: 0; color: var(--text); }
.pairs__acts { display: flex; gap: var(--space-2); }
</style>
