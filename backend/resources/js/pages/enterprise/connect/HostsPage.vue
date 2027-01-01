<script setup>
/*
 * Which servers of our own may be asked, and what is still kept at the gate?
 *
 * One person names a server and another lets it through, and that is drawn: every server is a way that begins with whoever
 * named it, passes the second person and ends at the server. A way that is open goes through, one that waits stops at the
 * gate, one that was turned away or taken back ends there. The first that this reader can decide stands beside it with what
 * it is for and its acts.
 */
import { computed } from 'vue';
import BigFigure from '../../../components/enterprise/opening/BigFigure.vue';
import DotCount from '../../../components/layout/DotCount.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import ResourceState from '../../../components/ResourceState.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { asWritten } from '../../../lib/bilingual.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { isolateFigures } from '../../../components/figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { opensPart } from '../../../lib/pages.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.hosts.${key}`, values);
const api = useEnterpriseApi();
const auth = useAuthStore();
const hosts = useEnterpriseResource((ask) => ask('/hosts'));
const dialog = useDialog(hosts.load);
const mayName = computed(() => opensPart(auth.pageOf('enterprise.hosts'), 'connect'));
const at = (moment) => formatDateTime(moment, locale.value);
const n = (value) => formatNumber(value, { locale: locale.value });
/** An address breaks after a point, and never in the middle of a word. */
const parts = (host) => host.match(/[^.]+\.?|\./g) ?? [host];
const ways = computed(() => (hosts.data.value?.data ?? []).map((one) => ({
    one, key: one.id, host: one.host, why: one.why, look: { asked: 'waits', approved: 'open' }[one.state] ?? 'shut', state: inLanguage(locale.value, one.state_label, one.state_label_ar),
    by: one.asked_by ? word('by', { name: asWritten(one.asked_by), at: at(one.asked_at) }) : null, decided: one.decided_by ? word('decided', { name: asWritten(one.decided_by), at: at(one.decided_at) }) : null,
})));
const open = computed(() => ways.value.filter(({ look }) => look === 'open').length);
const waiting = computed(() => ways.value.filter(({ look }) => look === 'waits'));
/** The first this reader can decide; without one the first that waits for somebody else. */
const first = computed(() => waiting.value.find(({ one }) => one.may.includes('approve')) ?? waiting.value[0] ?? null);
/** How many whole days it has waited by now: one dot is one day. */
const waited = computed(() => Math.max(0, Math.floor((Date.now() - Date.parse(first.value?.one.asked_at ?? '')) / 86_400_000)) || 0);
const isYours = computed(() => first.value?.one.may.includes('approve') === true);

const name = () => dialog.ask({
    title: word('nameTitle'), body: word('asks'), action: word('name'), said: word('asked'),
    fields: [{ key: 'host', type: 'text', label: word('host'), hint: word('hostHint'), required: true, wide: true }, { key: 'why', type: 'long', label: word('why'), required: true, wide: true }], send: (body) => api.post('/hosts', body),
});
const decide = (one, approve) => dialog.ask({ title: one.host, about: one.why, body: word(approve ? 'approveSays' : 'declineSays', { host: one.host }), action: word(approve ? 'approve' : 'decline'), said: word(approve ? 'approved' : 'declined'), fields: [], send: () => api.put(`/hosts/${one.id}/decision`, { approve }) });
const drop = (one) => dialog.ask({ title: word('dropTitle', { host: one.host }), about: one.why, body: word('dropSays'), action: word('drop'), said: word('dropped'), danger: true, fields: [], send: () => api.delete(`/hosts/${one.id}`) });
const actsOf = (one) => [['approve', 'approve', () => decide(one, true)], ['refuse', 'decline', () => decide(one, false)], ['take_back', 'drop', () => drop(one)]]
    .filter(([may]) => one.may.includes(may)).map(([key, called, run]) => ({ key, label: word(called), run }));
</script>

