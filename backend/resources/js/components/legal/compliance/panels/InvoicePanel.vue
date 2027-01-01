<script setup>
/*
 * Which invoices of the period carry what an approved rule asks an invoice to carry: how many do, as a part of those that were read, and
 * beside it which detail is missing how often, the required ones first. What every invoice carries is one line. The invoices that lack
 * something follow; where all of them lack the same it is said once.
 *
 * Nothing here is cleared: no invoice goes to a tax authority from this platform, and a complete one
 * is only complete.
 */
import { computed, ref } from 'vue';
import FigureText from '../../../ui/FigureText.vue';
import Gripping from '../../../layout/Gripping.vue';
import HoldsLine from '../HoldsLine.vue';
import NoteLine from '../../../ui/NoteLine.vue';
import ResourceState from '../../../ResourceState.vue';
import Sheet from '../../../layout/Sheet.vue';
import SheetPart from '../../../layout/SheetPart.vue';
import StatusChip from '../../../StatusChip.vue';
import Stretch from '../../../marks/Stretch.vue';
import Tile from '../../../layout/Tile.vue';
import UiButton from '../../../UiButton.vue';
import { isolateFigures } from '../../../figureText.js';
import { compliance as api } from '../../../../api/endpoints.js';
import { useEntityResource, useFilingPeriod } from '../../../../composables/useLegalScope.js';
import { useI18n } from '../../../../i18n/index.js';
import { requirementPlace, said, toneOf } from '../../../../lib/compliance.js';
import { formatDate, formatDateRange, formatList, formatNumber } from '../../../../lib/format.js';

const props = defineProps({
    module: { type: Object, required: true },
    entity: { type: Number, required: true },
    workspace: { type: String, required: true },
});

const { t, tn, locale } = useI18n();
const { period } = useFilingPeriod();

const answer = useEntityResource(
    (entity, signal) => api.invoiceReadiness(entity, { from: period.value.from, to: period.value.to }, signal),
    () => period.value.key,
);
const data = computed(() => answer.data.value?.data ?? {});
const count = (n) => formatNumber(n, { locale: locale.value });

const names = computed(() => Object.fromEntries((data.value.fields ?? []).map((field) => [field.field, said(field, locale.value)])));
const required = (field) => (field.required === true ? 'yes' : field.required === false ? 'no' : 'unknown');

const fields = computed(() => (data.value.fields ?? []).map((field) => ({
    ...field, id: field.field, lacks: field.blank + field.not_known, to: field.requirement_id ? requirementPlace(props.workspace, props.module.key, field.requirement_id, props.entity) : null,
})));
/** What some invoice lacks: the required ones first, then the more often the higher. */
const lackingFields = computed(() => fields.value.filter((field) => field.lacks > 0).sort((a, b) => Number(b.required === true) - Number(a.required === true) || b.lacks - a.lacks));
const wholeFields = computed(() => fields.value.filter((field) => field.lacks === 0));
const most = computed(() => Math.max(data.value.checked ?? 0, ...fields.value.map((field) => field.lacks), 1));
const readyOf = computed(() => (data.value.ready?.state === 'ok' && data.value.checked > 0 ? Number(data.value.ready.value) / data.value.checked : null));
const every = ref(false);
const FEW = 12;
const short = computed(() => (every.value ? data.value.invoices.data : data.value.invoices.data.slice(0, FEW)));
const lacking = (row) => formatList([...row.blank, ...row.not_known].map((key) => names.value[key] ?? key), locale.value);
/** What every one of them lacks, and the company all of them are of, are said once. */
const alikeIn = (read) => { const all = new Set((data.value.invoices?.data ?? []).map(read)); return all.size === 1 ? [...all][0] : null; };
const sameLack = computed(() => alikeIn(lacking));
const sameCompany = computed(() => alikeIn((row) => row.company?.name ?? ''));
</script>

