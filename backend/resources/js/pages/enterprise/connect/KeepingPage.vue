<script setup>
/*
 * How long is what came kept, what was cut short, and how is one person taken out of all of it?
 *
 * Every kind of data is a line that runs on: without an end where nobody chose one, and cut where somebody did, with its
 * days at the cut. They stand by what they are about and not one under the other, so all of them are seen at once, and a
 * line that is pressed is the way to change it. The forgetting of a person is no kind of data: it has a block of its own,
 * with what goes and what stays beside its act.
 */
import { computed, ref } from 'vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import ResourceState from '../../../components/ResourceState.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiIcon from '../../../components/UiIcon.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { asWritten } from '../../../lib/bilingual.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useUiStore } from '../../../stores/ui.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.keeping.${key}`, values);
const api = useEnterpriseApi();
const keeping = useEnterpriseResource((ask) => ask('/keeping'));
const dialog = useDialog(keeping.load);
const named = (one) => inLanguage(locale.value, one.name, one.name_ar);
const n = (value) => formatNumber(value, { locale: locale.value });
const long = ({ days }) => (days === null ? word('forever') : tn('enterprise.center.keeping.daysN', days, { n: n(days) }));
const whose = (row) => (row.whose !== null && row.whose !== 'company' ? word('byRule') : row.chosen_by ? word('chosen', { name: asWritten(row.chosen_by), at: formatDateTime(row.chosen_at, locale.value) }) : word('usual'));
const rows = computed(() => (keeping.data.value?.data ?? []).map((one) => ({ ...one, id: one.dataset, long: long(one), by: one.days === null && !one.chosen_by ? null : whose(one) })));

/** The kinds as they belong together. One that is not named here yet stands among the last. */
const GROUPS = {
    stores: ['orders', 'returns', 'listings', 'promotions'],
    money: ['charges', 'refunds', 'disputes', 'payouts', 'balances', 'movements', 'ledger_balances', 'ledger_entries'],
    goods: ['parcels', 'stock', 'supplies', 'freights', 'defects'],
    found: ['campaigns', 'creatives', 'ad_days', 'web_days', 'search_days'],
    technology: ['subscriptions', 'plans', 'bills', 'cost_lines', 'usage_days', 'service_checks', 'incidents', 'resources'],
};
const groupOf = ({ dataset }) => Object.keys(GROUPS).find((key) => GROUPS[key].includes(dataset)) ?? 'work';
const groups = computed(() => [...Object.keys(GROUPS), 'work'].map((key) => ({ key, rows: rows.value.filter((one) => groupOf(one) === key) })).filter(({ rows: its }) => its.length > 0));
/** On a phone a group is its name and how many it holds, open from the start where an end holds for one of them. */
const isNarrow = useNarrow('row');
const folded = ref({});
const isOpen = ({ key, rows: its }) => folded.value[key] ?? its.some(({ days }) => days !== null);
const fold = (group) => { folded.value = { ...folded.value, [group.key]: !isOpen(group) }; };
/** Which kinds an end holds for: they are the news of this page. */
const cut = computed(() => rows.value.filter(({ days }) => days !== null));
/** The longest that ends reaches seven tenths of the way: what has no end goes past all of them. */
const longest = computed(() => Math.max(1, ...cut.value.map(({ days }) => days)));
const reach = ({ days }) => (days === null ? '100%' : `${Math.max(3, (days / longest.value) * 70)}%`);
const usualLong = computed(() => (cut.value.length === rows.value.length ? tn('enterprise.center.keeping.cutN', cut.value.length, { n: n(cut.value.length) }) : word('forever')));
const finding = computed(() => (cut.value.length === 0 ? word('allKept', { n: n(rows.value.length) }) : word('someKept', { n: n(rows.value.length), differ: n(cut.value.length) })));

