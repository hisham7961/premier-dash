<script setup>
/*
 * Targets.
 *
 * What was reached of the target that runs now leads, each capsule the target once, from the answer the home page has of it.
 * The targets themselves stand under it, each with the days it covers as a bar that is filled as far as today.
 *
 * A target's metric and period are what it *is* — the API refuses to change either, because
 * rewriting them would silently restate a card someone has been watching all month. The form
 * reflects that: editing offers the amount, the currency and the note, and nothing else.
 */
import { computed, onMounted, ref } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import FigureText from '../components/ui/FigureText.vue';
import MoneyText from '../components/MoneyText.vue';
import PageComing from '../components/layout/PageComing.vue';
import StateBlock from '../components/StateBlock.vue';
import Tile from '../components/layout/Tile.vue';
import TileGrid from '../components/layout/TileGrid.vue';
import UiButton from '../components/UiButton.vue';
import UiField from '../components/UiField.vue';
import UiInput from '../components/UiInput.vue';
import UiModal from '../components/UiModal.vue';
import UiSelect from '../components/UiSelect.vue';
import Units from '../components/marks/Units.vue';
import { analytics, targets as targetsApi } from '../api/endpoints.js';
import { useComing } from '../composables/useComing.js';
import { useResource } from '../composables/useResource.js';
import { useAuthStore } from '../stores/auth.js';
import { useFilterStore } from '../stores/filters.js';
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';
import { formatDate, formatNumber, toApiDate } from '../lib/format.js';
import { formatPercent, moneyDecimals } from '../lib/money.js';
import { isAvailable } from '../lib/metric.js';
import { ApiError } from '../api/client.js';

const auth = useAuthStore();
const ui = useUiStore();
const filters = useFilterStore();
const { t, tn, locale } = useI18n();

const { data, state, load, blocked } = useResource(() => targetsApi.index());
const rows = computed(() => data.value?.data ?? []);

const canManage = computed(() => auth.can('targets.manage'));

const open = ref(false);
const editing = ref(null);
const busy = ref(false);
const errors = ref({});

const form = ref({
    company_id: '',
    metric: 'net_invoiced_sales',
    period_type: 'month',
    period_start: toApiDate(new Date()),
    target_amount: '',
    currency_code: auth.reportingCurrency,
    note: '',
});

const companyOptions = computed(() => auth.companies.map((c) => ({ value: c.id, label: c.name })));
const metricOptions = computed(() =>
    ['confirmed_orders', 'net_invoiced_sales', 'gross_profit'].map((key) => ({
        value: key,
        label: t(`dashboard.${key}`, {}, key),
    })),
);
const periodOptions = computed(() =>
    ['month', 'quarter', 'year'].map((key) => ({ value: key, label: t(`targets.${key}`) })),
);
/*
 * The codes the server will accept, read from the answer rather than assembled here. The
 * store rule validates against the currencies table; a list built from the companies in
 * scope could offer a code that rule then refuses, which is a form that only fails once it
 * has been filled in. The old list is kept as the fallback for a server without the field.
 */
const currencyOptions = computed(() => {
    const served = data.value?.meta?.currencies ?? [];
    if (served.length) return served.map((code) => ({ value: code, label: code }));

    const codes = new Set([auth.reportingCurrency]);
    auth.companies.forEach((c) => c.currency_code && codes.add(c.currency_code));
    return [...codes].sort().map((code) => ({ value: code, label: code }));
});

/* How far the target that runs now is reached: the home page asks the same, and whoever has no home page has only the targets. */
const standing = useResource((signal) => analytics.dashboard({ ...filters.query, range: 'this_month', start: undefined, end: undefined }, signal));
const isComing = useComing(standing);
const running = computed(() => {
    const said = standing.data.value?.data?.target;

    return (said?.by_metric?.length ? said.by_metric : [said]).filter((one) => isAvailable(one?.percent)).map((one) => ({
        key: one.metric_key ?? 'target',
        name: (locale.value === 'ar' ? one.metric_label_ar : one.metric_label) || t('targets.target'),
        percent: one.percent.value, achieved: one.achieved, target: one.target, remaining: one.remaining,
        days: tn('targets.daysElapsed', one.period.days_total, { elapsed: number(one.period.days_elapsed), total: number(one.period.days_total) }),
        pace: isAvailable(one.pace) ? { by: `${formatPercent(String(one.pace.value).replace('-', ''), { locale: locale.value, decimals: 1 })}`, isBehind: Number(one.pace.value) < 0 } : null,
    }));
});
const number = (value) => formatNumber(value, { locale: locale.value, decimals: 0 });
const lead = computed(() => running.value[0] ?? null);

