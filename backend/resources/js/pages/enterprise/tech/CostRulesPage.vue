<script setup>
/*
 * Whose a cost is, and by what costs of several projects are divided. Where does each cost go, and which of them belongs to nobody? What the
 * costs are known by stands on one side and whose they are on the other: a stream into a project, strands where a cost is shared, one that runs
 * out where a mark has no owner; broken where its rule waits for a yes. On lime stands what waits for a second person, or else the marks without an
 * owner, each to be given one from there. Under it every rule as it was proposed, by whom and why.
 */
import { computed, nextTick, ref } from 'vue';
import ApprovalsLink from '../../../components/enterprise/ApprovalsLink.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import StateBlock from '../../../components/StateBlock.vue';
import Streams from '../../../components/marks/Streams.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import { amidLine, asWritten, calledBy, inOneLine } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { glide } from '../../../lib/motion.js';
import { onSignal } from '../../../lib/signal.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useApprovalsWay } from '../../../composables/useApprovalsWay.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useTechnologyWords } from '../../../lib/enterprise/technology.js';

const { t, locale } = useI18n();
const { word, say, day, entity, named, ofProjects, toneOf, signed } = useTechnologyWords();
const api = useEnterpriseApi();
const answer = useEnterpriseResource((ask) => ask('/cost-rules'));
const all = computed(() => ofProjects(answer.data.value?.data, answer.data.value?.meta?.projects));
const meta = computed(() => answer.data.value?.meta ?? {});
const mayPropose = computed(() => meta.value.may_propose && meta.value.projects?.length > 0);
const standing = ({ state }) => (['proposed', 'holds'].includes(state.value) ? state.value : 'over');
/** What goes on in the same line goes on in small letters. */
const line = ([first, ...rest]) => inOneLine([first, ...rest.map((part) => (first ? amidLine(part) : part))], locale.value);
const nameOf = (one) => inOneLine([say(one.about), one.project?.name], locale.value);
/** What a rule makes of a cost: by what it is divided and among whom, or whether it grows with use. */
const saysOf = (one) => [
    one.divided_by ? inOneLine([`${word('dividedBy')}: ${say(one.divided_by.title)}`, one.measure], locale.value) : null,
    one.shares ? inOneLine(one.shares.map((share) => word('sharedAs', share)), locale.value) : null, one.grows ? say(one.grows.title) : null,
].filter(Boolean);

/* Where each cost goes today, and the marks that go nowhere. */
/** So many marks without an owner are drawn; the others are counted beside them, and all of them stand in the form. */
const MOST = 6;
const now = computed(() => all.value.filter((one) => standing(one) !== 'over'));
const nobodys = computed(() => (meta.value.labels ?? []).map(({ value, title }) => ({ value, name: say(title) })));
/** A project with all that is counted to it, then each cost that is shared, then what belongs to nobody. */
const owners = computed(() => {
    const costOf = (one) => ({ key: `rule-${one.id}`, name: say(one.about), waits: one.state.value === 'proposed' });
    const own = Map.groupBy(now.value.filter(({ project }) => project), ({ project }) => project.id);

    return [
        ...[...own.values()].map((its) => ({ key: `project-${its[0].project.id}`, look: 'whole', name: its[0].project.name, says: line([...new Set(its.map(({ grows }) => grows && say(grows.title)).filter(Boolean))]), among: [], costs: its.map(costOf) })),
        ...now.value.filter(({ project }) => !project).map((one) => ({ key: `shared-${one.id}`, look: 'parted', name: word('dividedAs', { what: say(one.divided_by?.title) }), says: one.measure, among: one.shares ?? [], costs: [costOf(one)] })),
        ...(nobodys.value.length > 0 ? [{ key: 'nobody', look: 'lost', name: word('nobodys'), says: null, among: [], costs: nobodys.value.slice(0, MOST).map((mark) => ({ key: `mark-${mark.value}`, name: mark.name, waits: false })) }] : []),
    ];
});
const pressed = ref(null);
/** A rule that is pressed is read under the drawing; a mark without an owner is given one. */
function press(key) {
    const mark = nobodys.value.find(({ value }) => key === `mark-${value}`);
    if (mark) return mayPropose.value ? label(mark) : null;
    on.value = 'all';
    pressed.value = key;

    return nextTick(() => document.getElementById(key)?.scrollIntoView?.({ block: 'nearest', behavior: glide() }));
}

