<script setup>
/*
 * What is not read now, who stopped it and until when, and what of ours goes on?
 *
 * The stops that hold stand on a block of their own, each with its reason, how long it has held and the way to let it go
 * on. Beside them every account stands as a socket: read, not read, or not known yet, as the server says it of each. An
 * account that is read is stopped from there; one that is not leads to its own page, where the reason is. What was
 * stopped before is a line of time, each stop as long as it lasted.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import BigFigure from '../../../components/enterprise/opening/BigFigure.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MoreRows from '../../../components/MoreRows.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import NoteLine from '../../../components/ui/NoteLine.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import Sheet from '../../../components/layout/Sheet.vue';
import SheetPart from '../../../components/layout/SheetPart.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiIcon from '../../../components/UiIcon.vue';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { asWritten, inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { momentFrom } from '../../../lib/compliance.js';
import { opensPart } from '../../../lib/pages.js';
import { say } from '../../../lib/enterprise/hub.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useFirstFew } from '../../../composables/useFirstFew.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.stops.${key}`, values);
const api = useEnterpriseApi();
const center = useEnterpriseApi('center');
const auth = useAuthStore();
const route = useRoute();
const told = useEnterpriseResource(async (ask) => {
    const [stops, accounts] = await Promise.all([ask('/reading-stops'), ask('/accounts')]);

    return { ...stops, accounts: accounts.data.filter(({ state, origin }) => origin !== 'file' && !['disconnected', 'retired'].includes(state)) };
});
const dialog = useDialog(told.load);
const mayStop = computed(() => opensPart(auth.pageOf('enterprise.stops'), 'stop'));
const mayEverywhere = computed(() => opensPart(auth.pageOf('enterprise.stops'), 'everywhere'));
const at = (moment) => formatDateTime(moment, locale.value);
const providers = computed(() => Object.values(Object.fromEntries((told.data.value?.accounts ?? []).map(({ provider }) => [provider.key, { value: provider.key, label: inLanguage(locale.value, provider.name, provider.name_ar) }]))));
const nameOf = (one) => one.account?.name ?? (one.area ? say(one.area, locale.value) : null) ?? (one.provider ? providers.value.find(({ value }) => value === one.provider)?.label ?? one.provider : null);
const n = (value) => formatNumber(value, { locale: locale.value });
const DAY = 86_400_000;
/** What was stopped by its own name, and under it how much that is: an account, a provider, an area, everything. */
const called = (one) => ({ name: nameOf(one) ?? say(one.scope, locale.value), scope: nameOf(one) === null ? null : say(one.scope, locale.value) });
const lasts = (from, to) => { const days = Math.floor((to - Date.parse(from)) / DAY); return days < 1 ? word('underADay') : tn('enterprise.center.stops.daysN', days, { n: n(days) }); };
const holding = computed(() => [
    ...(told.data.value?.everywhere ?? []).map((one, nth) => ({ key: `every-${nth}`, one, ...called(one), isEverywhere: true, held: lasts(one.since, Date.now()), about: [word('byNobody', { at: at(one.since) }), one.until ? word('untilAt', { at: at(one.until) }) : null].filter(Boolean) })),
    ...(told.data.value?.data ?? []).map((one) => ({
        key: one.id, one, ...called(one), why: one.why, held: lasts(one.stopped_at, Date.now()),
        about: [one.stopped_by ? word('by', { name: asWritten(one.stopped_by.name), at: at(one.stopped_at) }) : word('byNobody', { at: at(one.stopped_at) }), one.until ? word('untilAt', { at: at(one.until) }) : word('untilHint2')].filter(Boolean),
    })),
]);

/** Each account as its socket. `halted` is what the server says of it, whoever or whatever stopped it. */
const LOOKS = ['read', 'halted', 'unknown'];
/** What is not read stands first: of a long list on a phone the first few are what decides. */
const FIRST = ['halted', 'unknown', 'read'];
const isNarrow = useNarrow('row');
const lookOf = ({ stands }) => (stands.code === 'halted' ? 'halted' : stands.code === 'unknown' ? 'unknown' : 'read');
const sockets = computed(() => (told.data.value?.accounts ?? []).map((one) => ({ one, look: lookOf(one), to: { path: `/enterprise/integrations/accounts/${one.id}`, query: route.query.entity ? { entity: route.query.entity } : {} } }))
    .sort((one, other) => FIRST.indexOf(one.look) - FIRST.indexOf(other.look)));
const list = useFirstFew(sockets, computed(() => (isNarrow.value ? 6 : null)));
const countOf = (look) => sockets.value.filter((one) => one.look === look).length;
const legend = computed(() => LOOKS.map((look) => ({ look, count: countOf(look) })).filter(({ count }) => count > 0));

