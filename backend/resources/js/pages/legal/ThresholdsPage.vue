<script setup>
/*
 * Registration thresholds — V4 §10, inside the Legal & Compliance Center (§3).
 *
 * One question per row: here is a limit the law states, and here is what this business has done
 * against it. The screen's whole job is to keep those two apart in the reader's mind, because
 * they are two different kinds of fact and they are not even the same disclosure — an approved
 * limit is public legal knowledge and the figure beside it is this business's turnover.
 *
 * ## What this screen must never say
 *
 * **Registered. Must register. You are liable.** A figure over a limit means the figure is over
 * the limit, and nothing more: whether the business must register depends on its residency, its
 * activities and the exemptions that apply to it, which the obligation engine decides from
 * evidence this screen does not gather. The server sends that sentence and the screen prints it
 * rather than composing a shorter one.
 *
 * **When you will cross it.** §10 allows a forecast "only with appropriate assumptions and
 * coverage", and this platform has neither. A date it invented, printed beside a statutory limit,
 * is what a business would plan a registration around. The absence is stated rather than left for
 * a reader to notice.
 *
 * ## Why a row can be a limit and nothing else
 *
 * Three things have to agree before a comparison exists — which figure, which window, which unit
 * — and the server refuses rather than coerces each of them. So a row whose rule does not say
 * what it measures, or whose limit is in another currency, shows the limit and a sentence, and
 * **no bar**. A progress bar drawn at nought there would say the business is comfortably clear of
 * a limit nobody compared it against.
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
import { isolateFigures } from '../../components/figureText.js';

const { t, locale } = useI18n();

const entityId = ref(null);

const entities = useResource((signal) => api.entities({}, signal));
const position = useResource((signal) => api.thresholds(entityId.value, signal));

onMounted(async () => {
    await entities.load();

    const rows = entities.data.value?.data ?? [];

    if (rows.length > 0) {
        entityId.value = rows[0].id;
        await position.load();
    }
});

watch(entityId, () => {
    if (entityId.value !== null) position.load();
});

const entityRows = computed(() => entities.data.value?.data ?? []);
const payload = computed(() => position.data.value?.data ?? null);
const meta = computed(() => position.data.value?.meta ?? null);
const thresholds = computed(() => payload.value?.thresholds ?? []);

const countOf = (n) => formatNumber(n ?? 0, { locale: locale.value, decimals: 0 });

/*
 * The denominator, in whole sentences rather than fragments the template puts in order. Arabic
 * and English do not order this sentence the same way, and a figure inside Arabic prose has to be
 * isolated or the bidirectional algorithm moves its sign to the far end.
 */
const scopeLines = computed(() => {
    if (!payload.value) return [];

    const lines = [isolateFigures(t('legal.threshold.companiesCounted', {
        n: countOf(payload.value.companies_counted),
    }))];

    if (payload.value.companies_excluded_unverified > 0) {
        lines.push(isolateFigures(t('legal.threshold.companiesExcluded', {
            n: countOf(payload.value.companies_excluded_unverified),
        })));
    }

    return lines;
});

/** A figure's name in the reader's language, from the server's own catalogue. */
function figureName(key) {
    const declared = meta.value?.figures?.[key] ?? null;

    if (!declared) return key ?? '—';

    return locale.value === 'ar' ? declared.label_ar : declared.label;
}

function windowName(key) {
    return key ? t(`legal.threshold.window.${key}`) : '—';
}

function isOver(row) {
    return typeof row.headroom === 'string' && row.headroom.trim().startsWith('-');
}

function reasonFor(row) {
    return locale.value === 'ar' ? (row.reason_ar ?? row.reason) : row.reason;
}

/**
 * How far along a limit the figure is, as a percentage, where there is a comparison at all.
 *
 * Capped at 100 for the bar's width and **not** for the figure beside it: a business at 240% of a
 * limit is drawn at full width and reads 240%, because a bar that stops at the end tells a
 * reader they are at the limit when they are far past it.
 */
function progress(row) {
    if (row.crossed === null || !isAvailable(row.figure) || !row.amount) return null;

    const limit = Number(row.amount);
    const figure = Number(row.figure.value);

    if (!Number.isFinite(limit) || limit <= 0 || !Number.isFinite(figure)) return null;

    const share = (figure / limit) * 100;

    return { share, width: Math.max(0, Math.min(100, share)) };
}

function shareText(row) {
    const bar = progress(row);

    return bar === null
        ? null
        : isolateFigures(`${formatNumber(String(bar.share), { locale: locale.value, decimals: 1 })}%`);
}
</script>

