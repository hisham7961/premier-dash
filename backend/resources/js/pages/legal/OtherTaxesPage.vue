<script setup>
/*
 * The other tax types — V4 §10, inside the Legal & Compliance Center (§3).
 *
 * Withholding, payroll and customs. A separate screen from `/legal/tax-position` and not a tab of
 * it, because the two answer different kinds of question: the sales tax has a figure Odoo posted
 * to compare an estimate against, and these three have nothing of the kind.
 *
 * ## This screen's real subject is the refusal
 *
 * Two of the three taxes cannot be measured from this platform's records at all — the mirror holds
 * no employees, no payroll runs, no customs values and no tariff codes — and the server says so by
 * name rather than returning nought or omitting them. A tax absent from a screen reads as a tax
 * with nothing owed, so all three are drawn, and the two that cannot be measured are drawn with
 * the server's own sentence saying what is missing and that it is the base and not the law.
 *
 * Which means the layout cannot treat an unavailable figure as an edge case. The state table is
 * built to be read when every cell in it is a refusal, and the per-tax regions below it exist
 * mainly to carry sentences.
 *
 * ## Why the lead figure is an estimate, and how that is kept honest
 *
 * The tax position's lead is a measurement — net tax on record — and this screen has none to show.
 * Its lead is therefore the withholding estimate, which is an interpretation, so three things
 * travel with it and are not optional: the word *estimated* in its own label, the badge
 * `MoneyText` draws for an estimated metric, and the server's basis sentence printed underneath
 * rather than hidden in a tooltip. The basis is the one that matters: the base rests on supplier
 * country as a **proxy** for tax residence, which is not the legal test, and a figure that does
 * not say so invites being read as a determination.
 *
 * ## Two different silences
 *
 * "No approved rule states a rate for this tax" and "a rule is in force and its base is not
 * mirrored" are different answers, and a reader deciding whether to chase an accountant needs the
 * right one. So the rules in force are listed for every tax, measurable or not, and the state
 * column tells them apart in a word.
 */
import { computed, onMounted, ref, watch } from 'vue';
import LegalModuleNav from '../../components/LegalModuleNav.vue';
import MoneyText from '../../components/MoneyText.vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import StateBlock from '../../components/StateBlock.vue';
import UiCard from '../../components/UiCard.vue';
import { legal as api } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';
import { isAvailable, unavailableText } from '../../lib/metric.js';
import { formatNumber } from '../../lib/format.js';
import { filingPeriodFor, filingPeriodLabel, filingPeriods } from '../../lib/filingPeriods.js';
import { leadRow, taxRows, unmeasuredCount } from '../../lib/otherTaxes.js';
import { isolateFigures } from '../../components/figureText.js';

const { t, locale } = useI18n();

const entityId = ref(null);
const period = ref(null);

/*
 * The same menu the tax position offers, from the same module rather than a second copy of the
 * quarter arithmetic: the two screens are halves of one filing question, and a reader comparing
 * them across different windows is comparing nothing.
 */
const PERIODS = filingPeriods();

const chosenPeriod = computed(() => filingPeriodFor(PERIODS, period.value));

const entities = useResource((signal) => api.entities({}, signal));

const position = useResource((signal) => {
    const chosen = chosenPeriod.value;

    return api.otherTaxes(entityId.value, { from: chosen.from, to: chosen.to }, signal);
});

onMounted(async () => {
    await entities.load();

    const rows = entities.data.value?.data ?? [];

    if (rows.length > 0) {
        entityId.value = rows[0].id;
        period.value = PERIODS[0].key;
        await position.load();
    }
});

/*
 * Reloading on a change of entity or period is not a convenience. A withholding figure drawn for
 * the previous quarter, sitting under this quarter's heading, is the most confidently wrong thing
 * this screen could show. `useResource` aborts the older request, so the last choice answers.
 */
watch([entityId, period], () => {
    if (entityId.value !== null) position.load();
});

const entityRows = computed(() => entities.data.value?.data ?? []);
const payload = computed(() => position.data.value?.data ?? null);
const meta = computed(() => position.data.value?.meta ?? null);

const rows = computed(() => taxRows(payload.value));
const lead = computed(() => leadRow(rows.value));
const unmeasured = computed(() => unmeasuredCount(rows.value));

const countOf = (n) => formatNumber(n ?? 0, { locale: locale.value, decimals: 0 });

function periodLabel(row) {
    return filingPeriodLabel(row, t);
}

function taxName(tax) {
    return t(`legal.otherTax.tax.${tax}`);
}