<template>
  <ResourceState :resource="answer" :rows="4">
    <Gripping form="step" :wide="5" :rows="[200, 100]">
      <template #lead="{ grips }">
        <Tile rank="lead" :title="t('legal.compliance.invoice.ready')" :wide="12" :grips="grips">
          <p class="quiet">{{ formatDateRange(data.from, data.to, locale) }}</p>
          <p class="figure"><FigureText :metric="data.ready" kind="count" /></p>
          <p v-if="data.ready.state !== 'ok' && said(data.ready, locale, 'detail')" class="line">{{ said(data.ready, locale, 'detail') }}</p>
          <div v-if="readyOf !== null" class="share" aria-hidden="true"><Stretch v-if="readyOf > 0" hue="teal" :round="10" :style="{ flexGrow: readyOf }" /><Stretch v-if="readyOf < 1" hue="coral" :round="10" :style="{ flexGrow: 1 - readyOf }" /></div>
          <p v-if="data.checked !== null" class="line">{{ isolateFigures(tn('legal.compliance.invoice.checked', data.checked, { n: count(data.checked) })) }}</p>
          <p v-if="data.companies_not_verified > 0" class="line">{{ isolateFigures(tn('legal.compliance.invoice.leftOut', data.companies_not_verified, { n: count(data.companies_not_verified) })) }}</p>
          <p v-if="data.withheld_companies > 0" class="line">{{ isolateFigures(tn('legal.compliance.invoice.withheld', data.withheld_companies, { n: count(data.withheld_companies) })) }}</p>
        </Tile>
      </template>
      <template #beside="{ grips }">
        <Tile :title="t('legal.compliance.invoice.fields')" :grips="grips">
          <ul class="fields">
            <li v-for="field in lackingFields" :key="field.id">
              <span class="fields__name">
                <router-link v-if="field.to" :to="field.to">{{ said(field, locale) }}</router-link><template v-else>{{ said(field, locale) }}</template>
                <small v-if="field.required !== null">{{ t('legal.compliance.invoice.required') }}: {{ t(`legal.compliance.invoice.isRequired.${required(field)}`) }}</small>
              </span>
              <span class="fields__n">
                <span v-if="field.blank > 0">{{ isolateFigures(t('legal.compliance.countOf', { what: t('legal.compliance.invoice.blank'), n: count(field.blank) })) }}</span>
                <span v-if="field.not_known > 0">{{ isolateFigures(t('legal.compliance.countOf', { what: t('legal.compliance.invoice.notKnown'), n: count(field.not_known) })) }}</span>
              </span>
              <span class="fields__bar" aria-hidden="true">
                <Stretch v-if="field.blank > 0" :hue="field.required ? 'coral' : 'amber'" :round="6" :style="{ inlineSize: `${(field.blank / most) * 100}%` }" />
                <Stretch v-if="field.not_known > 0" look="unknown" :round="6" :style="{ inlineSize: `${(field.not_known / most) * 100}%` }" />
              </span>
            </li>
          </ul>
          <HoldsLine :counted="false" :icon="data.checked > 0 ? 'done' : 'minus'" :hue="data.checked > 0 ? 'teal' : null" :word="data.checked > 0 ? isolateFigures(t('legal.compliance.countOf', { what: t('legal.compliance.invoice.blank'), n: count(0) })) : t('legal.compliance.invoice.detail')" :items="wholeFields.map((field) => ({ key: field.id, name: said(field, locale), to: field.to }))">
            <ul class="fields fields--calm">
              <li v-for="field in wholeFields" :key="field.id">
                <span class="fields__name"><router-link v-if="field.to" :to="field.to">{{ said(field, locale) }}</router-link><template v-else>{{ said(field, locale) }}</template></span>
                <span class="fields__n">{{ t('legal.compliance.invoice.required') }}: {{ t(`legal.compliance.invoice.isRequired.${required(field)}`) }}</span>
              </li>
            </ul>
          </HoldsLine>
          <NoteLine v-if="fields.some((row) => row.required === null)" class="foot" :notes="[t('legal.compliance.invoice.unknownRequired')]" />
        </Tile>
      </template>
    </Gripping>

    <slot />

    <Sheet v-if="data.invoices.total > 0 || data.mandates.length > 0">
      <SheetPart v-if="data.invoices.total > 0" :title="t('legal.compliance.invoice.short')" :note="[sameLack && `${t('legal.compliance.invoice.missing')}: ${sameLack}.`, sameCompany].filter(Boolean).join(' ') || null">
        <ul class="short" :class="{ 'short--alike': sameLack !== null }">
          <li v-for="row in short" :key="row.id">
            <bdi class="mono short__no">{{ row.number }}</bdi>
            <span class="quiet">{{ formatDate(row.date, locale) }}</span>
            <bdi v-if="sameCompany === null" class="quiet">{{ row.company?.name }}</bdi>
            <span v-if="sameLack === null" class="short__what">{{ lacking(row) }}</span>
          </li>
        </ul>
        <div v-if="data.invoices.data.length > FEW" class="more">
          <UiButton size="sm" variant="ghost" @click="every = !every">{{ every ? t('legal.compliance.showFewer') : t('legal.compliance.showAll', { n: count(data.invoices.data.length) }) }}</UiButton>
          <span v-if="data.invoices.total > data.invoices.data.length">{{ isolateFigures(t('legal.compliance.invoice.firstOf', { shown: count(data.invoices.data.length), n: count(data.invoices.total) })) }}</span>
        </div>
      </SheetPart>
      <SheetPart v-if="data.mandates.length > 0" :title="t('legal.compliance.invoice.mandates')">
        <ul class="mandates">
          <li v-for="one in data.mandates" :key="one.requirement_id">
            <router-link :to="requirementPlace(workspace, module.key, one.requirement_id, entity)" class="name">{{ said(one, locale, 'title') }}</router-link>
            <span class="quiet">{{ said(one.jurisdiction, locale, 'name') }}</span>
            <StatusChip :tone="toneOf(one.applicability)" :label="t(`legal.compliance.applies.${one.applicability}`)" />
            <span v-if="one.in_force_from" class="quiet">{{ t('legal.compliance.invoice.inForceFrom', { date: formatDate(one.in_force_from, locale) }) }}</span>
          </li>
        </ul>
      </SheetPart>
    </Sheet>
  </ResourceState>
  <slot v-if="answer.blocked.value" />