/** How far into its days a target is today, of a hundred. */
const today = toApiDate(new Date());
const stands = (on) => Date.parse(`${on}T00:00:00Z`);
const into = (row) => Math.round(Math.min(1, Math.max(0, (stands(today) - stands(row.period_start) + 86_400_000) / (stands(row.period_end) - stands(row.period_start) + 86_400_000))) * 100);
const whose = (row) => row.brand || row.salesperson_name || null;

function startCreate() {
    editing.value = null;
    errors.value = {};
    form.value = {
        company_id: auth.companies[0]?.id ?? '',
        metric: 'net_invoiced_sales',
        period_type: 'month',
        period_start: toApiDate(new Date()),
        target_amount: '',
        currency_code: auth.reportingCurrency,
        note: '',
    };
    open.value = true;
}

/** The amount as somebody would type it: the places the record keeps beyond the last figure that says something are left off. */
const plainAmount = (amount) => String(amount ?? '').replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '');

function startEdit(row) {
    editing.value = row;
    errors.value = {};
    form.value = { ...form.value, target_amount: plainAmount(row.target_amount), currency_code: row.currency_code, note: row.note ?? '' };
    open.value = true;
}

async function submit() {
    busy.value = true;
    errors.value = {};
    try {
        if (editing.value) {
            await targetsApi.update(editing.value.id, {
                target_amount: form.value.target_amount,
                currency_code: form.value.currency_code,
                note: form.value.note || null,
            });
        } else {
            await targetsApi.create({ ...form.value, note: form.value.note || null });
        }
        open.value = false;
        ui.toast(t('app.saved'), 'success');
        await load();
    } catch (cause) {
        if (cause instanceof ApiError && cause.isValidation) {
            errors.value = Object.fromEntries(
                Object.entries(cause.errors ?? {}).map(([key, messages]) => [key, messages[0]]),
            );
        } else if (cause instanceof ApiError) {
            errors.value = { target_amount: cause.message };
        }
    } finally {
        busy.value = false;
    }
}

/** The one that is about to be deleted: asked once, with what it is. */
const leaving = ref(null);
async function remove() {
    const row = leaving.value;
    busy.value = true;
    try {
        await targetsApi.remove(row.id);
        leaving.value = null;
        ui.toast(t('app.saved'), 'success');
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        busy.value = false;
    }
}

onMounted(() => {
    load();
    if (auth.pageOf('dashboard') !== null) standing.load();
});
</script>