/*
 * The sentence under a figure, taken from the server in the reader's language.
 *
 * The server sends its own reason for an unavailable figure and its own basis for an estimate, and
 * either is more specific than anything this file could compose — "no wage base to measure payroll
 * tax on" against a generic "not available" — so both are preferred over a local phrase.
 */
function reasonFor(metric) {
    if (!metric) return null;
    if (metric.state === 'unavailable') return unavailableText(metric, t, locale.value);
    if (metric.state === 'estimated') {
        return locale.value === 'ar' ? (metric.basis_ar ?? metric.basis) : metric.basis;
    }

    return null;
}

const leadBasis = computed(() => reasonFor(lead.value?.estimated ?? null));

/*
 * The one sentence per tax that is worth repeating under its own heading: why there is no figure,
 * or what an estimate rests on. Read off `base` rather than `estimated`, because where a base
 * cannot be derived the estimate carries the base's reason through and printing both says the same
 * thing twice.
 */
function taxSentence(row) {
    if (row.missing) return t('legal.otherTax.missing');

    return reasonFor(row.base) ?? reasonFor(row.estimated);
}

/** Where a base exists but no rate settles, the estimate's own refusal is the half worth saying. */
function rateSentence(row) {
    return row.state === 'base_only' ? reasonFor(row.estimated) : null;
}

function stateWord(row) {
    return t(`legal.otherTax.state.${row.state}`);
}

const excludedFor = (row) => row.excluded;

/*
 * The denominator sentence, composed as whole strings rather than fragments the template puts in
 * order: Arabic and English do not order it the same way, and a figure inside Arabic prose has to
 * be isolated or the bidirectional algorithm moves its sign to the far end of the line.
 */
const unmeasuredLine = computed(() => (unmeasured.value === 0
    ? null
    : isolateFigures(t('legal.otherTax.unmeasured', {
        n: countOf(unmeasured.value),
        total: countOf(rows.value.length),
    }))));

function excludedLine(excluded) {
    return isolateFigures(t('legal.otherTax.excludedGroups', { n: countOf(excluded.groups) }));
}

function rateText(rate) {
    return isolateFigures(`${formatNumber(rate, { locale: locale.value, decimals: 2 })}%`);
}

function noteIn(block) {
    if (!block) return null;

    return locale.value === 'ar' ? (block.note_ar ?? block.note) : block.note;
}

function reasonIn(block) {
    if (!block) return null;

    return locale.value === 'ar' ? (block.reasonAr ?? block.reason) : block.reason;
}
</script>