/** The stops of before on one line of time: from the first of them until today. */
const before = computed(() => {
    const all = told.data.value?.before ?? [];
    const first = Math.min(...all.map(({ stopped_at: from }) => Date.parse(from)));
    const whole = Math.max(1, Date.now() - first);

    return all.map((one) => ({
        key: one.id, ...called(one), why: one.why, held: lasts(one.stopped_at, Date.parse(one.lifted_at)),
        start: `${((Date.parse(one.stopped_at) - first) / whole) * 100}%`, long: `${((Date.parse(one.lifted_at) - Date.parse(one.stopped_at)) / whole) * 100}%`,
        about: [one.stopped_by ? word('by', { name: asWritten(one.stopped_by.name), at: at(one.stopped_at) }) : null, word('lifted', { at: at(one.lifted_at), name: asWritten(one.lifted_by?.name), why: `\u2068${one.lifted_why ?? ''}\u2069` })].filter(Boolean),
    }));
});
const since = computed(() => formatDate(new Date(Math.min(...(told.data.value?.before ?? []).map(({ stopped_at: from }) => Date.parse(from)))).toISOString(), locale.value));

const scopes = computed(() => [...((told.data.value?.accounts ?? []).length > 0 ? [{ value: 'account', label: word('account') }, { value: 'provider', label: word('provider') }] : []), { value: 'area', label: word('area') }, { value: 'company', label: word('everything') }]);
const why = () => ({ key: 'why', type: 'long', label: t('enterprise.center.whyLabel'), hint: t('enterprise.center.whyHint'), required: true, wide: true });
/** Of all, of one account, or with what is to be stopped chosen already (`held`). */
const stop = (held = {}, about = null) => dialog.ask({
    title: word('stopTitle'), about, held, body: word('confirm'), action: word('stop'), said: word('stopped'), danger: true,
    fields: [
        { key: 'scope', type: 'choice', label: word('what'), required: true, options: scopes.value },
        { key: 'account_id', type: 'choice', label: word('which'), required: true, when: ({ scope }) => scope === 'account', options: told.data.value.accounts.map((one) => ({ value: String(one.id), label: one.name })) },
        { key: 'provider', type: 'choice', label: word('which'), required: true, when: ({ scope }) => scope === 'provider', options: providers.value },
        { key: 'area', type: 'choice', label: word('which'), required: true, when: ({ scope }) => scope === 'area', options: (told.data.value.areas ?? []).map((one) => ({ value: one.code, label: say(one, locale.value) })) },
        { key: 'until', type: 'moment', label: t('enterprise.center.until'), hint: word('untilHint') }, why(),
    ],
    send: ({ until, ...body }) => api.post('/reading-stops', { ...body, ...(until ? { until: momentFrom(until) } : {}) }),
});
/** Of a provider this company need not have: all there are can be named. */
const stopEverywhere = () => dialog.ask(async () => {
    const { data } = await api.get('/connectors');

    return {
        title: word('stopEveryTitle'), body: word('confirmEvery'), action: word('stopEvery'), said: word('stoppedEvery'), danger: true,
        fields: [
            { key: 'scope', type: 'choice', label: word('what'), required: true, options: [{ value: 'provider', label: word('provider') }, { value: 'everything', label: word('every') }] },
            { key: 'provider', type: 'choice', label: word('which'), required: true, when: ({ scope }) => scope === 'provider', options: data.map((one) => ({ value: one.key, label: inLanguage(locale.value, one.name, one.name_ar) })) },
            { key: 'until', type: 'moment', label: t('enterprise.center.until'), hint: word('untilHint') }, why(),
        ],
        send: ({ scope, until, provider, why: because }) => center.put('/reading-stops', { why: because, ...(scope === 'provider' ? { provider } : {}), ...(until ? { until: momentFrom(until) } : {}) }),
    };
});
const goOnEverywhere = ({ one, name, scope }) => dialog.ask({
    title: word('goOnEveryTitle'), about: name, note: scope, body: word('goOnEverySays'), action: word('goOn'), said: word('wentOnEvery'), fields: [],
    send: () => center.delete('/reading-stops', one.provider ? { provider: one.provider } : {}),
});
/** What is behind meanwhile is said before it goes on. */
const goOn = ({ one, name, why: because }) => dialog.ask(async () => {
    const { data } = await api.get(`/reading-stops/${one.id}/look`);
    const said = data.filter(({ count }) => count > 0).map((one) => inLanguage(locale.value, one.label, one.label_ar));

    return { title: word('goOnTitle'), about: name, note: because, body: inOneLine(said, locale.value) || null, action: word('goOn'), said: word('wentOn'), fields: [why()], send: (body) => api.post(`/reading-stops/${one.id}/end`, body) };
});
</script>