<template>
    <PageBody>
        <PageHeader :title="t('targets.title')" />

        <PageComing v-if="state === 'loading' && !data" :state="state" :rows="[196, 120]" @retry="load" />
        <!-- Where the list does not come, a target can be set all the same. -->
        <StateBlock v-else-if="blocked" :state="state" page @retry="load"><UiButton v-if="canManage" variant="secondary" @click="startCreate">{{ t('targets.setTarget') }}</UiButton></StateBlock>
        <StateBlock v-else-if="!rows.length" state="empty" :title="t('targets.empty')" :retryable="false"><UiButton v-if="canManage" variant="primary" @click="startCreate">{{ t('targets.setTarget') }}</UiButton></StateBlock>

        <template v-else>
            <TileGrid v-if="lead">
                <Tile rank="lead" :wide="8" :title="lead.name" :period="lead.days">
                    <p class="reached big"><FigureText :value="lead.percent" kind="percent" /></p>
                    <Units class="reached__units" :percent="lead.percent" hue="violet" :label="`${lead.name}: ${lead.percent}%`" style="--units: 132px" />
                </Tile>
                <!-- Behind the even run it is at risk; ahead of it it is in order, and in order is no matter for the signal. -->
                <Tile :wide="4" :title="t('targets.pace')" :hue="lead.pace?.isBehind ? 'coral' : 'teal'">
                    <template v-if="lead.pace"><p class="side__pace big">{{ lead.pace.by }}</p><p class="side__says">{{ t(lead.pace.isBehind ? 'targets.paceBehind' : 'targets.paceAhead') }}</p></template>
                    <dl class="side__facts">
                        <div><dt>{{ t('targets.achieved') }}</dt><dd><FigureText :metric="lead.achieved" /></dd></div>
                        <div><dt>{{ t('targets.target') }}</dt><dd><FigureText :metric="lead.target" /></dd></div>
                    </dl>
                </Tile>
                <Tile v-for="one in running.slice(1)" :key="one.key" :wide="4" :title="one.name" :period="one.days">
                    <p class="other big"><FigureText :value="one.percent" kind="percent" /></p>
                    <Units :percent="one.percent" hue="violet" :label="`${one.name}: ${one.percent}%`" style="--units: 44px" />
                    <dl class="side__facts"><div><dt>{{ t('targets.achieved') }}</dt><dd><FigureText :metric="one.achieved" /></dd></div><div><dt>{{ t('targets.target') }}</dt><dd><FigureText :metric="one.target" /></dd></div></dl>
                </Tile>
            </TileGrid>
            <PageComing v-else-if="isComing" state="loading" form="lead" :rows="[319]" />

            <Tile :title="t('targets.title')" :period="number(rows.length)" :wide="12">
                <!-- The one act of the page stands at the head of what it adds to. -->
                <template v-if="canManage" #acts><UiButton variant="primary" size="sm" @click="startCreate">{{ t('targets.setTarget') }}</UiButton></template>
                <ul class="rows">
                    <li v-for="row in rows" :key="row.id" class="row">
                        <div class="row__is"><h3>{{ t(`dashboard.${row.metric}`, {}, row.metric) }}</h3><p><bdi>{{ row.company }}</bdi><bdi v-if="whose(row)">{{ whose(row) }}</bdi></p><p v-if="row.note" dir="auto">{{ row.note }}</p></div>
                        <div class="row__days">
                            <p><b>{{ t(`targets.${row.period_type}`) }}</b><bdi>{{ formatDate(row.period_start, locale) }} – {{ formatDate(row.period_end, locale) }}</bdi></p>
                            <span class="row__bar" aria-hidden="true"><i :style="{ inlineSize: `${into(row)}%` }" /></span>
                        </div>
                        <p class="row__amount big"><MoneyText :value="row.target_amount" :currency="row.currency_code" :decimals="moneyDecimals(row.currency_decimals)" /></p>
                        <div v-if="canManage" class="row__acts">
                            <UiButton size="sm" @click="startEdit(row)">{{ t('app.edit') }}</UiButton>
                            <UiButton size="sm" variant="danger-quiet" @click="leaving = row">{{ t('app.delete') }}</UiButton>
                        </div>
                    </li>
                </ul>
            </Tile>
        </template>

        <!-- What goes is named, and asked about once. -->
        <UiModal :open="leaving !== null" size="sm" :title="t('app.delete')" @close="leaving = null">
            <p v-if="leaving" class="leaving">
                <b>{{ t(`dashboard.${leaving.metric}`, {}, leaving.metric) }}</b>
                <span>{{ [leaving.company, whose(leaving), t(`targets.${leaving.period_type}`)].filter(Boolean).join(locale === 'ar' ? '، ' : ', ') }}</span>
                <MoneyText :value="leaving.target_amount" :currency="leaving.currency_code" :decimals="moneyDecimals(leaving.currency_decimals)" />
            </p>
            <template #footer>
                <UiButton variant="ghost" @click="leaving = null">{{ t('app.cancel') }}</UiButton>
                <UiButton variant="danger" :loading="busy" @click="remove">{{ t('app.delete') }}</UiButton>
            </template>
        </UiModal>

        <UiModal :open="open" :title="editing ? t('targets.editTarget') : t('targets.setTarget')" @close="open = false">
            <div class="form">
                <template v-if="!editing">
                    <UiField :label="t('orders.company')" :error="errors.company_id" required>
                        <UiSelect v-model="form.company_id" :options="companyOptions" />
                    </UiField>
                    <UiField :label="t('targets.metric')" :error="errors.metric" required>
                        <UiSelect v-model="form.metric" :options="metricOptions" />
                    </UiField>
                    <UiField :label="t('targets.period')" :error="errors.period_type" required>
                        <UiSelect v-model="form.period_type" :options="periodOptions" />
                    </UiField>
                    <UiField :label="t('filters.start')" :error="errors.period_start" required>
                        <UiInput v-model="form.period_start" type="date" />
                    </UiField>
                </template>

                <UiField :label="t('targets.amount')" :error="errors.target_amount" required>
                    <UiInput v-model="form.target_amount" inputmode="decimal" numeric />
                </UiField>
                <UiField :label="t('definitions.currency')" :error="errors.currency_code" required>
                    <UiSelect v-model="form.currency_code" :options="currencyOptions" />
                </UiField>
                <UiField class="is-wide" :label="t('admin.audit.context')" :error="errors.note">
                    <UiInput v-model="form.note" />
                </UiField>
            </div>

            <template #footer>
                <UiButton variant="ghost" @click="open = false">{{ t('app.cancel') }}</UiButton>
                <UiButton variant="primary" :loading="busy" @click="submit">{{ t('app.save') }}</UiButton>
            </template>
        </UiModal>
    </PageBody>
