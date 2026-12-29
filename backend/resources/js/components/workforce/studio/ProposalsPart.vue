<script setup>
/*
 * Who could be taken in, or helped, and why. Proposals of one kind stand together: what all of them say (the reason, the day it was
 * counted, the cost) is said once over them, and each one holds only its own: who, how much speaks for it, which skills. A proposal
 * makes nobody and gives nothing.
 */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Piece from '../../layout/Piece.vue';
import ProposalOne from './ProposalOne.vue';
import UiButton from '../../UiButton.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

const emit = defineEmits(['changed']);

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.proposals.${key}`, values);
const office = useWorkforceApi();
const resource = useWorkforceResource((ask) => ask('/studio/proposals'));
const now = computed(() => resource.data.value?.data ?? null);
const own = (row, what = 'name') => inLocale(row, what, locale.value);
const listed = (rows) => formatList(rows.map((one) => own(one)).filter(Boolean), locale.value);

const dialog = useDialog(() => { resource.load(); emit('changed'); });
const titleOf = (one) => word(`titles.${one.kind.key}`, { role: asWritten(own(one.role)), who: asWritten(listed(one.employees)), skill: asWritten(own(one.skill)) });

const putAside = (one) => dialog.ask({
    title: word('asideTitle', { what: titleOf(one) }), body: word('asideBody'), action: word('aside'), said: word('isAside'),
    fields: [{ key: 'because', type: 'long', label: word('because'), required: true }],
    send: ({ because }) => office.post('/studio/proposals/put-aside', { key: one.key, because }),
}, `aside ${one.key}`);
const renew = (one) => dialog.ask({ title: word('renewTitle', { who: asWritten(listed(one.employees)) }), body: word('renewBody'), action: word('renew'), said: word('isRenewed'), send: () => office.post('/studio/proposals/renew', { key: one.key }) }, `renew ${one.key}`);
const takeBack = (one) => dialog.ask({ title: word('backTitle'), body: word('backBody'), action: word('back'), said: word('isBack'), send: () => office.post(`/studio/proposals/answers/${one.id}/take-back`) }, `back ${one.id}`);

/** A reason ends in its count. Where every one of a kind has the same reason it is said over them, and the count stands with each. */
const withoutCount = ({ name, name_ar: ar, count }) => (locale.value === 'ar' ? ar ?? name : name ?? ar)?.replace(new RegExp(`[:،,]?\\s*\\u2066?${count}\\u2069?\\s*\\.?$`), '') ?? '';
/** What all of a kind say alike. */
const alike = (rows, of) => (rows.length > 1 && new Set(rows.map((one) => JSON.stringify(of(one)))).size === 1 ? of(rows[0]) : null);
const groups = computed(() => [...Map.groupBy(now.value.proposals, ({ kind }) => kind.key).values()].map((rows) => ({
    key: rows[0].kind.key, name: own(rows[0].kind), rows,
    reasons: alike(rows, (one) => one.reasons.map((why) => ({ key: why.key, day: why.as_of, name: withoutCount(why) }))),
    cost: alike(rows, (one) => (one.cost.state === 'estimated' ? null : own(one.cost, 'said'))),
})));
const newFor = (one) => ({ path: '/workforce/studio/new', query: { from: `role:${one.role.key}`, proposal: one.key } });
</script>

<template>
  <WorkforceRegion :title="word('title')" :subtitle="now ? word('asOf', { when: formatDate(now.as_of, locale) }) : null" plain :resource="resource" :is-empty="(answer) => answer.data.proposals.length === 0 && answer.data.put_aside.length === 0" :empty="word('none')">
    <p v-if="now.proposals.length === 0" class="quiet">{{ word('none') }}</p>
    <div class="kinds">
      <Piece v-for="group in groups" :key="group.key" as="section" class="kind">
        <header v-if="group.rows.length > 1">
          <h3>{{ group.name }}</h3>
          <p v-for="why in group.reasons ?? []" :key="why.key">{{ why.name }}. <small>{{ isolateFigures(word('counted', { when: formatDate(why.day, locale) })) }}</small></p>
          <p v-if="group.cost" class="quiet">{{ group.cost }}</p>
        </header>
        <ul :class="{ 'kind__all--one': group.rows.length === 1 }">
          <li v-for="one in group.rows" :key="one.key">
            <ProposalOne :one="one" :title="titleOf(one)" :reasons-said="group.reasons !== null" :cost-said="group.cost !== null" :alone="group.rows.length === 1">
              <OpenableLink v-if="one.may.includes('begin')" class="act" :to="newFor(one)">{{ word('begin') }}</OpenableLink>
              <UiButton v-if="one.may.includes('renew')" size="sm" :aria-label="`${word('renew')}: ${titleOf(one)}`" @click="renew(one)">{{ word('renew') }}</UiButton>
              <UiButton v-if="one.may.includes('put_aside')" size="sm" variant="ghost" :aria-label="`${word('aside')}: ${titleOf(one)}`" @click="putAside(one)">{{ word('aside') }}</UiButton>
            </ProposalOne>
          </li>
        </ul>
      </Piece>
    </div>
    <p v-if="now.more > 0" class="quiet">{{ tn('workforce.studio.proposals.more', now.more) }}</p>
    <FoldedPart v-if="now.put_aside.length > 0" :label="tn('workforce.studio.proposals.putAside', now.put_aside.length)">
      <ul class="aside">
        <li v-for="one in now.put_aside" :key="one.id">
          <span><strong>{{ own(one.role) ?? own(one.kind) }}</strong> <bdi>{{ one.because }}</bdi> <small>{{ isolateFigures([own(one.by), formatDate(one.at, locale)].filter(Boolean).join(locale === 'ar' ? '، ' : ', ')) }}</small></span>
          <UiButton v-if="one.may.includes('take_back')" size="sm" :aria-label="`${word('back')}: ${own(one.role) ?? own(one.kind)}`" @click="takeBack(one)">{{ word('back') }}</UiButton>
        </li>
      </ul>
    </FoldedPart>
    <LegalDialog :dialog="dialog" />
  </WorkforceRegion>
</template>

<style scoped>
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.kinds { display: grid; gap: var(--frame-gap); }
.kinds ul, .aside { list-style: none; margin: 0; padding: 0; }
.kind { container-type: inline-size; display: grid; gap: var(--space-5); padding: var(--space-5) var(--space-6); }
.kind header { display: grid; gap: var(--space-1); max-width: 78ch; line-height: var(--leading-body); }
.kind :is(h3, p) { margin: 0; }
.kind h3 { font-size: var(--type-3); font-weight: var(--weight-name); }
.kind small, .aside small { font-size: var(--type-0); color: var(--text-3); }
.kind ul { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5) var(--space-7); }
.act { display: inline-flex; align-items: center; min-height: 40px; font-weight: var(--weight-name); color: var(--text); text-decoration-line: underline; }
.aside li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); padding: var(--space-2) 0; line-height: var(--leading-body); }
@container (min-width: 860px) { .kind ul:not(.kind__all--one) { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