<template>
  <div>
    <PageHeader :title="t('legal.threshold.title')" :subtitle="t('legal.threshold.subtitle')" />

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
        :title="t('legal.threshold.noEntity')"
        :body="t('legal.threshold.noEntityBody')"
      />

      <template v-else>
        <UiCard>
          <label class="threshold-choice">
            <span class="threshold-choice__label">{{ t('legal.threshold.entity') }}</span>
            <select v-model="entityId" class="threshold-choice__select">
              <option v-for="row in entityRows" :key="row.id" :value="row.id">
                {{ locale === 'ar' && row.name_ar ? row.name_ar : row.name }}
              </option>
            </select>
          </label>
        </UiCard>

        <StateBlock
          v-if="position.state.value !== 'ready'"
          :state="position.state.value === 'idle' ? 'loading' : position.state.value"
          :rows="3"
          @retry="position.load()"
        />

        <template v-else>
          <!--
            The two sentences this screen exists to keep true, printed above the rows rather than
            beneath them: a reader who stops after the first figure has still read them.
          -->
          <UiCard>
            <p v-if="meta?.crossing_note" class="threshold-note">{{ meta.crossing_note }}</p>
            <p v-if="meta?.no_forecast_note" class="threshold-note">{{ meta.no_forecast_note }}</p>
            <ul class="threshold-scope figures">
              <li v-for="line in scopeLines" :key="line">{{ line }}</li>
            </ul>
          </UiCard>

          <StateBlock
            v-if="thresholds.length === 0"
            state="empty"
            :title="t('legal.threshold.none')"
            :body="locale === 'ar' ? (payload?.problem_ar ?? payload?.problem) : payload?.problem"
          />

          <ul v-else class="threshold-list">
            <li v-for="row in thresholds" :key="row.rule_version_id" class="threshold-row">
              <div class="threshold-row__head">
                <div>
                  <p class="threshold-row__title">
                    {{ locale === 'ar' && row.title_ar ? row.title_ar : (row.title ?? row.rule_key) }}
                  </p>
                  <p class="threshold-row__rule">
                    <code>{{ row.rule_key }}</code>
                    <span>{{ isolateFigures(t('legal.threshold.version', { n: countOf(row.rule_version_id) })) }}</span>
                  </p>
                </div>

                <!--
                  State as a word plus a shape, never colour alone: someone colour-blind, or
                  reading a printed export, has to get the same information.
                -->
                <span
                  class="threshold-row__state"
                  :class="{ 'threshold-row__state--crossed': row.crossed === true }"
                >
                  {{ row.crossed === null
                    ? t('legal.threshold.state.unknown')
                    : (row.crossed ? t('legal.threshold.state.crossed') : t('legal.threshold.state.under')) }}
                </span>
              </div>

              <dl class="threshold-row__facts">
                <div>
                  <dt>{{ t('legal.threshold.limit') }}</dt>
                  <dd class="figures">
                    <MoneyText :value="row.amount" :currency="row.currency" :decimals="row.decimals" />
                  </dd>
                </div>
                <div>
                  <dt>{{ t('legal.threshold.measures') }}</dt>
                  <dd>{{ figureName(row.measures) }}</dd>
                </div>
                <div>
                  <dt>{{ t('legal.threshold.measuredOver') }}</dt>
                  <dd>{{ windowName(row.measured_over) }}</dd>
                </div>
                <div>
                  <dt>{{ t('legal.threshold.figure') }}</dt>
                  <dd class="figures">
                    <MoneyText v-if="isAvailable(row.figure)" :metric="row.figure" />
                    <!--
                      A dash where the row already carries the sentence below, and the sentence
                      itself where it does not: the server sends the same words in both places,
                      and printing them twice makes a refusal look like two separate problems.
                    -->
                    <template v-else-if="reasonFor(row)">—</template>
                    <template v-else>{{ unavailableText(row.figure, t, locale) }}</template>
                  </dd>
                </div>
                <div v-if="row.headroom !== null">
                  <!--
                    The label follows the sign. "Room left: −37,880" reads as a subtraction a
                    reader has to perform; "Over by: 37,880" is the sentence they were going to
                    say out loud anyway, and the figure keeps its own sign beside it.
                  -->
                  <dt>{{ isOver(row) ? t('legal.threshold.over') : t('legal.threshold.headroom') }}</dt>
                  <dd class="figures">
                    <MoneyText
                      :value="row.headroom"
                      :currency="row.currency"
                      :decimals="row.decimals"
                      signed
                    />
                  </dd>
                </div>
                <div v-if="row.window_from">
                  <dt>{{ t('legal.threshold.windowLabel') }}</dt>
                  <!--
                    One isolate around the whole range, not one per date. Isolating each figure
                    separately leaves the *order* of the two to the paragraph's direction, so a
                    window printed in Arabic read 2026 → 2025: the arrow pointed from the end of
                    the window to its start.
                  -->
                  <dd class="figures">
                    <span class="threshold-row__window">{{ row.window_from }} → {{ row.window_to }}</span>
                  </dd>
                </div>
              </dl>

              <!--
                No bar where there is no comparison. One drawn at nought would say the business is
                comfortably clear of a limit nobody compared it against.
              -->
              <div v-if="progress(row)" class="threshold-bar">
                <div class="threshold-bar__track">
                  <div
                    class="threshold-bar__fill"
                    :class="{ 'threshold-bar__fill--crossed': row.crossed }"
                    :style="{ width: `${progress(row).width}%` }"
                  />
                </div>
                <span class="threshold-bar__share figures">{{ shareText(row) }}</span>
              </div>

              <p v-if="reasonFor(row)" class="threshold-row__why">{{ reasonFor(row) }}</p>
              <p v-if="row.basis" class="threshold-row__why">{{ row.basis }}</p>
            </li>
          </ul>
        </template>
      </template>
    </PageBody>
  </div>