const why = () => ({ key: 'why', type: 'long', label: t('enterprise.center.whyLabel'), hint: t('enterprise.center.whyHint'), required: true, wide: true });
const change = (row) => dialog.ask({
    title: word('changeTitle', { what: named(row) }), body: row.days === null ? word('shorter') : `${long(row)}. ${word('shorter')}`, action: t('enterprise.center.steps.save'), said: word('changed'), danger: true,
    fields: [{ key: 'days', type: 'number', label: word('daysLabel'), hint: word('daysHint') }, why()], held: { days: row.chosen === null ? '' : String(row.chosen) },
    // What is no number goes as it was typed: the server says so, and nobody reads that it is kept that long.
    send: ({ days, ...body }) => api.put(`/keeping/${row.dataset}`, { days: days ? (Number.isNaN(Number(days)) ? days : Number(days)) : null, ...body }),
});
const KINDS = ['email', 'phone', 'account', 'number'];
const forget = (kind = null) => dialog.ask({
    title: word('forgetTitle'), body: `${word('forgetSays')} ${word('forgetWarns')}`, action: word('forget'), danger: true,
    fields: [
        { key: 'kind', type: 'choice', label: word('kind'), required: true, options: KINDS.map((value) => ({ value, label: word(`kinds.${value}`) })) },
        { key: 'value', type: 'text', label: word('value'), required: true, wide: true },
    ], held: kind === null ? {} : { kind },
    // Who is meant stands once more over the button: a letter too few forgets somebody else, and it cannot be undone.
    tally: ({ kind: by, value }) => (by && value ? t('enterprise.center.keeping.forgets', { by: word(`kinds.${by}`), value: asWritten(value) }) : ''),
    send: async (body) => { const { data } = await api.post('/forget', body); useUiStore().toast(word('forgotten', { n: n(data.rows) }), 'success'); return data; },
});
</script>

