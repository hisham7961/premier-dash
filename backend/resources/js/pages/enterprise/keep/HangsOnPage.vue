<script setup>
/* What the company hangs on: what the center found and asks about, what a person says of each thing, and what could take over. */
import { computed } from 'vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import UiButton from '../../../components/UiButton.vue';
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import { named } from '../../../lib/enterprise/named.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAct } from '../../../composables/useAct.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useNamedRow } from '../../../composables/useNamedRow.js';
import { useSpans } from '../../../components/enterprise/keep/useSpans.js';
import { useUiStore } from '../../../stores/ui.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.keep.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const { span } = useSpans();
const api = useEnterpriseApi();
const { scope } = useEnterpriseView();
const told = useEnterpriseResource((ask) => ask('/continuity/things'));
const things = computed(() => told.data.value?.data.things ?? []);
const ties = computed(() => told.data.value?.data.ties ?? []);
const may = computed(() => told.data.value?.meta ?? {});
const dialog = useDialog(() => told.load());
const { busy, run } = useAct();

const name = (id) => say(things.value.find((one) => one.id === id)?.name);
const list = (ids) => ids.map((id) => named(name(id))).join(locale.value === 'ar' ? '، ' : ', ');
const of = (one, how) => ties.value.filter((tie) => tie.thing === one.id && tie.how === how && tie.state === 'stands');
const asked = computed(() => things.value.filter(({ state }) => state === 'proposed'));
const askedTies = computed(() => ties.value.filter((tie) => tie.state === 'proposed'));
const standing = computed(() => things.value.filter(({ state }) => state === 'stands'));
const { named: marked } = useNamedRow('thing', () => things.value.map(({ id }) => `thing:${id}`));

const row = (one) => ({
    key: one.id, id: `thing:${one.id}`, marked: marked.value === `thing:${one.id}`, one, name: say(one.name), quote: one.note,
    state: say(one.weight_title), tone: { critical: 'danger', important: 'warning' }[one.weight] ?? 'neutral',
    about: [
        say(one.kind_title),
        of(one, 'needs').length > 0 ? word('needs', { what: list(of(one, 'needs').map(({ on }) => on)) }) : null,
        one.hangs.length > 0 ? word('hangs', { what: one.hangs.map((its) => named(say(its.name))).join(locale.value === 'ar' ? '، ' : ', ') }) : null,
        ...of(one, 'instead').map((tie) => word('instead', { what: named(name(tie.on)), how: say(tie.readiness_title) })),
        one.bears_minutes ? word('bears', { span: span(one.bears_minutes) }) : null,
        ...one.weak.map((weak) => ({ text: say(weak.says), tone: weak.kind === 'single' && one.weight === 'critical' ? 'danger' : null })),
    ],
});
const rows = computed(() => standing.value.map(row));
const found = computed(() => asked.value.map((one) => ({ key: one.id, id: `thing:${one.id}`, marked: marked.value === `thing:${one.id}`, one, name: say(one.name), about: [say(one.kind_title)] })));
const between = computed(() => askedTies.value.filter((tie) => things.value.some(({ id, state }) => id === tie.thing && state === 'stands') && things.value.some(({ id, state }) => id === tie.on && state === 'stands'))
    .map((tie) => ({ key: `tie-${tie.id}`, tie, name: word('tieLine', { thing: named(name(tie.thing)), on: named(name(tie.on)) }) })));

const known = (rowsOf) => rowsOf.map(({ id, lock_version }) => ({ id, lock_version }));
const answer = (isYes, some, between_ = []) => run(async () => {
    await api.post('/continuity/decide', { is_yes: isYes, things: known(some), ties: known(between_) });
    useUiStore().toast(word(isYes ? 'confirmed' : 'dropped'), 'success');
    await told.load();
});
const look = () => run(async () => {
    const { data } = await api.post('/continuity/look');
    useUiStore().toast(data.found > 0 ? word('foundSome', { n: data.found }) : word('foundNothing'), 'success');
    await told.load();
});