</template>

<style scoped>
/* Structure from a hairline and a change of surface; shadow only where something floats. */
.threshold-choice {
    display: grid;
    gap: 6px;
    max-width: 32rem;
}

.threshold-choice__label {
    color: var(--text-muted);
    font-size: 13px;
    font-weight: 600;
}

.threshold-choice__select {
    width: 100%;
    padding: 9px 12px;
    border: 1px solid var(--border);
    border-radius: var(--radius-sm);
    background: var(--surface);
    color: var(--text);
    font: inherit;
}

.threshold-note {
    color: var(--text-muted);
    font-size: 13px;
    line-height: 1.7;
    margin: 0 0 10px;
}

.threshold-scope {
    margin: 0;
    padding-inline-start: 18px;
    color: var(--text-muted);
    font-size: 13px;
    line-height: 1.9;
}

.threshold-list {
    list-style: none;
    margin: 20px 0 0;
    padding: 0;
    display: grid;
    gap: 12px;
}

.threshold-row {
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    padding: 16px;
    background: var(--surface);
}

.threshold-row__head {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    align-items: flex-start;
    justify-content: space-between;
}

.threshold-row__title {
    margin: 0;
    font-size: 15px;
    font-weight: 600;
    color: var(--text);
}

.threshold-row__rule {
    margin: 2px 0 0;
    display: flex;
    gap: 10px;
    align-items: baseline;
    color: var(--text-muted);
    font-size: 12.5px;
}

.threshold-row__state {
    font-size: 12.5px;
    font-weight: 600;
    padding: 2px 10px;
    border: 1px solid var(--border);
    border-radius: var(--radius-sm);
    color: var(--text-muted);
    white-space: nowrap;
}

.threshold-row__state--crossed {
    color: var(--text);
    border-color: var(--text-muted);
}

.threshold-row__facts {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr));
    gap: 12px 20px;
    margin: 14px 0 0;
}

.threshold-row__facts dt {
    color: var(--text-muted);
    font-size: 12.5px;
    margin-block-end: 2px;
}

.threshold-row__facts dd {
    margin: 0;
    color: var(--text);
    font-size: 14px;
    font-variant-numeric: tabular-nums;
}

/*
 * A date range is one left-to-right run: the dates are figures and the arrow between them means
 * "to", which is a direction and not a word.
 */
.threshold-row__window {
    /*
     * The isolate goes on the run and not on the cell: `direction: ltr` on the cell would move
     * its own alignment to the left in an Arabic layout, so the one left-to-right thing in the
     * row would be the only thing not lined up with it.
     */
    display: inline-block;
    direction: ltr;
    unicode-bidi: isolate;
}

.threshold-bar {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-block-start: 14px;
}

.threshold-bar__track {
    flex: 1;
    height: 6px;
    border-radius: 999px;
    background: var(--border);
    overflow: hidden;
}

.threshold-bar__fill {
    height: 100%;
    background: var(--text-muted);
}

/*
 * Past the limit the fill fills, and the percentage beside it is not capped: a bar that stops at
 * the end tells a reader they are at the limit when they are far past it.
 */
.threshold-bar__fill--crossed {
    background: var(--text);
}

.threshold-bar__share {
    font-size: 12.5px;
    color: var(--text-muted);
    font-variant-numeric: tabular-nums;
    min-width: 4rem;
    text-align: end;
}

.threshold-row__why {
    margin: 12px 0 0;
    color: var(--text-muted);
    font-size: 13px;
    line-height: 1.7;
}
</style>
