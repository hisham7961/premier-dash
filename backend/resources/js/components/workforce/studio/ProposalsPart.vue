<script setup>
/*
 * Who could be taken in, or helped, and why: each reason with its count and its day, what it would need and cost, and
 * whether somebody there or a shared specialist would do. A proposal makes nobody and gives nothing.
 */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import MoneyText from '../../MoneyText.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import OpenableName from '../../OpenableName.vue';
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

const newFor = (one) => ({ path: '/workforce/studio/new', query: { from: `role:${one.role.key}`, proposal: one.key } });
</script>

<template>
  <WorkforceRegion :title="word('title')" :subtitle="now ? word('asOf', { when: formatDate(now.as_of, locale) }) : null" :resource="resource" :is-empty="(answer) => answer.data.proposals.length === 0 && answer.data.put_aside.length === 0" :empty="word('none')">
    <p v-if="now.proposals.length === 0" class="quiet">{{ word('none') }}</p>
    <ul class="proposals">
      <li v-for="one in now.proposals" :key="one.key" class="proposal">
        <div class="proposal__what">
          <h3>{{ titleOf(one) }}</h3>
          <p v-if="one.role?.about && one.kind.key === 'appoint'" class="quiet">{{ own(one.role, 'about') }}</p>
          <ul class="proposal__why"><li v-for="why in one.reasons" :key="why.key">{{ isolateFigures(own(why)) }} <small>{{ word('counted', { when: formatDate(why.as_of, locale) }) }}</small></li></ul>
        </div>
        <dl class="proposal__facts">
          <div v-if="one.skills.length > 0"><dt>{{ word('skills') }}</dt><dd>{{ listed(one.skills) }}</dd></div>
          <div v-if="one.level"><dt>{{ word('level') }}</dt><dd>{{ t(`workforce.parts.level.names.${one.level}`) }}</dd></div>
          <div v-if="one.risk"><dt>{{ word('risk') }}</dt><dd>{{ own(one.risk) }}</dd></div>
          <div><dt>{{ word('cost') }}</dt><dd v-if="one.cost.state === 'estimated'">{{ word('usual') }} <MoneyText :value="one.cost.usual" :currency="one.cost.currency" />{{ locale === 'ar' ? '،' : ',' }} {{ word('most') }} <MoneyText :value="one.cost.most" :currency="one.cost.currency" /></dd><dd v-else>{{ own(one.cost, 'said') }}</dd></div>
          <div v-if="one.instead.here.length > 0"><dt>{{ word('here') }}</dt><dd><template v-for="(who, n) in one.instead.here" :key="who.id"><template v-if="n > 0">{{ locale === 'ar' ? '، ' : ', ' }}</template><OpenableName :to="`/workforce/employees/${who.id}`"><bdi>{{ own(who) }}</bdi></OpenableName></template></dd></div>
          <div v-if="one.instead.shared.length > 0"><dt>{{ word('shared') }}</dt><dd>{{ listed(one.instead.shared) }}</dd></div>
        </dl>
        <div class="proposal__acts">
          <OpenableLink v-if="one.may.includes('begin')" class="act" :to="newFor(one)">{{ word('begin') }}</OpenableLink>
          <template v-else-if="one.kind.key !== 'appoint'"><OpenableLink v-for="who in one.employees" :key="who.id" class="act" :to="`/workforce/employees/${who.id}`">{{ word('openWho', { name: asWritten(own(who)) }) }}</OpenableLink></template>
          <UiButton v-if="one.may.includes('renew')" size="sm" :aria-label="`${word('renew')}: ${titleOf(one)}`" @click="renew(one)">{{ word('renew') }}</UiButton>
          <UiButton v-if="one.may.includes('put_aside')" size="sm" variant="ghost" :aria-label="`${word('aside')}: ${titleOf(one)}`" @click="putAside(one)">{{ word('aside') }}</UiButton>
        </div>
      </li>
    </ul>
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
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.proposals, .aside, .proposal__why { list-style: none; margin: 0; padding: 0; }
.proposal { display: grid; grid-template-columns: minmax(0, 6fr) minmax(0, 5fr) auto; gap: var(--space-3) var(--space-5); padding: var(--space-4) 0; border-block-end: 1px solid var(--border); }
.proposal h3 { margin: 0 0 var(--space-1); font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); }
.proposal__why { margin-block-start: var(--space-2); display: grid; gap: var(--space-1); line-height: var(--leading-body); }
.proposal__why small, .aside small { font-size: var(--type-0); color: var(--text-muted); }
.proposal__facts { margin: 0; display: grid; gap: var(--space-2); align-content: start; font-size: var(--type-1); line-height: var(--leading-body); }
.proposal__facts div { display: grid; grid-template-columns: 110px minmax(0, 1fr); gap: var(--space-2); }
dt { color: var(--text-muted); }
dd { margin: 0; }
.proposal__acts { display: grid; gap: var(--space-1); align-content: start; justify-items: start; }
.act { display: inline-flex; align-items: center; min-height: 40px; color: var(--brand-ink); font-weight: 500; }
.aside li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); padding: var(--space-2) 0; line-height: var(--leading-body); }
@media (max-width: 900px) { .proposal { grid-template-columns: minmax(0, 1fr); } .proposal__acts { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); } }
</style>