const choice = (group, keys) => keys.map((value) => ({ value, label: word(`${group}.${value}`) }));
const about = () => [
    { key: 'weight', type: 'choice', label: word('weight'), options: choice('weights', ['critical', 'important', 'helpful']) },
    { key: 'bears_minutes', type: 'number', label: word('bearsField'), hint: word('bearsHint') },
    { key: 'share', type: 'percent', label: word('share'), hint: word('shareHint') },
    { key: 'share_of', type: 'choice', label: word('shareOf'), options: choice('sharesOf', ['sales', 'payments', 'parcels', 'purchases', 'work']), when: ({ share }) => Boolean(share) },
    { key: 'note', type: 'long', label: word('note'), wide: true },
];
const add = () => dialog.ask({
    title: word('addTitle'), action: word('add'), body: word('addMeans'),
    fields: [{ key: 'kind', type: 'choice', label: word('kind'), required: true, options: choice('kinds', ['process', 'service', 'supplier', 'payer', 'carrier', 'store', 'cloud', 'app', 'connection', 'role']) }, { key: 'name', type: 'text', label: word('name'), required: true }, ...about()],
    send: (body) => api.post('/continuity/things', body),
});
const change = (one) => dialog.ask({
    title: word('changeTitle', { what: named(say(one.name)) }), body: word('changeMeans'),
    held: { weight: one.weight, bears_minutes: one.bears_minutes, share: one.share?.state === 'estimated' ? one.share.value : null, share_of: one.share_of, note: one.note }, fields: about(),
    send: (body) => api.put(`/continuity/things/${one.id}`, { ...body, lock_version: one.lock_version }),
});
const tie = (one) => dialog.ask({
    title: word('tieTitle', { what: named(say(one.name)) }), action: word('tieDo'), body: word('tieMeans'), held: { how: 'needs' },
    fields: [
        { key: 'how', type: 'choice', label: word('how'), required: true, options: choice('hows', ['needs', 'instead']) },
        { key: 'on', type: 'choice', label: word('on'), required: true, options: standing.value.filter(({ id }) => id !== one.id).map((its) => ({ value: its.id, label: say(its.name) })) },
        { key: 'readiness', type: 'choice', label: word('readiness'), options: choice('readinesses', ['named', 'set_up', 'tried']), when: ({ how }) => how === 'instead', required: true },
        { key: 'because', type: 'text', label: word('because') },
    ],
    send: (body) => api.post('/continuity/ties', { ...body, thing: one.id }),
});
const risk = (one) => dialog.ask({
    title: word('riskTitle', { what: named(say(one.name)) }), action: word('riskDo'), body: word('riskMeans'),
    fields: [
        { key: 'severity', type: 'choice', label: word('severity'), required: true, options: choice('severities', ['low', 'medium', 'high', 'critical']) },
        { key: 'likelihood', type: 'choice', label: word('likelihood'), required: true, options: choice('likelihoods', ['rare', 'unlikely', 'possible', 'likely', 'almost_certain']) },
    ],
    send: (body) => api.post(`/continuity/things/${one.id}/risk`, body),
});
const plan = (one) => ({ path: one.plan ? `/enterprise/excellence/plans/${one.plan}` : '/enterprise/excellence/plans', query: { entity: scope.value?.id, ...(one.plan ? {} : { thing: one.id }) } });
</script>

<template>
  <EnterprisePage :title="t('enterprise.keep.pages.hangsOn')" :subtitle="word('hangsOnSays')">
    <template v-if="may.may_keep" #actions>
      <UiButton :disabled="busy" @click="look">{{ word('look') }}</UiButton>
      <UiButton variant="primary" @click="add">{{ word('add') }}</UiButton>
    </template>
    <ResourceState :resource="told" :rows="7">
      <PageSection v-if="found.length > 0 || between.length > 0" :title="word('found')" :subtitle="word('foundSays')">
        <template v-if="may.may_keep" #actions><UiButton size="sm" variant="secondary" :disabled="busy" @click="answer(true, asked, askedTies)">{{ word('confirmAll') }}</UiButton></template>
        <RowList :rows="[...found, ...between]">
          <template v-if="may.may_keep" #acts="{ row: its }">
            <UiButton size="sm" variant="secondary" :disabled="busy" @click="answer(true, its.one ? [its.one] : [], its.tie ? [its.tie] : [])">{{ word('confirm') }}</UiButton>
            <UiButton size="sm" variant="ghost" :disabled="busy" @click="answer(false, its.one ? [its.one] : [], its.tie ? [its.tie] : [])">{{ word('drop') }}</UiButton>
          </template>
        </RowList>
      </PageSection>
      <PageSection :title="word('standing')" :subtitle="word('standingSays')">
        <NothingYet v-if="rows.length === 0" :text="word('nothing')" />
        <RowList v-else :rows="rows">
          <template #aside="{ row: its }"><p v-if="its.one.share" class="share"><ViewFigure :metric="its.one.share" /> <span>{{ say(its.one.share_of_title) }}</span></p></template>
          <template #within="{ row: its }">
            <p v-if="its.one.has_risk" class="note"><OpenableLink v-if="its.one.risk" :to="its.one.risk">{{ word('openRisk') }}</OpenableLink><template v-else>{{ word('hasRisk') }}</template></p>
          </template>
          <template #acts="{ row: its }">
            <UiButton v-if="its.one.plan || may.may_keep" size="sm" variant="secondary" :to="plan(its.one)">{{ word(its.one.plan ? 'openPlan' : 'writePlan') }}</UiButton>
            <template v-if="may.may_keep">
              <UiButton size="sm" variant="ghost" @click="change(its.one)">{{ word('change') }}</UiButton>
              <UiButton v-if="standing.length > 1" size="sm" variant="ghost" @click="tie(its.one)">{{ word('tie') }}</UiButton>
              <UiButton v-if="may.may_open_a_risk && !its.one.has_risk" size="sm" variant="ghost" @click="risk(its.one)">{{ word('risk') }}</UiButton>
              <UiButton v-if="!its.one.plan" size="sm" variant="ghost" :disabled="busy" @click="answer(false, [its.one])">{{ word('drop') }}</UiButton>
            </template>
          </template>
        </RowList>
      </PageSection>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.share { margin: 0; font-size: var(--type-1); }
.share span { font-size: var(--type-1); color: var(--text-muted); }
.note { margin: var(--space-1) 0 0; font-size: var(--type-1); color: var(--text-muted); }
</style>
