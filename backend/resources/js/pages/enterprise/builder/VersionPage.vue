<script setup>
/*
 * May this be let in: whom does it ask, with which right and for what, and what of it is not as it was?
 *
 * Its server leads, with a thread to every question it is asked. Beside it stands where the version stands and whose the
 * decision is, and under that what it was tried on. What differs lies below by weight: servers, questions and rights are
 * open, for they reach outside; what a value means and the rest is counted and folded.
 */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AlertBanner from '../../../components/AlertBanner.vue';
import ApprovalsLink from '../../../components/enterprise/ApprovalsLink.vue';
import DropMenu from '../../../components/ui/DropMenu.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import Fan from '../../../components/marks/Fan.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import LongValue from '../../../components/ui/LongValue.vue';
import ResourceState from '../../../components/ResourceState.vue';
import Sheet from '../../../components/layout/Sheet.vue';
import SheetPart from '../../../components/layout/SheetPart.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiIcon from '../../../components/UiIcon.vue';
import { asWritten, calledBy, inOneLine } from '../../../lib/bilingual.js';
import WhatDiffers from '../../../components/enterprise/builder/WhatDiffers.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { isolateFigures } from '../../../components/figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { useAct } from '../../../composables/useAct.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const word = (key, more) => t(`enterprise.builder.version.${key}`, more);
const say = (one) => sentenceOf(one, locale.value);
const number = (value) => formatNumber(value, { locale: locale.value });
const route = useRoute();
const router = useRouter();
const center = useEnterpriseApi();
const at = `/builder/versions/${route.params.version}`;
const read = useEnterpriseResource((ask) => ask(at));
const one = computed(() => read.data.value?.data ?? null);
const name = computed(() => (one.value ? t('enterprise.builder.list.versionOf', { name: one.value.names[locale.value], n: one.value.version }) : ''));
const may = (act) => one.value.may.includes(act);

const { busy, refusals, run } = useAct();
const dialog = useDialog(() => read.load());
const goOn = () => run(async () => {
    const { data } = await center.post('/builder/proposals', { from: one.value.id });
    router.push({ path: `/enterprise/connectors/writing/${data.id}`, query: route.query });
});
const SENDS = {
    withdraw: () => center.delete(`${at}/request`), go_back: () => center.post(`${at}/back`), stop: () => center.post(`${at}/stop`), share: () => center.put(`${at}/share`), keep: () => center.delete(`${at}/share`),
};
const sure = (act) => dialog.ask({ title: word(`${act}.title`), about: name.value, body: word(`${act}.means`), action: word(`${act}.do`), danger: ['stop', 'withdraw'].includes(act), send: SENDS[act] });
const inSight = computed(() => ['share', 'keep'].filter(may));
/** What takes the version, or its hold, away stands behind the menu and never beside what goes on. */
const more = computed(() => ['go_back', 'stop'].filter(may));

const written = (value) => (value === null || value === undefined ? null : typeof value === 'string' ? value : JSON.stringify(value));
/** A server that is typed for each account has no name in the version: that is said, and how it is written there stands under it. */
const servers = computed(() => one.value.asks.hosts.map((host) => ({ host, isTyped: /^\{.+\}$/.test(host) })));
const questions = computed(() => one.value.asks.questions.map((line) => ({ key: line, name: line, isCode: true })));
const mayApprove = useAuthStore().can('enterprise.approve_connectors');
const isWaiting = computed(() => one.value.state === 'waiting');
/** Whoever wrote it cannot decide on it: the server lets that reader take it back instead. */
const isMine = computed(() => isWaiting.value && one.value.is_own && mayApprove && !may('withdraw'));
const HUES = { in_force: 'teal', refused: 'coral', stopped: 'coral' };
const ground = computed(() => (isWaiting.value ? onSignal(isMine.value) : { hue: HUES[one.value.state] ?? 'graphite' }));
const people = computed(() => [['writtenBy', one.value.written_by, one.value.written_at], ['decidedBy', one.value.decided_by, one.value.decided_at]].filter(([, who]) => who)
    .map(([key, who, at]) => ({ key, who: asWritten(who), day: formatDate(at, locale.value) })));