<template>
  <EnterprisePage :title="t('enterprise.center.pages.keeping')" :subtitle="word('subtitle')">
    <ResourceState :resource="keeping" :rows="10" page>
      <Gripping form="step" stacked :wide="8" :rows="[240, 150]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('days')" :wide="12" :grips="grips">
            <p class="kept">{{ isolateFigures(usualLong) }}</p>
            <p class="finding">{{ isolateFigures(finding) }}</p>
            <div class="groups">
              <section v-for="group in groups" :key="group.key" class="group" :aria-labelledby="`kept-${group.key}`">
                <h3 :id="`kept-${group.key}`"><button v-if="isNarrow" type="button" class="fold" :aria-expanded="isOpen(group)" @click="fold(group)">{{ word(`groups.${group.key}`) }}<span class="fold__count">{{ n(group.rows.length) }}</span><UiIcon :name="isOpen(group) ? 'up' : 'down'" :size="16" /></button><template v-else>{{ word(`groups.${group.key}`) }}</template></h3>
                <ul v-if="!isNarrow || isOpen(group)">
                  <li v-for="row in group.rows" :key="row.id">
                    <button type="button" class="kind" :class="{ 'kind--cut': row.days !== null }" :aria-label="`${word('change')}: ${named(row)}`" :aria-describedby="`long-${row.id}`" :title="word('change')" @click="change(row)">
                      <span class="kind__name">{{ named(row) }}</span>
                      <!-- Without an end is said once over them all: here it is a line that runs on, and a word for the ear. -->
                      <span :id="`long-${row.id}`" :class="row.days === null ? 'heard' : 'kind__long'">{{ isolateFigures(row.long) }}</span>
                      <span class="kind__line" aria-hidden="true"><i :style="{ inlineSize: reach(row) }" /><template v-if="row.days === null"><b /><b /><b /></template></span>
                    </button>
                    <p v-if="row.by" class="kind__by">{{ isolateFigures(row.by) }}</p>
                  </li>
                </ul>
              </section>
            </div>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile hue="orchid" :title="word('forgetTitle')" :wide="12" :grips="grips">
            <p class="forget">{{ word('forgetSays') }}</p>
            <p id="known-by" class="known">{{ word('kind') }}</p>
            <ul class="kinds" aria-labelledby="known-by">
              <li v-for="kind in KINDS" :key="kind"><button type="button" class="by" @click="forget(kind)">{{ word(`kinds.${kind}`) }}<UiIcon name="chevron" :size="16" /></button></li>
            </ul>
            <p class="forget__warns">{{ word('forgetWarns') }}</p>
            <UiButton class="forget__act" variant="primary" @click="forget()">{{ word('forget') }}</UiButton>
          </Tile>
        </template>
        <Tile :title="word('staysTitle')" :wide="12">
          <ul class="stays"><li v-for="one in ['closed', 'law', 'open']" :key="one"><UiIcon name="locked" :size="18" />{{ word(`stays.${one}`) }}</li></ul>
          <p class="older">{{ word('shorter') }}</p>
        </Tile>
      </Gripping>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.kept { margin: 0; font-size: var(--type-7); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.finding { margin: var(--space-4) 0 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.groups { columns: 2; column-gap: var(--space-7); margin-block-start: var(--space-5); }
.group { break-inside: avoid; margin-block-end: var(--space-5); }
.group h3 { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text-muted); }
.group ul { margin: 0; padding: 0; list-style: none; }
.kind { display: grid; grid-template-columns: minmax(0, 11rem) minmax(0, 1fr) auto; align-items: center; gap: var(--space-3); inline-size: calc(100% + 2 * var(--space-3)); min-block-size: 32px; margin-inline: calc(-1 * var(--space-3)); padding-inline: var(--space-3); font: inherit; font-size: var(--type-2); line-height: var(--leading-head); color: inherit; text-align: start; background: none; border: 0; border-radius: var(--corner-pill); cursor: pointer; }
.kind:hover { background: color-mix(in srgb, var(--text) 8%, transparent); }
.kind__name { padding-block: var(--space-1); }
/* What has no end runs on past the eye in dots; what has one is cut there, whole up to its last day. Time runs from left to right. */
.kind__line { direction: ltr; display: flex; align-items: center; gap: var(--space-1); grid-column: 2; grid-row: 1; }
.kind__line i { flex: 0 1 auto; min-inline-size: 0; block-size: 6px; border-radius: var(--corner-pill); background: var(--teal-hue); }
.kind__line b { flex: none; inline-size: 6px; block-size: 6px; border-radius: var(--corner-pill); background: var(--teal-hue); }
.kind--cut .kind__line i { background: var(--amber-hue); }
.kind__long { grid-column: 3; grid-row: 1; font-weight: var(--weight-figure); }
.kind__by { margin: 0 0 var(--space-2); font-size: var(--type-1); color: var(--text-muted); }
.heard { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); }
.forget { margin: 0; font-size: var(--type-3); line-height: var(--leading-body); }
.forget__warns { margin: auto 0 var(--space-3); padding-block-start: var(--space-4); font-size: var(--type-2); }
.forget__act { align-self: start; justify-self: start; }
.known { margin: var(--space-4) 0 var(--space-2); font-size: var(--type-2); }
.kinds { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.by { display: flex; align-items: center; justify-content: space-between; inline-size: 100%; min-block-size: 44px; padding-inline: var(--space-4); font: inherit; font-size: var(--type-2); font-weight: var(--weight-name); color: inherit; text-align: start; background: color-mix(in srgb, var(--on) 12%, transparent); border: 0; border-radius: var(--corner-pill); cursor: pointer; }
.by:hover { background: color-mix(in srgb, var(--on) 20%, transparent); }
.stays { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-body); }
.stays li { display: flex; align-items: center; gap: var(--space-3); }
.older { margin: auto 0 0; padding-block-start: var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.fold { display: grid; grid-template-columns: minmax(0, 1fr) auto auto; align-items: center; gap: var(--space-3); inline-size: 100%; min-block-size: 44px; padding: 0; font: inherit; font-size: var(--type-3); color: var(--text); text-align: start; background: none; border: 0; cursor: pointer; }
.fold__count { font-size: var(--type-2); color: var(--text-muted); }
@media (max-width: 760px) {
  .groups { columns: 1; }
  .group { margin-block-end: var(--space-1); }
  .kept { font-size: var(--type-6); }
  .kind { grid-template-columns: minmax(0, 11.5rem) minmax(0, 1fr) auto; min-block-size: 40px; }
}
</style>