</template>

<style scoped>
.figure { margin: 0; font-size: var(--type-7); line-height: var(--leading-tight); font-weight: var(--weight-lead); color: var(--text); }
.line, .quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.share { display: flex; gap: var(--space-1); block-size: var(--space-7); margin-block: var(--space-4) var(--space-3); }
.share > * { flex: 1 1 0; block-size: 100%; min-inline-size: var(--space-2); }
.fields { display: grid; gap: var(--space-4); margin: 0 0 var(--space-3); padding: 0; list-style: none; }
.fields li { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-1) var(--space-4); align-items: baseline; }
.fields--calm { gap: var(--space-1); margin-block-start: var(--space-2); }
.fields__name { font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-name); color: var(--text); }
.fields--calm .fields__name { font-size: var(--type-1); }
.fields__name a, .name { color: inherit; text-decoration: none; }
.fields__name a:hover, .name:hover { text-decoration: underline; }
.fields__name small { margin-inline-start: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.fields__n { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-1); color: var(--text-2); }
.fields__bar { grid-column: 1 / -1; display: flex; gap: var(--space-1); block-size: var(--space-4); border-radius: var(--corner-mark); background: var(--up); }
.fields__bar > * { flex: none; block-size: 100%; }
.foot { margin-block-start: auto; }
.short { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 15rem), 1fr)); gap: var(--space-4) var(--space-5); margin: 0; padding: 0; list-style: none; }
.short:not(.short--alike) { grid-template-columns: repeat(auto-fill, minmax(min(100%, 24rem), 1fr)); }
.short li { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); }
.short__no { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.short__what { flex: 1 0 100%; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); }
.mandates { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.mandates li { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); }
.name { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.more { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); margin-block-start: var(--space-3); font-size: var(--type-1); color: var(--text-2); }
</style>