<template>
  <EnterprisePage :title="t('enterprise.center.pages.hosts')" :subtitle="word('subtitle')">
    <template v-if="mayName" #actions><UiButton size="sm" @click="name">{{ word('name') }}</UiButton></template>
    <ResourceState :resource="hosts" :rows="4" page>
      <NothingYet v-if="ways.length === 0" :text="word('none')" :means="word('subtitle')" shape="links"><UiButton v-if="mayName" variant="primary" @click="name">{{ word('name') }}</UiButton></NothingYet>
      <Gripping v-else form="step" beside-first :wide="first ? 8 : 12" :rows="[220, 160]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('mayBeAsked')" :wide="12" :grips="first ? grips : undefined">
            <p class="count"><BigFigure class="big" :metric="{ state: 'ok', value: open }" kind="count" /> <span class="count__of">{{ isolateFigures(tn('enterprise.center.hosts.ofNamed', ways.length, { n: n(ways.length) })) }}</span></p>
            <ul class="ways">
              <li v-for="way in ways" :key="way.key" class="way" :class="`way--${way.look}`">
                <div class="way__ends">
                  <strong class="way__host" dir="ltr"><template v-for="(part, nth) in parts(way.host)" :key="nth"><wbr v-if="nth > 0">{{ part }}</template></strong>
                  <span class="way__state">{{ way.state }}</span>
                </div>
                <div class="way__line" aria-hidden="true"><i class="from" /><i class="line" /><i class="gate" /><i class="line line--on" /><i class="to" /></div>
                <div class="way__foot">
                <div class="way__says">
                  <span v-if="way.key !== first?.key">{{ way.by }}</span>
                  <span v-if="way.decided">{{ way.decided }}</span>
                  <bdi v-if="way.key !== first?.key"><q>{{ way.why }}</q></bdi>
                </div>
                <div v-if="way.key !== first?.key && actsOf(way.one).length > 0" class="acts" :class="{ 'acts--quiet': !way.one.may.includes('approve') }">
                  <UiButton v-for="act in actsOf(way.one)" :key="act.key" size="sm" :variant="act.key === 'approve' ? 'secondary' : 'ghost'" :aria-label="`${act.label}: ${way.host}`" @click="act.run">{{ act.label }}</UiButton>
                </div>
                </div>
              </li>
            </ul>
          </Tile>
        </template>
        <template v-if="first" #beside="{ grips }">
          <Tile v-bind="onSignal(isYours)" :title="isYours ? word('waitsForYou') : word('waitsForAnother')" :wide="12" :grips="grips">
            <p class="first__host" dir="ltr"><template v-for="(part, nth) in parts(first.host)" :key="nth"><wbr v-if="nth > 0">{{ part }}</template></p>
            <p class="first__why"><bdi><q>{{ first.why }}</q></bdi></p>
            <p class="first__by">{{ first.by }}</p>
            <div v-if="waited > 0" class="waited"><strong>{{ isolateFigures(tn('enterprise.center.hosts.waitedDays', waited, { n: n(waited) })) }}</strong><DotCount :count="waited" :lines="6" :large="6" aria-hidden="true" /></div>
            <p v-if="isYours" class="first__by first__then">{{ word('approveSays', { host: first.host }) }}</p>
            <div class="acts acts--first"><UiButton v-for="act in actsOf(first.one)" :key="act.key" :variant="act.key === 'approve' ? 'primary' : 'ghost'" @click="act.run">{{ act.label }}</UiButton></div>
          </Tile>
        </template>
      </Gripping>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.count { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2) var(--space-3); margin: 0; }
.count :deep(.big) { font-size: var(--type-7); }
.count__of { font-size: var(--type-2); color: var(--text-muted); }
.ways { display: grid; gap: var(--space-6); margin: var(--space-5) 0 0; padding: 0; list-style: none; }
.way { display: grid; gap: var(--space-2); }
.way__ends { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: var(--space-1) var(--space-3); }
.way__host { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.way__state { font-size: var(--type-1); color: var(--text-2); }
/* The way from whoever named it, through the second person, to the server: it is drawn as far as it is open. */
.way__line { display: grid; grid-template-columns: auto 1fr auto 1fr auto; align-items: center; gap: var(--space-1); color: var(--teal-hue); }
.line { block-size: 6px; border-radius: var(--corner-pill); background: currentcolor; }
.from, .to { inline-size: 12px; block-size: 12px; border-radius: var(--corner-pill); background: currentcolor; }
.gate { inline-size: 6px; block-size: 28px; border-radius: var(--corner-pill); background: currentcolor; }
.to { inline-size: 18px; block-size: 18px; }
.way--waits .gate { background: var(--amber-hue); }
.way--waits .line--on, .way--shut .line--on { block-size: 0; border-block-start: 2px dashed var(--text-3); border-radius: 0; background: none; }
.way--waits .to, .way--shut .to { background: none; border: 2px dashed var(--text-3); }
.way--shut .way__line { color: var(--text-3); }
.way__says { flex: 1 1 20rem; display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
/* What was said of it and what can be done about it stand in one line where both have room. */
.way__foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.way__says:empty, .way__foot:not(:has(.acts)):has(.way__says:empty) { display: none; }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.acts--quiet { margin-inline-start: calc(-1 * var(--space-3)); }
.first__host { margin: 0; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.first__why, .first__by { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.first__by { font-size: var(--type-1); }
.waited { display: grid; gap: var(--space-2); margin-block: var(--space-3); }
.waited strong { font-size: var(--type-3); font-weight: var(--weight-figure); }
.first__then { margin-block-start: auto; }
.acts--first { margin-block-start: var(--space-3); }
</style>
