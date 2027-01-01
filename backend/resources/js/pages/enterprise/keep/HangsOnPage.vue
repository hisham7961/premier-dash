<script setup>
/*
 * What the company hangs on. Which of it hurts first when it is gone, and what holds then? Every thing stands on the ring of the time the company can
 * be without it, coral where there is neither a plan nor anything to take over. Beside it on lime what the center found and asks about, or the first
 * thing nothing holds for. Then each by how much it matters, with its plan as the one act and the rest of what can be done behind a word.
 */
import { computed, ref } from 'vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import ThingRow from '../../../components/enterprise/keep/ThingRow.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import WithoutIt from '../../../components/enterprise/keep/WithoutIt.vue';
import { calledBy, inOneLine } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { onSignal } from '../../../lib/signal.js';
import { glide } from '../../../lib/motion.js';
import { named } from '../../../lib/enterprise/named.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAct } from '../../../composables/useAct.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useNamedRow } from '../../../composables/useNamedRow.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useSpans } from '../../../components/enterprise/keep/useSpans.js';
import { useUiStore } from '../../../stores/ui.js';
import { away, toward } from '../../../lib/pointed.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.keep.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const { span, spanOf } = useSpans();
const api = useEnterpriseApi();
const { scope } = useEnterpriseView();
const told = useEnterpriseResource((ask) => ask('/continuity/things'));
const things = computed(() => told.data.value?.data.things ?? []);
const ties = computed(() => told.data.value?.data.ties ?? []);
const may = computed(() => told.data.value?.meta ?? {});
const dialog = useDialog(() => told.load());
const { busy, run } = useAct();
const isPhone = useNarrow('row');

const name = (id) => say(things.value.find((one) => one.id === id)?.name);
const list = (ids) => ids.map((id) => named(name(id))).join(locale.value === 'ar' ? '، ' : ', ');
const of = (one, how) => ties.value.filter((tie) => tie.thing === one.id && tie.how === how && tie.state === 'stands');
const asked = computed(() => things.value.filter(({ state }) => state === 'proposed'));
const askedTies = computed(() => ties.value.filter((tie) => tie.state === 'proposed'));
const standing = computed(() => things.value.filter(({ state }) => state === 'stands'));
const { named: marked } = useNamedRow('thing', () => things.value.map(({ id }) => `thing:${id}`));

/** Something holds when it is gone: a plan that is written, or another thing that could take over. */
const isCovered = (one) => Boolean(one.plan) || of(one, 'instead').length > 0;
const shareOf = (one) => (one.share?.value !== null && one.share?.value !== undefined && Number.isFinite(Number(one.share.value)) ? Math.min(100, Math.max(0, Number(one.share.value))) : null);
const lineOf = (rowsOf) => inOneLine(rowsOf.map((its) => named(its)), locale.value);
const row = (one) => ({
    id: `thing:${one.id}`, one, name: say(one.name), kind: say(one.kind_title), quote: one.note, isCovered: isCovered(one), plan: plan(one),
    share: shareOf(one), shareOf: say(one.share_of_title), bears: one.bears_minutes ? span(one.bears_minutes) : null,
    ties: [
        of(one, 'needs').length > 0 ? word('needs', { what: list(of(one, 'needs').map(({ on }) => on)) }) : null,
        one.hangs.length > 0 ? word('hangs', { what: lineOf(one.hangs.map((its) => say(its.name))) }) : null,
        ...of(one, 'instead').map((tie) => word('instead', { what: named(name(tie.on)), how: say(tie.readiness_title) })),
    ].filter(Boolean),
    weak: one.weak.map((weak) => ({ text: say(weak.says), isGrave: weak.kind === 'single' && one.weight === 'critical' })),
});
const WEIGHTS = ['critical', 'important', 'helpful', null];
const groups = computed(() => WEIGHTS.map((weight) => ({ key: weight ?? 'unsaid', title: weight ? word(`weights.${weight}`) : word('weightUnsaid'), rows: standing.value.filter((one) => (one.weight ?? null) === weight).sort((one, other) => (one.bears_minutes ?? Infinity) - (other.bears_minutes ?? Infinity) || 0).map(row) })).filter(({ rows }) => rows.length > 0));