const OUTSIDE = ['host', 'question', 'right'];
const FIRST = [...OUTSIDE, 'meaning', 'field', 'rest'];
/** By weight, and within it by the kind of data. The name of that kind stands over its rows and leaves their own. */
const groups = computed(() => FIRST.map((what) => {
    const rows = one.value.difference.filter((its) => its.what === what);
    const sets = new Map();
    for (const its of rows) {
        const said = say(its.where);
        const set = one.value.datasets.find(({ key }) => its.at.startsWith(`datasets.${key}.`)) ?? null;
        const label = set ? say(set.label) : null;
        const isUnder = label !== null && said.startsWith(`${label}: `);
        const key = isUnder ? label : '';
        if (!sets.has(key)) sets.set(key, []);
        sets.get(key).push({ key: its.at + its.change, name: isUnder ? said.slice(label.length + 2) : said, change: say(its.change_label), isNew: its.change === 'added', before: its.before ?? null, now: its.now ?? null, isPart: its.is_part });
    }

    return { what, label: rows.length > 0 ? say(rows[0].what_label) : '', count: rows.length, sets: [...sets].map(([label, its]) => ({ label, rows: its })) };
}).filter(({ count }) => count > 0));
const outside = computed(() => groups.value.filter(({ what }) => OUTSIDE.includes(what)));
const inside = computed(() => groups.value.filter(({ what }) => !OUTSIDE.includes(what)));
/** With nothing before it all of it is new, which its heading says for every row. */
const isAllNew = computed(() => !one.value.follows);
const proven = computed(() => one.value.proven.map((its) => ({
    key: its.dataset, name: say(its.label), came: Number(its.came), taken: Number(its.taken), refused: Number(its.refused), isOld: !its.still_holds,
    says: word('provenLine', { came: number(its.came), taken: number(its.taken), refused: number(its.refused), day: formatDate(its.at, locale.value) }),
    without: (its.without ?? []).length > 0 ? word('provenWithout', { what: inOneLine(its.without.map(({ label }) => say(label)), locale.value) }) : null,
})));
</script>