<template>
  <div>
    <PageHeader :title="t('legal.otherTax.title')" :subtitle="t('legal.otherTax.subtitle')" />

    <PageBody>
      <LegalModuleNav />

      <StateBlock
        v-if="entities.state.value !== 'ready'"
        :state="entities.state.value === 'idle' ? 'loading' : entities.state.value"
        :rows="3"
        @retry="entities.load()"
      />

      <StateBlock
        v-else-if="entityRows.length === 0"
        state="empty"
        :title="t('legal.otherTax.noEntity')"
        :body="t('legal.otherTax.noEntityBody')"
      />

      <template v-else>
        <!--
          Two choices and no more: the entity that files and the period it files for. Which
          companies are counted is the server's answer rather than the reader's option, so there is
          no company control here and the shared analytics range is deliberately not used.
        -->
        <UiCard>
          <div class="otax-choices">
            <label class="otax-choices__field">
              <span class="otax-choices__label">{{ t('legal.otherTax.entity') }}</span>
              <select v-model="entityId" class="otax-choices__select">
                <option v-for="row in entityRows" :key="row.id" :value="row.id">
                  {{ locale === 'ar' && row.name_ar ? row.name_ar : row.name }}
                </option>
              </select>
            </label>

            <label class="otax-choices__field">
              <span class="otax-choices__label">{{ t('legal.otherTax.period') }}</span>
              <select v-model="period" class="otax-choices__select">
                <option v-for="row in PERIODS" :key="row.key" :value="row.key">
                  {{ periodLabel(row) }}
                </option>
              </select>
            </label>
          </div>
        </UiCard>

        <StateBlock
          v-if="position.state.value !== 'ready'"
          :state="position.state.value === 'idle' ? 'loading' : position.state.value"
          :rows="4"
          @retry="position.load()"
        />

        <template v-else>
          <!--
            The lead. The one tax on this screen that can be estimated at all, set large and
            alone — and never without the word "estimated" in its label, the badge MoneyText draws
            for an estimate, and the server's basis printed below rather than hidden in a title
            attribute. Where even this is unavailable it reads as unavailable: the region does not
            disappear, because a hero that vanishes when there is nothing to show leaves a gap a
            reader fills with nought.
          -->
          <UiCard v-if="lead">
            <div class="otax-lead">
              <div class="otax-lead__figure">
                <p class="otax-lead__tax">{{ taxName(lead.tax) }}</p>
                <p class="otax-lead__label">{{ t('legal.otherTax.estimated') }}</p>
                <p
                  class="otax-lead__value"
                  :class="{ 'otax-lead__value--unknown': !isAvailable(lead.estimated) }"
                >
                  <MoneyText v-if="isAvailable(lead.estimated)" :metric="lead.estimated" />
                  <template v-else>{{ t('legal.otherTax.estimatedUnknown') }}</template>
                </p>
                <p v-if="leadBasis" class="otax-lead__reason">{{ leadBasis }}</p>
              </div>

              <div class="otax-lead__scope">
                <p class="otax-lead__period">{{ periodLabel(chosenPeriod) }}</p>
                <p v-if="unmeasuredLine" class="otax-lead__line figures">{{ unmeasuredLine }}</p>
                <p v-if="meta?.estimate_note" class="otax-lead__note">{{ meta.estimate_note }}</p>
              </div>
            </div>
          </UiCard>

          <!--
            Every tax, in one dense table rather than three identical cards. The state column is a
            word, not a colour: a printed export and a colour-blind reader have to get the same
            information, and on this screen most of those words are a refusal.
          -->
          <section class="otax-group" :aria-label="t('legal.otherTax.whereEachStands')">
            <h2 class="otax-group__heading">{{ t('legal.otherTax.whereEachStands') }}</h2>

            <table class="otax-table">
              <thead>
                <tr>
                  <th scope="col">{{ t('legal.otherTax.taxLabel') }}</th>
                  <th scope="col">{{ t('legal.otherTax.stateLabel') }}</th>
                  <th scope="col" class="otax-table__num">{{ t('legal.otherTax.base') }}</th>
                  <th scope="col" class="otax-table__num">{{ t('legal.otherTax.estimated') }}</th>
                  <th scope="col" class="otax-table__num">{{ t('legal.otherTax.rulesInForce') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in rows" :key="row.tax">
                  <th scope="row" class="otax-table__name">{{ taxName(row.tax) }}</th>
                  <td>
                    <span class="otax-state" :class="`otax-state--${row.state}`">
                      {{ stateWord(row) }}
                    </span>
                  </td>
                  <!--
                    MoneyText prints an unavailable figure's own reason rather than a zero, and
                    takes the figure's own scale rather than a global two decimals — which is what
                    keeps a dinar's three places and a dirham's two both right on one screen.
                  -->
                  <!--
                    `data-label` is not decoration: below 620px the header row is hidden and each
                    cell prints its own label from this attribute. A narrow layout that dropped the
                    headers would leave two bare money figures and a count with nothing saying
                    which is the base and which is the tax.
                  -->
                  <td class="otax-table__num" :data-label="t('legal.otherTax.base')">
                    <MoneyText :metric="row.base" />
                  </td>
                  <td class="otax-table__num" :data-label="t('legal.otherTax.estimated')">
                    <MoneyText :metric="row.estimated" />
                  </td>
                  <td class="otax-table__num figures" :data-label="t('legal.otherTax.rulesInForce')">
                    {{ isolateFigures(t('legal.otherTax.ruleCount', { n: countOf(row.rules.length) })) }}
                  </td>
                </tr>
              </tbody>
            </table>

            <p v-if="meta?.unmeasured_note" class="otax-group__note">{{ meta.unmeasured_note }}</p>
          </section>

          <!--
            One region per tax, carrying the sentences. This is where "we hold a rule and cannot
            measure its base" is told apart from "we hold no rule", which is the distinction the
            endpoint exists for.
          -->
          <section
            v-for="row in rows"
            :key="`detail-${row.tax}`"
            class="otax-group"
            :aria-label="taxName(row.tax)"
          >
            <h2 class="otax-group__heading">{{ taxName(row.tax) }}</h2>

            <dl class="otax-facts">
              <dt>{{ t('legal.otherTax.measuredOnLabel') }}</dt>
              <dd>{{ t(`legal.otherTax.measuredOn.${row.tax}`) }}</dd>
            </dl>

            <p v-if="taxSentence(row)" class="otax-group__why">{{ taxSentence(row) }}</p>
            <p v-if="rateSentence(row)" class="otax-group__why">{{ rateSentence(row) }}</p>

            <!--
              Excluded AND counted. Suppliers whose country is not recorded are left out of the
              base rather than assumed resident or foreign, and the count is published because a
              base over nine of fourteen suppliers that does not say so is a base that will be read
              as covering all fourteen. The amount carries the payload's own functional currency,
              and where those documents were in currencies that cannot be added together the count
              stands alone rather than being printed as nought.
            -->
            <div v-if="excludedFor(row)" class="otax-excluded">
              <p class="otax-excluded__head">
                <span class="otax-excluded__label">{{ t('legal.otherTax.excluded') }}</span>
                <span class="figures">{{ excludedLine(excludedFor(row)) }}</span>
                <MoneyText
                  v-if="excludedFor(row).amount !== null"
                  :value="excludedFor(row).amount"
                  :currency="excludedFor(row).currency"
                />
              </p>
              <p v-if="excludedFor(row).amount === null" class="otax-group__why">
                {{ t('legal.otherTax.excludedAmountUnknown') }}
              </p>
              <p v-if="reasonIn(excludedFor(row))" class="otax-group__why">
                {{ reasonIn(excludedFor(row)) }}
              </p>
            </div>

            <!--
              Which rules are in force for this tax, whether or not any figure could be derived.
              §33 asks an approved rule version's calculations to be reproducible, and a reader
              checking a period needs the version ids rather than only the rate.
            -->
            <p v-if="row.rules.length === 0 && !row.missing" class="otax-group__note">
              {{ t('legal.otherTax.noRules') }}
            </p>
            <table v-else-if="row.rules.length > 0" class="otax-table otax-table--rules">
              <thead>
                <tr>
                  <th scope="col">{{ t('legal.otherTax.ruleKey') }}</th>
                  <th scope="col" class="otax-table__num">{{ t('legal.otherTax.rate') }}</th>
                  <th scope="col" class="otax-table__num">{{ t('legal.otherTax.ruleVersion') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="rule in row.rules" :key="rule.rule_version_id">
                  <td><code class="otax-table__key">{{ rule.key }}</code></td>
                  <td class="otax-table__num">{{ rateText(rule.rate) }}</td>
                  <td class="otax-table__num">{{ countOf(rule.rule_version_id) }}</td>
                </tr>
              </tbody>
            </table>

            <p
              v-if="row.tax === 'withholding' && meta?.withholding_note"
              class="otax-group__note"
            >
              {{ meta.withholding_note }}
            </p>
          </section>

          <!--
            The sales tax is a different screen, not a tax this payload forgot. Said once, at the
            end, with the server's own sentence and a plain link — no arrow appended to it.
          -->
          <section
            v-if="payload?.sales_tax_is_elsewhere"
            class="otax-group"
            :aria-label="t('legal.otherTax.salesTax')"
          >
            <h2 class="otax-group__heading">{{ t('legal.otherTax.salesTax') }}</h2>
            <p class="otax-group__note">{{ noteIn(payload.sales_tax_is_elsewhere) }}</p>
            <router-link class="otax-link" :to="{ name: 'legal.taxPosition' }">
              {{ t('legal.otherTax.openSalesTax') }}
            </router-link>
          </section>
        </template>
      </template>
    </PageBody>
  </div>
</template>

<style scoped>
/*
 * Structure from a hairline and a change of surface; no shadow, because nothing on this screen
 * floats above the page. Logical properties throughout, so the one stylesheet serves an Arabic
 * right-to-left layout and an English left-to-right one without a mirrored copy.
 */
.otax-choices {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 14px;
}

@media (min-width: 640px) {
    .otax-choices {
        grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
        align-items: end;
    }
}

.otax-choices__field {
    display: grid;
    gap: 6px;
}

.otax-choices__label {
    color: var(--text-muted);
    font-size: 13px;
    font-weight: 600;
}

.otax-choices__select {
    width: 100%;
    padding: 9px 12px;
    border: 1px solid var(--border);
    border-radius: var(--radius-sm);
    background: var(--surface);
    color: var(--text);
    font: inherit;
}

.otax-lead {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 20px;
}

@media (min-width: 820px) {
    .otax-lead {
        grid-template-columns: minmax(0, 26rem) minmax(0, 1fr);
        align-items: start;
    }
}

.otax-lead__tax {
    font-size: 15px;
    font-weight: 600;
    color: var(--text);
    margin: 0;
}

.otax-lead__label {
    color: var(--text-muted);
    font-size: 13.5px;
    font-weight: 600;
    margin: 2px 0 4px;
}

.otax-lead__value {
    /*
     * The largest type on the page, and tabular so the digits do not shift width when the period
     * changes. Isolated because in Arabic a currency code or a minus sign placed by the bidi
     * algorithm at the wrong end of the string looks like a bug and reads as a different figure.
     */
    font-size: clamp(1.75rem, 4vw, 2.5rem);
    font-weight: 700;
    line-height: 1.15;
    margin: 0;
    color: var(--text);
    font-variant-numeric: tabular-nums;
    direction: ltr;
    unicode-bidi: isolate;
}

.otax-lead__value--unknown {
    color: var(--text-muted);
    font-size: clamp(1.5rem, 3.5vw, 2.25rem);
    direction: inherit;
}

.otax-lead__reason,
.otax-lead__note,
.otax-lead__line {
    color: var(--text-muted);
    font-size: 13px;
    line-height: 1.7;
    margin: 10px 0 0;
}

.otax-lead__scope {
    border-inline-start: 1px solid var(--border);
    padding-inline-start: 20px;
}

.otax-lead__period {
    font-size: 15px;
    font-weight: 600;
    color: var(--text);
    margin: 0;
}

.otax-group {
    margin-block-start: 28px;
}

.otax-group__heading {
    font-size: 15px;
    font-weight: 600;
    color: var(--text);
    margin: 0 0 8px;
}

.otax-group__note,
.otax-group__why {
    color: var(--text-muted);
    font-size: 13px;
    line-height: 1.7;
    margin: 10px 0 0;
}

.otax-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13.5px;
}

.otax-table th,
.otax-table td {
    padding: 8px 10px;
    border-block-end: 1px solid var(--border);
    text-align: start;
    vertical-align: baseline;
}

.otax-table thead th {
    color: var(--text-muted);
    font-weight: 600;
    white-space: nowrap;
}

.otax-table__name {
    font-weight: 600;
    color: var(--text);
}

/* Money aligns to the END of the line, so decimal points line up on the correct edge in both. */
.otax-table__num {
    text-align: end;
    font-variant-numeric: tabular-nums;
}

.otax-table--rules {
    margin-block-start: 12px;
}

.otax-table__key {
    font-family: var(--font-mono, ui-monospace, monospace);
    font-size: 12.5px;
}

/*
 * State is a word inside a bounded shape, never a colour on its own. The two that mean "this
 * platform cannot measure it" take the quiet treatment and the one that carries a figure takes the
 * stronger border — a difference of weight, not of hue.
 */
.otax-state {
    display: inline-block;
    font-size: 12.5px;
    font-weight: 600;
    padding: 2px 8px;
    border: 1px solid var(--border);
    border-radius: var(--radius-sm);
    color: var(--text-muted);
    white-space: nowrap;
}

.otax-state--estimated,
.otax-state--base_only {
    color: var(--text);
    border-color: var(--border-strong, var(--text-muted));
}

.otax-facts {
    display: grid;
    grid-template-columns: minmax(0, auto) minmax(0, 1fr);
    gap: 2px 14px;
    margin: 0;
    font-size: 13px;
}

.otax-facts dt {
    color: var(--text-muted);
}

.otax-facts dd {
    margin: 0;
    color: var(--text);
}

.otax-excluded {
    margin-block-start: 12px;
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    padding: 10px 12px;
}

.otax-excluded__head {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 10px;
    margin: 0;
    font-size: 13.5px;
    font-variant-numeric: tabular-nums;
}

.otax-excluded__label {
    font-weight: 600;
    color: var(--text);
}

.otax-link {
    display: inline-block;
    margin-block-start: 8px;
    font-size: 13.5px;
    font-weight: 600;
    color: var(--brand-ink, var(--text));
}

/*
 * A phone reads the state table as a stack of labelled rows rather than five squeezed columns: the
 * two figures that matter stay visible without opening anything, which is what a table becomes on
 * a handset-width viewport.
 */
@media (max-width: 620px) {
    .otax-table thead {
        display: none;
    }

    .otax-table tr {
        display: block;
        padding: 10px 0;
        border-block-end: 1px solid var(--border);
    }

    .otax-table th,
    .otax-table td {
        display: flex;
        justify-content: space-between;
        align-items: baseline;
        gap: 12px;
        padding: 2px 0;
        border: 0;
    }

    /* Each figure keeps the label the hidden header row was carrying. */
    .otax-table td[data-label]::before {
        content: attr(data-label);
        color: var(--text-muted);
        font-size: 12.5px;
        font-weight: 600;
    }

    .otax-table__name {
        font-size: 14px;
        padding-block-end: 4px;
    }

    .otax-table--rules td::before {
        content: none;
    }
}
</style>