</template>

<style scoped>
.reached { margin: 0; font-size: clamp(40px, 5vw, 72px); line-height: var(--leading-tight); }
.reached__units { margin-block-start: var(--space-5); }
.side__pace { margin: 0; font-size: var(--type-6); line-height: var(--leading-tight); }
.side__says { margin: var(--space-1) 0 var(--space-5); font-size: var(--type-2); }
.side__facts { display: grid; gap: var(--space-2); margin: auto 0 0; font-size: var(--type-1); }
.side__facts > div { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-3); }
.side__facts dd { margin: 0; font-size: var(--type-3); }
.other { margin: 0 0 var(--space-3); font-size: var(--type-5); }
.rows { display: grid; gap: var(--space-1); margin: 0 calc(-1 * var(--space-3)); padding: 0; list-style: none; }
.row { display: grid; grid-template-columns: minmax(0, 4fr) minmax(0, 4fr) minmax(0, 3fr) auto; align-items: center; gap: var(--space-2) var(--space-5); padding: var(--space-3); border-radius: var(--corner-inner); }
.row:hover { background: var(--up); }
.row h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.row p { margin: 0; }
.row__is p { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-1); color: var(--text-2); }
.row__days p { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 var(--space-3); font-size: var(--type-1); color: var(--text-2); }
.row__days b { font-weight: var(--weight-name); color: var(--text); }
.row__bar { display: block; block-size: 10px; margin-block-start: var(--space-2); overflow: hidden; border-radius: var(--corner-pill); background: var(--rest); }
.row__bar i { display: block; block-size: 100%; border-radius: inherit; background: var(--text-3); }
.row__amount { font-size: var(--type-4); text-align: end; }
.row__acts { display: flex; gap: var(--space-1); }
.leaving { display: grid; gap: var(--space-1); margin: 0; font-size: var(--type-2); }
.leaving span { color: var(--text-2); }
.form { display: grid; gap: var(--space-3); }
/* Two short answers stand beside each other; the company and the note take the width. */
@media (min-width: 560px) { .form { grid-template-columns: repeat(2, minmax(0, 1fr)); } .form > .is-wide { grid-column: 1 / -1; } }
@media (max-width: 900px) { .row { grid-template-columns: minmax(0, 1fr) auto; } .row__days { grid-column: 1 / -1; grid-row: 2; } .row__acts { grid-column: 1 / -1; } }
</style>