/* What wants somebody. */
const way = useApprovalsWay();
const asked = computed(() => all.value.filter((one) => standing(one) === 'proposed'));
const wants = computed(() => (asked.value.length > 0 ? 'answer' : nobodys.value.length > 0 ? 'owner' : null));
const more = computed(() => (wants.value === 'answer' ? asked.value.length - 1 : nobodys.value.length - MOST));
const onLime = computed(() => (wants.value === 'answer' ? way.value !== null : wants.value === 'owner' && Boolean(mayPropose.value)));

/* Every rule as it was said. */
const LENSES = ['all', 'proposed', 'holds', 'over'];
const on = ref('all');
const lenses = computed(() => LENSES.map((key) => ({ key, label: t(`enterprise.supply.lenses.${key}`), held: null })));
const shown = computed(() => all.value.filter((one) => on.value === 'all' || standing(one) === on.value));
const usual = computed(() => theUsual(shown.value.map(({ state }) => state.value)));
const notes = computed(() => {
    const found = shown.value.find(({ state }) => state.value === usual.value);

    return [found ? t('enterprise.ground.usualRow', { label: word('state'), value: say(found.state.title) }) : null];
});
const lines = computed(() => shown.value.map((one) => ({
    key: one.id, id: `rule-${one.id}`, marked: pressed.value === `rule-${one.id}`, one, name: nameOf(one), quote: one.why, state: one.state.value === usual.value ? null : say(one.state.title), tone: toneOf(one),
    about: [
        ...saysOf(one), line([word('sinceDay', { day: day(one.from_day) }), one.until_day ? word('untilDay', { day: day(one.until_day) }) : null]),
        [signed(one), one.version > 1 ? word('version', { n: one.version }) : null].filter(Boolean).join('. '),
    ],
})));

const dialog = useDialog(answer.load);
const since = [{ key: 'from_day', type: 'date', label: word('from'), required: true }, { key: 'why', type: 'long', label: word('why'), hint: word('whyHint'), required: true, wide: true }];
const propose = (kind, fields, held = {}) => dialog.ask({ title: word(`${kind}Title`), action: word('propose'), body: word(`${kind}Means`), said: word('asked'), held, fields: [...fields, ...since], send: (typed) => api.post('/cost-rules', { kind, ...typed }) });
/* The cost is named first, then whose it is. */
const label = (mark = null) => propose('label', [
    { key: 'label', type: 'choice', label: word('markedAs'), hint: word('markedHint'), options: named(meta.value.labels), when: (typed) => !typed.service }, { key: 'service', type: 'choice', label: word('service'), hint: word('serviceHint'), options: named(meta.value.services), when: (typed) => !typed.label },
    { key: 'project', type: 'choice', label: word('project'), options: named(meta.value.projects), required: true },
    { key: 'grows', type: 'choice', label: word('grows'), hint: word('growsHint'), options: named(meta.value.grows) },
], mark ? { label: mark.value } : {});
const driver = () => propose('driver', [
    { key: 'category', type: 'choice', label: word('category'), hint: word('categoryHint'), options: named(meta.value.categories), when: (typed) => !typed.service }, { key: 'service', type: 'choice', label: word('service'), hint: word('serviceHint'), options: named(meta.value.services), when: (typed) => !typed.category },
    { key: 'divided_by', type: 'choice', label: word('dividedBy'), options: named(meta.value.divided_by), required: true }, { key: 'measure', type: 'choice', label: word('measure'), options: named(meta.value.measures), required: true, when: (typed) => typed.divided_by === 'use' },
    { key: 'shares', type: 'rows', label: word('shares'), add: word('addShare'), required: true, wide: true, when: (typed) => typed.divided_by === 'named', of: [
        { key: 'project', type: 'choice', label: word('project'), options: named(meta.value.projects), required: true }, { key: 'weight', type: 'number', label: word('shareWeight'), required: true },
    ] },
]);
const end = (one) => dialog.ask({ title: word('endTitle'), about: nameOf(one), note: saysOf(one).join('. '), action: word('end'), body: word('endCostMeans'), said: word('ended'), fields: [], send: () => api.post(`/cost-rules/${one.id}/end`, {}) });
</script>