<template>
  <EnterprisePage :title="t('enterprise.center.pages.stops')" :subtitle="word('subtitle')">
    <template v-if="mayStop || mayEverywhere" #actions>
      <UiButton v-if="mayEverywhere" size="sm" variant="ghost" :loading="dialog.opening.value !== null" @click="stopEverywhere">{{ word('stopEvery') }}</UiButton>
      <UiButton v-if="mayStop" size="sm" variant="danger" @click="stop()">{{ word('stop') }}</UiButton>
    </template>
    <ResourceState :resource="told" :rows="4" page>
      <!-- Nothing is connected and nothing was ever stopped: there is nothing here to stop one by one. What the bar stops is stopped there. -->
      <NothingYet v-if="sockets.length === 0 && holding.length === 0 && before.length === 0" :text="word('noAccounts')" :means="word('subtitle')"><UiButton variant="primary" to="/enterprise/integrations/catalogue">{{ t('enterprise.center.pages.catalogue') }}</UiButton></NothingYet>
      <Gripping v-else form="step" :beside-first="holding.length > 0" :wide="7" :rows="[200, 180]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('accounts')" :wide="12" :grips="grips">
            <p v-if="sockets.length > 0" class="count"><BigFigure class="big" :metric="{ state: 'ok', value: countOf('read') }" kind="count" /> <span class="count__of">{{ isolateFigures(tn('enterprise.center.stops.ofAccounts', sockets.length, { n: n(sockets.length) })) }}</span></p>
            <p v-else class="noAccount">{{ word('noAccounts') }}</p>
            <ul class="board">
              <li v-for="{ one, look, to } in list.shown.value" :key="one.id" class="account">
                <i :class="`socket socket--${look}`" aria-hidden="true" />
                <OpenableLink class="account__name" :to="to"><bdi>{{ one.name }}</bdi></OpenableLink>
                <span class="heard">{{ say(one.stands, locale) }}</span>
                <UiButton v-if="mayStop && look !== 'halted'" size="sm" variant="ghost" :aria-label="`${word('stopOne')}: ${one.name}`" @click="stop({ scope: 'account', account_id: String(one.id) }, one.name)">{{ word('stopOne') }}</UiButton>
              </li>
            </ul>
            <MoreRows v-if="list.isLong.value" class="all" :all="list.all.value" :count="sockets.length" @toggle="list.toggle()" />
            <ul v-if="sockets.length > 0" class="legend">
              <li v-for="one in legend" :key="one.look"><i :class="`socket socket--${one.look}`" aria-hidden="true" />{{ word(`looks.${one.look}`) }} <b class="num">{{ n(one.count) }}</b></li>
            </ul>
            <NoteLine v-if="holding.length === 0 && countOf('halted') > 0" :notes="[word('notByAStop')]" />
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile v-if="holding.length > 0" hue="amber" :title="word('now')" :wide="12" :grips="grips">
            <ul class="holding">
              <li v-for="row in holding" :key="row.key" class="held">
                <strong class="held__name"><bdi>{{ row.name }}</bdi></strong>
                <span class="held__scope">{{ row.isEverywhere ? word('everywhere') : row.scope }}</span>
                <span class="held__long">{{ isolateFigures(row.held) }}</span>
                <span v-if="row.why" class="held__why"><bdi><q>{{ row.why }}</q></bdi></span>
                <span v-for="line in row.about" :key="line" class="held__line">{{ isolateFigures(line) }}</span>
                <span v-if="row.isEverywhere && !mayEverywhere" class="held__line">{{ word('everywhereSays') }}</span>
                <UiButton v-if="row.isEverywhere ? mayEverywhere : row.one.may.includes('let_go_on')" class="held__act" size="sm" variant="primary" :aria-label="`${word('goOn')}: ${row.name}`" @click="row.isEverywhere ? goOnEverywhere(row) : goOn(row)">{{ word('goOn') }}</UiButton>
              </li>
            </ul>
          </Tile>
          <Tile v-else hue="teal" :title="word('now')" :wide="12" :grips="grips">
            <p class="nothing">{{ word('nothing') }}</p>
            <p v-if="mayStop" id="can-be-stopped" class="choices__name">{{ word('canBe') }}</p>
            <ul v-if="mayStop" class="choices" aria-labelledby="can-be-stopped">
              <li v-for="one in scopes" :key="one.value"><button type="button" class="choice" @click="stop({ scope: one.value })"><UiIcon name="pause" :size="18" />{{ one.label }}</button></li>
            </ul>
            <p class="nothing__then">{{ word('subtitle') }} {{ word('confirm') }}</p>
          </Tile>
        </template>
      </Gripping>
      <Sheet v-if="before.length > 0" :title="word('before')">
        <SheetPart>
          <ul class="past">
            <li v-for="row in before" :key="row.key" class="was">
              <div class="was__head"><strong><bdi>{{ row.name }}</bdi></strong><span v-if="row.scope">{{ row.scope }}</span></div>
              <div class="was__time"><div class="was__line" aria-hidden="true"><i :style="{ insetInlineStart: row.start, inlineSize: row.long }" /></div><b>{{ isolateFigures(row.held) }}</b></div>
              <div class="was__says"><span><bdi><q>{{ row.why }}</q></bdi></span><span v-for="line in row.about" :key="line">{{ isolateFigures(line) }}</span></div>
            </li>
          </ul>
          <div class="was" aria-hidden="true"><div class="axis"><bdi>{{ since }}</bdi><bdi>{{ word('today') }}</bdi></div></div>
        </SheetPart>
      </Sheet>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.count { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2) var(--space-3); margin: 0; }