<template>
  <ResourceState v-if="one === null" :resource="read" page />
  <EnterprisePage v-else :title="name">
    <template #actions>
      <UiButton v-if="may('go_on')" variant="primary" size="sm" :loading="busy" @click="goOn">{{ word('go_on') }}</UiButton>
      <UiButton v-for="act in inSight" :key="act" size="sm" :disabled="busy" @click="sure(act)">{{ word(`${act}.do`) }}</UiButton>
      <DropMenu v-if="more.length > 0" :label="calledBy(word('more'), name)">
        <template #opener>{{ word('more') }}<UiIcon name="down" :size="14" /></template>
        <button v-for="act in more" :key="act" type="button" :disabled="busy" @click="sure(act)">{{ word(`${act}.do`) }}</button>
      </DropMenu>
    </template>
    <AlertBanner v-if="refusals.length > 0" tone="danger"><p v-for="line in refusals" :key="line" class="line">{{ line }}</p></AlertBanner>
    <AlertBanner v-if="one.shared_says" tone="warning" :body="say(one.shared_says)" />

    <Gripping form="step" stacked :wide="8" :rows="[200, 120]">
      <template #lead="{ grips }">
        <Tile rank="lead" :title="word('reaches')" :wide="12" :grips="grips">
          <div class="asks">
            <div class="asks__whom">
              <p v-for="its in servers" :key="its.host" class="server"><template v-if="its.isTyped">{{ word('ownServer') }}<span class="server__as"><code dir="ltr">{{ its.host }}</code></span></template><bdi v-else dir="ltr"><LongValue :value="its.host" /></bdi></p>
              <p v-if="servers.length === 0" class="server">{{ word('noServer') }}</p>
              <p class="right"><span>{{ word(one.asks.rights.length > 0 ? 'withRight' : 'noRight') }}</span> <code v-for="line in one.asks.rights" :key="line" dir="ltr">{{ line }}</code></p>
            </div>
            <Fan v-if="questions.length > 0" :ends="questions" :hue="isWaiting ? null : 'teal'" :look="isWaiting ? 'waits' : 'whole'" />
            <p v-else class="line">{{ word('noQuestion') }}</p>
          </div>
        </Tile>
      </template>
      <template #beside="{ grips }">
        <Tile v-bind="ground" :title="word(isWaiting ? (isMine ? 'yours' : 'another') : 'state')" :wide="12" :grips="grips">
          <p class="state">{{ say(one.state_label) }}</p>
          <p v-if="one.because" class="why"><bdi dir="auto"><q>{{ one.because }}</q></bdi></p>
          <p v-if="!one.is_own" class="why">{{ word('ofAnother') }}</p>
          <dl class="people"><div v-for="its in people" :key="its.key"><dt>{{ word(its.key) }}</dt><dd>{{ its.who }}<br>{{ isolateFigures(its.day) }}</dd></div></dl>
          <p v-if="isWaiting" class="why">{{ word('waits') }}</p>
          <div v-if="isWaiting" class="act"><ApprovalsLink act /><UiButton v-if="may('withdraw')" variant="ghost" :disabled="busy" @click="sure('withdraw')">{{ word('withdraw.do') }}</UiButton></div>
        </Tile>
      </template>
      <Tile :title="word('proven')" :wide="12">
        <p v-if="proven.length === 0" class="line">{{ word('notProven') }}</p>
        <ul v-else class="tries">
          <li v-for="its in proven" :key="its.key">
            <h3>{{ its.name }}</h3>
            <span v-if="its.came > 0" class="bar" aria-hidden="true"><i v-if="its.taken > 0" class="bar__taken" :style="{ flexGrow: its.taken }" /><i v-if="its.refused > 0" class="bar__refused" :style="{ flexGrow: its.refused }" /></span>
            <p>{{ isolateFigures(its.says) }}</p>
            <p v-if="its.without">{{ isolateFigures(its.without) }}</p>
            <p v-if="its.isOld" class="old">{{ word('provenOld') }}</p>
          </li>
        </ul>
      </Tile>
    </Gripping>

    <Sheet :title="isAllNew ? word('allNew') : word('differs', { n: one.follows })">
      <SheetPart>
      <p v-if="groups.length === 0 && one.not_shown > 0" class="line">{{ isolateFigures(word('notShown', { n: number(one.not_shown) })) }}</p>
        <NothingYet v-else-if="groups.length === 0" :text="word('same')" stays />
      <div v-else class="weights">
        <div class="weigh" aria-hidden="true"><i v-for="its in groups" :key="its.what" :class="`is-${its.what}`" :style="{ flexGrow: its.count }" /></div>
        <ul class="weigh__key"><li v-for="its in groups" :key="its.what"><i :class="`is-${its.what}`" aria-hidden="true" />{{ its.label }} <b class="num">{{ number(its.count) }}</b></li></ul>
        <p class="line quiet">{{ word('differsSays') }} {{ word('says') }}</p>
        <section v-for="its in outside" :key="its.what" class="group">
          <h3>{{ its.label }} <span class="quiet">{{ isolateFigures(tn('enterprise.builder.version.changesN', its.count, { n: number(its.count) })) }}</span></h3>
          <WhatDiffers :sets="its.sets" :all-new="isAllNew" />
        </section>
        <div v-if="inside.length > 0">
          <FoldedPart v-for="its in inside" :key="its.what" :label="`${its.label} (${number(its.count)})`"><WhatDiffers :sets="its.sets" :all-new="isAllNew" /></FoldedPart>
        </div>
        <p v-if="one.not_shown > 0" class="line">{{ isolateFigures(word('notShown', { n: number(one.not_shown) })) }}</p>
      </div>
      </SheetPart>
    </Sheet>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.line { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.quiet { font-weight: var(--weight-text); color: var(--text-muted); }
.asks { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.5fr); align-items: center; gap: var(--space-4); margin-block: auto; }
.asks__whom { display: grid; gap: var(--space-4); }
.server { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); text-wrap: balance; }
.server__as { display: block; margin-block-start: var(--space-1); font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-muted); }
.right { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin: 0; font-size: var(--type-1); color: var(--text-2); }
.right code { overflow-wrap: anywhere; padding: var(--space-1) var(--space-3); color: var(--text); background: color-mix(in srgb, var(--text) 12%, transparent); border-radius: var(--corner-pill); }
.state { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.why { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.people { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-6); margin: var(--space-4) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.people dd { margin: 0; font-weight: var(--weight-name); }
.act { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-4); }
.tries { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.tries li { display: grid; gap: var(--space-1); }
.tries h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.tries p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.tries .old { font-weight: var(--weight-name); color: var(--amber-ink); }
.bar { display: flex; gap: var(--space-1); block-size: 12px; }
.bar i { border-radius: var(--corner-pill); }
.bar__taken { background: var(--teal-hue); }
.bar__refused { background: var(--coral-hue); }
.weights { display: grid; gap: var(--space-6); }
.weigh { display: flex; gap: var(--space-1); block-size: 28px; }
.weigh i { min-inline-size: 12px; border-radius: var(--corner-small); }
.weights .weigh__key { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); margin: calc(-1 * var(--space-3)) 0 0; padding: 0; list-style: none; font-size: var(--type-1); color: var(--text-2); }
.weigh__key li { display: flex; align-items: center; gap: var(--space-2); }
.weigh__key i { flex: none; inline-size: 12px; block-size: 12px; border-radius: var(--corner-pill); }
.weigh__key b { font-weight: var(--weight-name); color: var(--text); }
/* What reaches outside the house is lit; what is only how an answer is understood is not. */
.is-host, .is-question, .is-right { background: var(--teal-hue); }
.is-meaning, .is-field, .is-rest { background: color-mix(in srgb, var(--text) 16%, transparent); }
.group { display: grid; gap: var(--space-3); min-inline-size: 0; }
.group h3 { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2); margin: 0; font-size: var(--type-4); font-weight: var(--weight-lead); }
.group h3 .quiet { font-size: var(--type-1); }
@media (max-width: 620px) { .asks { grid-template-columns: minmax(0, 1fr); } }
</style>