/* The rings: what somebody said the company can be without for so long. The others are named under them. */
const near = ref(null);
const timed = computed(() => standing.value.filter(({ bears_minutes: minutes }) => minutes).sort((one, other) => one.bears_minutes - other.bears_minutes));
const MOST = 12;
const bodies = computed(() => timed.value.slice(0, MOST).map((one) => ({ key: one.id, name: say(one.name), minutes: one.bears_minutes, share: shareOf(one), isCovered: isCovered(one) })));
const untimed = computed(() => standing.value.filter(({ bears_minutes: minutes }) => !minutes));
const goTo = (id) => { near.value = id; document.getElementById(`thing:${id}`)?.scrollIntoView?.({ block: 'center', behavior: glide() }); };
const count = (n) => formatNumber(n, { locale: locale.value });
/** The first that hurts and nothing holds for: by how much it matters, then by how soon. */
const bare = computed(() => WEIGHTS.flatMap((weight) => [...timed.value, ...untimed.value].filter((one) => (one.weight ?? null) === weight && !isCovered(one))));
const found = computed(() => asked.value.map((one) => ({ key: one.id, id: `thing:${one.id}`, marked: marked.value === `thing:${one.id}`, one, name: say(one.name), about: say(one.kind_title) })));
const between = computed(() => askedTies.value.filter((tie) => things.value.some(({ id, state }) => id === tie.thing && state === 'stands') && things.value.some(({ id, state }) => id === tie.on && state === 'stands'))
    .map((tie) => ({ key: `tie-${tie.id}`, tie, name: word('tieLine', { thing: named(name(tie.thing)), on: named(name(tie.on)) }) })));

const questions = computed(() => [...found.value, ...between.value]);
/** What has room on the lime piece is answered there; the others stand under it. */
const first = computed(() => questions.value.slice(0, standing.value.length > 0 ? 3 : 8));
const rest = computed(() => questions.value.slice(first.value.length));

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
    { key: 'bears_minutes', type: 'number', label: word('bearsField'), hint: word('bearsHint'), reads: spanOf },
    { key: 'share', type: 'percent', label: word('share'), hint: word('shareHint'), rest: true },
    { key: 'share_of', type: 'choice', label: word('shareOf'), options: choice('sharesOf', ['sales', 'payments', 'parcels', 'purchases', 'work']), when: ({ share }) => Boolean(share), rest: true },
    { key: 'note', type: 'long', label: word('note'), wide: true, rest: true },
];
const add = () => dialog.ask({
    title: word('addTitle'), action: word('add'), body: word('addMeans'),
    fields: [{ key: 'kind', type: 'choice', label: word('kind'), required: true, options: choice('kinds', ['process', 'service', 'supplier', 'payer', 'carrier', 'store', 'cloud', 'app', 'connection', 'role']) }, { key: 'name', type: 'text', label: word('name'), required: true }, ...about()],
    send: (body) => api.post('/continuity/things', body),
});
const change = (one) => dialog.ask({
    about: say(one.name), title: word('changeThing'), body: word('changeMeans'),
    held: { weight: one.weight, bears_minutes: one.bears_minutes, share: one.share?.state === 'estimated' ? one.share.value : null, share_of: one.share_of, note: one.note }, fields: about(),
    send: (body) => api.put(`/continuity/things/${one.id}`, { ...body, lock_version: one.lock_version }),
});
const tie = (one) => dialog.ask({
    about: say(one.name), title: word('tieThing'), action: word('tieDo'), body: word('tieMeans'), held: { how: 'needs' },
    fields: [
        { key: 'how', type: 'choice', label: word('how'), required: true, options: choice('hows', ['needs', 'instead']) },
        { key: 'on', type: 'choice', label: word('on'), required: true, options: standing.value.filter(({ id }) => id !== one.id).map((its) => ({ value: its.id, label: say(its.name) })) },
        { key: 'readiness', type: 'choice', label: word('readiness'), options: choice('readinesses', ['named', 'set_up', 'tried']), when: ({ how }) => how === 'instead', required: true },
        { key: 'because', type: 'text', label: word('because') },
    ],
    send: (body) => api.post('/continuity/ties', { ...body, thing: one.id }),
});
const risk = (one) => dialog.ask({
    about: say(one.name), title: word('riskDo'), action: word('riskDo'), body: word('riskMeans'),
    fields: [
        { key: 'severity', type: 'choice', label: word('severity'), required: true, options: choice('severities', ['low', 'medium', 'high', 'critical']) },
        { key: 'likelihood', type: 'choice', label: word('likelihood'), required: true, options: choice('likelihoods', ['rare', 'unlikely', 'possible', 'likely', 'almost_certain']) },
    ],
    send: (body) => api.post(`/continuity/things/${one.id}/risk`, body),
});
function plan(one) { return ({ path: one.plan ? `/enterprise/excellence/plans/${one.plan}` : '/enterprise/excellence/plans', query: { entity: scope.value?.id, ...(one.plan ? {} : { thing: one.id }) } }); }
/** On a phone the list begins with what can be done to it, so that nothing stands over how soon it hurts. */
const isLower = computed(() => isPhone.value && groups.value.length > 0);
const actsOf = (one) => (may.value.may_keep ? [
    { key: 'change', label: word('change'), act: change },
    ...(standing.value.length > 1 ? [{ key: 'tie', label: word('tie'), act: tie }] : []),
    ...(may.value.may_open_a_risk && !one.has_risk ? [{ key: 'risk', label: word('risk'), act: risk }] : []),
    ...(one.plan ? [] : [{ key: 'drop', label: word('drop'), isBusy: busy.value, act: () => answer(false, [one]) }]),
] : []);
</script>

