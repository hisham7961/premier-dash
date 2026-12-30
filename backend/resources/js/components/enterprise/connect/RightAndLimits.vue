<script setup>
/*
 * What an account may do and how far, as three parts of the sheet it stands in: each key on the days it holds, what may be asked
 * and what it may cost against what was, and the connector it runs on with whoever said that a page of it is right.
 */
import { computed } from 'vue';
import AlertBanner from '../../AlertBanner.vue';
import FactList from '../../legal/FactList.vue';
import RowList from '../../legal/RowList.vue';
import SheetPart from '../../layout/SheetPart.vue';
import UiButton from '../../UiButton.vue';
import { decimalsOf, formatDecimal } from '../../../lib/money.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { asWritten, inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    account: { type: Object, required: true }, life: { type: Object, required: true }, health: { type: Object, default: null }, connector: { type: Object, default: null },
    /** What may be done with it now, of `useConnectedAccountActs`. */
    acts: { type: Array, required: true },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.right.${key}`, values);
const named = (one) => inLanguage(locale.value, one.name, one.name_ar);
const n = (value) => formatNumber(value, { locale: locale.value });
const money = (amount, currency) => `${formatDecimal(amount, { decimals: decimalsOf(String(amount), 2), locale: locale.value })} ${currency}`;
const day = (moment) => formatDate(moment, locale.value);
const of = (...keys) => props.acts.filter(({ key }) => keys.includes(key));

const NOW = Date.now();
/** How much of the days a key holds is behind it. One without an end runs on. */
const share = (one) => { const [from, to] = [Date.parse(one.since), Date.parse(one.until)]; return !one.until || !(to > from) ? null : Math.max(0, Math.min(100, ((NOW - from) / (to - from)) * 100)); };
const secrets = computed(() => props.account.secrets.filter(({ is_there: there }) => there).map((one) => ({
    ...one, title: named(one), gone: share(one), presses: Boolean(one.is_over || one.ends_soon),
    given: one.by ? word('since', { name: asWritten(one.by), day: day(one.since) }) : word('sinceNobody', { day: day(one.since) }),
    ends: one.until === null ? word('noEnd') : word(one.is_over ? 'endedOn' : 'endsOn', { day: day(one.until) }),
})));
/** What was used of what may be, as a bar: the questions of today, and the money of this month. */
const used = (part, all) => (Number(all) > 0 && part !== null && part !== undefined ? Math.min(100, (Number(part) / Number(all)) * 100) : null);

const limits = computed(() => {
    const { asked_today: today, a_day: all } = props.health?.evidence ?? {};
    const budget = props.life.budget;

    return [
        { key: 'today', label: word('today'), value: all === null || all === undefined ? word('noLimit') : word('ofADay', { n: n(today ?? 0), all: n(all) }), sentence: true, used: used(today ?? 0, all) },
        ...(budget?.costs ? [
            { key: 'costs', label: word('costs'), value: inLanguage(locale.value, budget.says, budget.says_ar), sentence: true },
            { key: 'may', label: word('may'), value: budget.in_force ? money(budget.in_force.amount, budget.in_force.currency) : word('noBudget'), sentence: !budget.in_force, note: budget.waits ? word('waitsFor', { amount: money(budget.waits.amount, budget.waits.currency) }) : null },
            { key: 'spent', label: word('spent'), value: budget.this_month ? word('spentSays', { amount: money(budget.this_month.spent, budget.this_month.currency), n: n(budget.this_month.questions) }) : null, sentence: true, used: budget.this_month && budget.in_force && budget.this_month.currency === budget.in_force.currency ? used(budget.this_month.spent, budget.in_force.amount) : null },
        ] : [{ key: 'costs', label: word('costs'), value: t('enterprise.center.catalogue.noCost'), sentence: true }]),
    ].filter(({ value }) => value !== null);
});
const datasetOf = (key) => { const one = props.connector?.datasets.find((it) => it.key === key); return one ? named(one) : key; };
const proofs = computed(() => props.life.proofs.map((one, nth) => ({
    key: nth, name: word('proofBy', { dataset: datasetOf(one.dataset), name: one.by ?? '', at: formatDateTime(one.at, locale.value) }), about: [inOneLine([word('versionIs', { n: n(one.version) }), one.kind === 'sandbox_verified' ? word('proofTrial') : null], locale.value)],
})));
const retired = computed(() => props.life.connector_retired);
</script>

<template>
  <SheetPart :title="word('title')">
    <div v-if="life.rights_beyond.length > 0" class="beyond" role="group" :aria-label="word('beyond')">
      <p class="lead">{{ word('beyond') }}</p>
      <ul><li v-for="one in life.rights_beyond" :key="one"><bdi>{{ one }}</bdi></li></ul>
      <p>{{ word('beyondSays') }}</p>
      <div v-if="of('allow_rights').length > 0"><UiButton v-for="act in of('allow_rights')" :key="act.key" size="sm" @click="act.run">{{ act.label }}</UiButton></div>
    </div>
    <p v-if="secrets.length === 0" class="quiet">{{ word('none') }}</p>
    <ul v-else class="keys">
      <li v-for="one in secrets" :key="one.key">
        <p class="lead">{{ one.title }}</p>
        <span class="days" :class="{ 'days--open': one.gone === null, 'days--presses': one.presses }" aria-hidden="true"><i :style="{ inlineSize: one.gone === null ? '34%' : `${one.gone}%` }" /></span>
        <p class="ends"><span>{{ isolateFigures(one.given) }}</span><span :class="{ presses: one.presses }">{{ isolateFigures(one.ends) }}</span></p>
        <p v-if="(one.scopes ?? []).length > 0" class="quiet">{{ word('reach') }}: <bdi class="mono">{{ one.scopes.join(', ') }}</bdi></p>
      </li>
    </ul>
    <p v-if="of('renew', 'rotate', 'take_back_secret').length > 0" class="acts"><UiButton v-for="act in of('renew', 'rotate', 'take_back_secret')" :key="act.key" size="sm" :variant="act.key === 'take_back_secret' ? 'ghost' : 'secondary'" @click="act.run">{{ act.label }}</UiButton></p>
  </SheetPart>
  <div class="pair">
    <SheetPart :title="word('limits')">
      <dl class="limits">
        <div v-for="one in limits" :key="one.key">
          <dt>{{ one.label }}</dt>
          <dd>
            <span :class="{ figure: !one.sentence || one.key === 'today' }">{{ isolateFigures(one.value) }}</span>
            <span v-if="one.used !== undefined && one.used !== null" class="days" aria-hidden="true"><i :style="{ inlineSize: `${one.used}%` }" /></span>
            <span v-if="one.note" class="waits">{{ isolateFigures(one.note) }}</span>
          </dd>
        </div>
      </dl>
      <p v-if="of('set_budget').length > 0" class="acts"><UiButton v-for="act in of('set_budget')" :key="act.key" size="sm" @click="act.run">{{ act.label }}</UiButton></p>
    </SheetPart>
    <SheetPart :title="word('version')">
      <p class="lead">{{ life.version.runs_on === null ? t('enterprise.center.unknown') : isolateFigures(word('versionIs', { n: n(life.version.runs_on) })) }}<span v-if="life.version.newer" class="newer">{{ isolateFigures(word('newer', { n: n(life.version.newer) })) }}</span></p>
      <AlertBanner v-if="retired" tone="warning" :body="inLanguage(locale, retired.why, retired.why_ar)" />
      <h4>{{ word('proof') }}</h4>
      <p v-if="proofs.length === 0" class="quiet">{{ word('proofNone') }}</p>
      <RowList v-else :rows="proofs" bare />
      <p v-if="of('move_version', 'back_version', 'take_diagnosis').length > 0" class="acts"><UiButton v-for="act in of('move_version', 'back_version', 'take_diagnosis')" :key="act.key" size="sm" :variant="act.key === 'move_version' ? 'secondary' : 'ghost'" @click="act.run">{{ act.label }}</UiButton></p>
      <p v-if="of('take_diagnosis').length > 0" class="quiet">{{ word('diagnosis') }}</p>
    </SheetPart>
  </div>
</template>

<style scoped>
.pair { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: start; gap: 0 var(--space-7); }
.pair > * { padding-block-start: var(--space-6); }
p, h4, ul { margin: 0; }
.lead { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.newer { margin-inline-start: var(--space-3); font-size: var(--type-1); font-weight: var(--weight-text); color: var(--amber-ink); }
.quiet { max-width: 72ch; margin-block-start: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-4); }
.keys { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr)); gap: var(--space-5) var(--space-6); padding: 0; list-style: none; }
.days { position: relative; display: block; max-inline-size: 42rem; block-size: 12px; margin-block: var(--space-2); overflow: hidden; border-radius: var(--corner-pill); background: color-mix(in srgb, var(--text) 14%, transparent); }
.days i { display: block; block-size: 100%; border-radius: var(--corner-pill); background: var(--teal-hue); }
/* No end is known: what is behind it is solid, and it runs on in dots. */
.days--open { background: none; }
.days--open::after { content: ''; position: absolute; inset-block-start: 5px; inset-inline: 36% 0; border-block-start: 3px dotted var(--teal-hue); }
.days--presses i { background: var(--coral-hue); }
.ends { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-1) var(--space-5); max-inline-size: 42rem; font-size: var(--type-1); line-height: var(--leading-body); }
.presses { font-weight: var(--weight-name); color: var(--coral-ink); }
.beyond { display: grid; gap: var(--space-3); margin-block-end: var(--space-5); padding: var(--space-4) var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); color: var(--amber-on); background: var(--amber-fill); border-radius: var(--corner-inner); }
.beyond ul { display: flex; flex-wrap: wrap; gap: var(--space-2); padding: 0; list-style: none; }
.beyond li { padding: var(--space-1) var(--space-3); font-weight: var(--weight-name); overflow-wrap: anywhere; background: color-mix(in srgb, var(--amber-on) 12%, transparent); border-radius: var(--corner-pill); }
.limits { display: grid; gap: var(--space-4); margin: 0; }
.limits dt { font-size: var(--type-1); color: var(--text-muted); }
.limits dd { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.figure { font-size: var(--type-3); font-weight: var(--weight-name); }
.waits { display: block; font-size: var(--type-1); color: var(--amber-ink); }
h4 { margin-block: var(--space-4) var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); }
.mono { overflow-wrap: anywhere; }
/* The days a key holds run from left to right in both languages, as days do everywhere. */
.keys .days, .keys .ends { direction: ltr; }
[dir='rtl'] .keys .ends > * { direction: rtl; }
@media (max-width: 1000px) { .pair { grid-template-columns: minmax(0, 1fr); } }
</style>