<template>
  <EnterprisePage :title="word('pages.costRules')" :purpose="word('costsSubtitle')">
    <ResourceState :resource="answer" page>
      <template #coming="{ state, again }"><PageComing :state="state" form="step" :wide="8" :rows="[300]" @retry="again" /></template>
      <NothingYet v-if="owners.length === 0 && all.length === 0" :text="word('noCosts')" :means="word('noCostsMeans')">
        <template v-if="mayPropose"><UiButton variant="primary" @click="label()">{{ word('label') }}</UiButton><UiButton variant="secondary" @click="driver">{{ word('driver') }}</UiButton></template>
      </NothingYet>
      <template v-else>
        <component :is="wants ? Gripping : 'div'" v-if="owners.length > 0" v-bind="wants ? { form: 'step', wide: 8, rows: [300] } : {}">
          <template #[wants?`lead`:`default`]="told">
            <Tile rank="lead" :title="word('goesTo')" :wide="12" :grips="told?.grips">
              <Streams class="streams" :owners="owners" :chosen="pressed" :can-give="Boolean(mayPropose)" :label="word('goesTo')" @press="press" />
              <div v-if="mayPropose" class="acts acts--foot"><UiButton :variant="onLime ? 'secondary' : 'primary'" @click="label()">{{ word('label') }}</UiButton><UiButton variant="ghost" @click="driver">{{ word('driver') }}</UiButton></div>
            </Tile>
          </template>
          <template v-if="wants" #beside="{ grips }">
            <Tile v-if="wants === 'answer'" v-bind="onSignal(onLime)" class="wants" :title="say(asked[0].state.title)" :wide="12" :grips="grips">
              <p class="wants__name"><bdi>{{ nameOf(asked[0]) }}</bdi></p>
              <p v-for="line in saysOf(asked[0])" :key="line">{{ line }}</p>
              <p>{{ word('sinceDay', { day: day(asked[0].from_day) }) }}</p>
              <p class="wants__why" dir="auto">{{ asked[0].why }}</p>
              <p>{{ signed(asked[0]) }}</p>
              <div class="acts acts--foot"><ApprovalsLink act /><UiButton v-if="more > 0" variant="ghost" @click="on = 'proposed'">{{ word('andMore', { n: formatNumber(more, { locale }) }) }}</UiButton></div>
            </Tile>
            <Tile v-else v-bind="onSignal(onLime)" class="wants" :title="word('nobodys')" :period="word('lastDays')" :wide="12" :grips="grips">
              <ul class="wants__marks">
                <li v-for="mark in nobodys.slice(0, MOST)" :key="mark.value"><UiButton v-if="mayPropose" variant="secondary" size="sm" :aria-label="calledBy(asWritten(mark.name), `${word('label')}: ${asWritten(mark.name)}`)" @click="label(mark)">{{ mark.name }}</UiButton><bdi v-else>{{ mark.name }}</bdi></li>
              </ul>
              <p v-if="more > 0">{{ word('andMore', { n: formatNumber(more, { locale }) }) }}</p>
              <p>{{ word('noCostsMeans') }}</p>
            </Tile>
          </template>
        </component>

        <Register v-if="all.length > 0" class="under" opening="line" :label="word('costRules')" :noun="word('costRules')" :held="shown.length" :notes="notes" :lenses="lenses" :on="on" @lens="on = $event">
          <StateBlock v-if="lines.length === 0" state="empty" depth="line" :body="word('noneHere')" :retryable="false" />
          <RowList v-else :rows="lines">
            <template #acts="{ row }"><UiButton v-if="meta.may_propose && row.one.state.value === 'holds'" size="sm" variant="secondary" :aria-label="calledBy(word('end'), `${word('end')}: ${row.name}`)" @click="end(row.one)">{{ word('end') }}</UiButton></template>
          </RowList>
        </Register>
      </template>
      <p class="under"><OpenableLink :to="{ path: '/enterprise/technology', query: { view: 'technology.clouds', ...entity } }">{{ word('openClouds') }}</OpenableLink></p>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.streams { margin-block-start: var(--space-4); }
.acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.acts--foot { margin-block-start: auto; padding-block-start: var(--space-4); }
.wants p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.wants .wants__name { margin-block: var(--space-3) var(--space-2); font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.wants .wants__why { margin-block: var(--space-4) var(--space-2); font-size: var(--type-2); }
.wants__marks { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: var(--space-4) 0; padding: 0; list-style: none; font-size: var(--type-2); font-weight: var(--weight-name); }
.under { margin-block-start: var(--space-5); }
</style>