<template>
  <EnterprisePage :title="t('enterprise.keep.pages.hangsOn')" :purpose="word('hangsOnSays')">
    <template v-if="may.may_keep && !isLower" #actions>
      <UiButton :disabled="busy" @click="look">{{ word('look') }}</UiButton>
      <UiButton @click="add">{{ word('add') }}</UiButton>
    </template>
    <ResourceState :resource="told" page>
      <template #coming="{ state, again }"><PageComing :state="state" form="step" :wide="8" :rows="[430]" @retry="again" /></template>
      <NothingYet v-if="standing.length === 0 && asked.length === 0" :text="word('nothing')" :means="word('nothingMeans')"><UiButton v-if="may.may_keep" variant="primary" @click="add">{{ word('add') }}</UiButton></NothingYet>
      <template v-else>
        <Gripping form="step" stacked :wide="standing.length > 0 && (questions.length > 0 || bare.length > 0) ? 8 : 12" :rows="[250, 0]">
          <template #lead="{ grips }">
            <Tile v-if="standing.length > 0" rank="lead" :title="word('howLong')" :wide="12" :grips="grips">
              <WithoutIt v-if="bodies.length > 0" v-model:near="near" :things="bodies" @choose="goTo" />
              <p v-else class="says says--lead">{{ word('noTimes') }}</p>
              <p v-if="bodies.length > 0" class="key"><span class="hue-coral"><i aria-hidden="true" />{{ word('bareKey') }}</span><span class="hue-teal"><i aria-hidden="true" />{{ word('coveredKey') }}</span><span>{{ word('largerKey') }}</span></p>
              <p v-if="bodies.length > 0 && untimed.length > 0" class="says">{{ word('noTimeFor', { names: lineOf(untimed.map((one) => say(one.name))) }) }}</p>
            </Tile>
            <Tile v-else v-bind="onSignal(may.may_keep === true)" class="waits" :title="word('found')" :wide="12">
              <p class="waits__first">{{ word('foundSays') }}</p>
              <ul class="asked asked--wide">
                <li v-for="its in first" :id="its.id" :key="its.key" :class="{ 'is-near': its.marked }">
                  <div><p class="waits__name"><bdi>{{ its.name }}</bdi></p><p v-if="its.about">{{ its.about }}</p></div>
                  <div v-if="may.may_keep" class="asked__acts">
                    <UiButton size="sm" variant="secondary" :disabled="busy" :aria-label="calledBy(word('confirm'), `${word('confirm')}: ${its.name}`)" @click="answer(true, its.one ? [its.one] : [], its.tie ? [its.tie] : [])">{{ word('confirm') }}</UiButton>
                    <UiButton size="sm" variant="ghost" :disabled="busy" :aria-label="calledBy(word('drop'), `${word('drop')}: ${its.name}`)" @click="answer(false, its.one ? [its.one] : [], its.tie ? [its.tie] : [])">{{ word('drop') }}</UiButton>
                  </div>
                </li>
              </ul>
              <div v-if="may.may_keep" class="acts"><UiButton variant="primary" :disabled="busy" @click="answer(true, asked, askedTies)">{{ word('confirmAll') }}</UiButton></div>
            </Tile>
          </template>
          <template v-if="standing.length > 0 && (questions.length > 0 || bare.length > 0)" #beside="{ grips }">
            <Tile v-if="questions.length > 0" v-bind="onSignal(may.may_keep === true)" class="waits" :title="word('found')" :wide="12" :grips="grips">
              <ul class="asked">
                <li v-for="its in first" :id="its.id" :key="its.key" :class="{ 'is-near': its.marked }">
                  <div><p class="waits__name"><bdi>{{ its.name }}</bdi></p><p v-if="its.about">{{ its.about }}</p></div>
                  <div v-if="may.may_keep" class="asked__acts">
                    <UiButton size="sm" variant="secondary" :disabled="busy" :aria-label="calledBy(word('confirm'), `${word('confirm')}: ${its.name}`)" @click="answer(true, its.one ? [its.one] : [], its.tie ? [its.tie] : [])">{{ word('confirm') }}</UiButton>
                    <UiButton size="sm" variant="ghost" :disabled="busy" :aria-label="calledBy(word('drop'), `${word('drop')}: ${its.name}`)" @click="answer(false, its.one ? [its.one] : [], its.tie ? [its.tie] : [])">{{ word('drop') }}</UiButton>
                  </div>
                </li>
              </ul>
              <p>{{ word('foundSays') }}</p>
              <div v-if="may.may_keep" class="acts"><UiButton variant="primary" :disabled="busy" @click="answer(true, asked, askedTies)">{{ word('confirmAll') }}</UiButton></div>
            </Tile>
            <Tile v-else v-bind="onSignal(may.may_keep === true)" class="waits" :title="word('bareTitle')" :wide="12" :grips="grips">
              <p v-if="bare[0].bears_minutes" class="waits__figure">{{ span(bare[0].bears_minutes) }}</p>
              <p class="waits__name"><bdi>{{ say(bare[0].name) }}</bdi></p>
              <p>{{ inOneLine([say(bare[0].kind_title), say(bare[0].weight_title)].filter(Boolean), locale) }}</p>
              <ul v-if="bare.length > 1" class="waits__others"><li v-for="one in bare.slice(1, 5)" :key="one.id"><button type="button" @click="goTo(one.id)"><bdi>{{ say(one.name) }}</bdi></button></li></ul>
              <p v-if="bare.length > 5">{{ word('andMoreBare', { n: count(bare.length - 5) }) }}</p>
              <div v-if="may.may_keep" class="acts"><UiButton variant="primary" :to="plan(bare[0])">{{ word('writePlan') }}</UiButton></div>
            </Tile>
          </template>
        </Gripping>

        <Tile v-if="rest.length > 0" class="under" :title="word('found')" :wide="12">
          <ul class="asked">
            <li v-for="its in rest" :id="its.id" :key="its.key" :class="{ 'is-near': its.marked }">
              <div><p class="waits__name"><bdi>{{ its.name }}</bdi></p><p v-if="its.about">{{ its.about }}</p></div>
              <div v-if="may.may_keep" class="asked__acts">
                <UiButton size="sm" variant="secondary" :disabled="busy" :aria-label="calledBy(word('confirm'), `${word('confirm')}: ${its.name}`)" @click="answer(true, its.one ? [its.one] : [], its.tie ? [its.tie] : [])">{{ word('confirm') }}</UiButton>
                <UiButton size="sm" variant="ghost" :disabled="busy" :aria-label="calledBy(word('drop'), `${word('drop')}: ${its.name}`)" @click="answer(false, its.one ? [its.one] : [], its.tie ? [its.tie] : [])">{{ word('drop') }}</UiButton>
              </div>
            </li>
          </ul>
        </Tile>

        <Tile v-if="groups.length > 0" class="under" :title="word('standing')" :wide="12">
          <template v-if="isLower && may.may_keep" #acts><UiButton size="sm" :disabled="busy" @click="look">{{ word('look') }}</UiButton><UiButton size="sm" @click="add">{{ word('add') }}</UiButton></template>
          <p class="heads" aria-hidden="true"><span>{{ word('goesThrough') }}</span><span>{{ word('withoutIt') }}</span></p>
          <section v-for="group in groups" :key="group.key" class="group">
            <h3>{{ group.title }}</h3>
            <ul class="things" v-on="away(() => { near = null; })"><ThingRow v-for="its in group.rows" :key="its.id" :row="its" :acts="actsOf(its.one)" :may-plan="may.may_keep === true" :is-near="near === its.one.id || marked === its.id" v-on="toward(() => { near = its.one.id; })" /></ul>
          </section>
        </Tile>
      </template>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.says { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.says--lead { font-size: var(--type-4); color: var(--text); }
.key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: var(--space-3) 0 0; font-size: var(--type-1); color: var(--text-2); }
.key i { display: inline-block; inline-size: 10px; block-size: 10px; margin-inline-end: var(--space-2); background: var(--hue); border-radius: 50%; }
.waits p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.waits .waits__first { margin-block: var(--space-2); font-size: var(--type-2); }
.waits .waits__figure { margin-block-start: var(--space-3); font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.waits .waits__name { margin-block-end: var(--space-1); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.waits__others { display: grid; gap: var(--space-1); margin: var(--space-4) 0 0; padding: var(--space-3) 0 0; font-size: var(--type-1); list-style: none; border-block-start: 1px solid currentcolor; }
.waits__others button { padding: var(--space-1) 0; font: inherit; line-height: var(--leading-head); color: inherit; text-align: start; text-decoration: underline; text-underline-offset: 3px; background: none; border: 0; cursor: pointer; }
.acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-4); }
.under { margin-block-start: var(--space-4); }
.things, .asked { margin: 0; padding: 0; list-style: none; }
.heads { display: grid; grid-template-columns: minmax(0, 6fr) minmax(0, 3fr) minmax(0, 2fr) minmax(0, 3fr); gap: var(--space-5); margin: 0; padding-inline: var(--space-3); font-size: var(--type-1); color: var(--text-2); }
.heads span:first-child { grid-column: 2; }
.group + .group { margin-block-start: var(--space-5); }
.group h3 { margin: 0; padding-inline: var(--space-3); font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text-2); }
@media (max-width: 900px) { .heads { display: none; } .group h3 { padding: 0; } }
.asked li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); padding: var(--space-3); border-block-start: 1px solid var(--border); border-radius: var(--corner-mark); }
.asked li:first-child { border-block-start-color: transparent; }
.asked li.is-near { background: var(--up); }
.asked p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.asked .waits__name { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
/* On the lime piece the lines and the words take what is written on it. */
.waits .asked { margin-block: var(--space-2); }
.waits .asked li { padding-inline: 0; border-color: color-mix(in srgb, currentcolor 24%, transparent); }
.waits .asked li:first-child { border-color: transparent; }
.waits .asked p { color: inherit; }
.asked--wide { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr)); column-gap: var(--space-6); }
.asked li > div:first-child { min-inline-size: 0; }
@media (min-width: 900px) { .asked--wide li { flex-wrap: nowrap; } .waits .asked--wide li { border-color: color-mix(in srgb, currentcolor 24%, transparent); } }
.asked__acts { display: flex; gap: var(--space-2); }
</style>