.count :deep(.big) { font-size: var(--type-7); }
.count__of { font-size: var(--type-2); color: var(--text-muted); }
.noAccount { margin: 0; font-size: var(--type-3); color: var(--text-2); }
/* A socket as on the board of the catalogue: filled is read, broken is not, and a dot in a ring is not known yet. */
.socket { display: inline-block; flex: none; inline-size: 18px; block-size: 18px; border-radius: var(--corner-pill); }
.socket--read { background: var(--teal-hue); box-shadow: inset 0 0 0 5px var(--teal-hue), inset 0 0 0 9px var(--teal-on); }
.socket--halted { border: 2px dashed var(--amber-hue); }
.socket--unknown { border: 2px solid var(--text-3); }
.board { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 15rem), 1fr)); gap: var(--space-1) var(--space-5); margin: var(--space-4) 0; padding: 0; list-style: none; }
.account { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: var(--space-3); min-block-size: 36px; }
.account__name { font-size: var(--type-2); line-height: var(--leading-head); color: var(--text); }
.account__name:hover { text-decoration-line: underline; text-underline-offset: 4px; }
/* The socket says it to the eye, the key names it, and here it is for the ear. */
.heard { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); }
.legend { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); margin: auto 0 0; padding: 0; list-style: none; font-size: var(--type-1); color: var(--text-muted); }
.legend li { display: flex; align-items: center; gap: var(--space-2); }
.legend b { font-weight: var(--weight-name); color: var(--text); }
.holding { display: grid; gap: var(--space-6); margin: 0; padding: 0; list-style: none; }
.held { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-1) var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.held > * { grid-column: 1 / -1; }
.held__name { grid-column: 1; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.held__scope { grid-row: 2; }
.held__long { grid-column: 2; grid-row: 1; align-self: baseline; font-size: var(--type-3); font-weight: var(--weight-figure); }
/* What somebody wrote runs its own way with its quotation marks, and lies where the lines of the page lie. */
.held__why { font-size: var(--type-2); }
.held__act { justify-self: start; margin-block-start: var(--space-2); }
.nothing { margin: 0; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.choices__name { margin: var(--space-4) 0 var(--space-2); font-size: var(--type-2); }
.choices { display: grid; gap: var(--space-2); margin: 0 0 var(--space-4); padding: 0; list-style: none; }
.choice { display: flex; align-items: center; gap: var(--space-3); inline-size: 100%; min-block-size: 44px; padding-inline: var(--space-4); font: inherit; font-size: var(--type-2); font-weight: var(--weight-name); color: inherit; text-align: start; background: color-mix(in srgb, var(--on) 12%, transparent); border: 0; border-radius: var(--corner-pill); cursor: pointer; }
.choice:hover { background: color-mix(in srgb, var(--on) 20%, transparent); }
.nothing__then { margin: auto 0 0; font-size: var(--type-2); line-height: var(--leading-body); }
.past { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.was { display: grid; grid-template-columns: 13rem minmax(0, 1fr) minmax(0, 1fr); align-items: start; gap: var(--space-2) var(--space-6); }
.was__head, .was__says { display: grid; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.was__head strong { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.was__says q { font-size: var(--type-2); color: var(--text); }
.was__time { display: grid; gap: var(--space-2); }
.was__time b { font-size: var(--type-2); font-weight: var(--weight-figure); }
/* Time runs from left to right in both languages. */
.was__line { direction: ltr; position: relative; block-size: 12px; margin-block-start: var(--space-1); border-radius: var(--corner-pill); background: color-mix(in srgb, var(--text) 10%, transparent); }
.was__line i { position: absolute; inset-block: 0; min-inline-size: 6px; border-radius: var(--corner-pill); background: var(--amber-hue); }
.axis { grid-column: 2; direction: ltr; display: flex; justify-content: space-between; font-size: var(--type-1); color: var(--text-muted); }
@media (max-width: 760px) {
  .was { grid-template-columns: minmax(0, 1fr); }
  .axis { grid-column: 1; margin-block-start: var(--space-3); }
  .board { margin-block-end: 0; }
  .all { margin: 0 calc(-1 * var(--space-3)) var(--space-3); }
}
</style>
