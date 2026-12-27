<script setup>
/*
 * What is left before one Odoo account can be synchronised: every step with its state, the one to do
 * next with its reason, and what Odoo said this account's user may do.
 *
 * The server decides the order, the state and the sentences, and this draws them. It never offers two
 * things to do, because the later one is refused until the earlier one is done.
 */
import { computed } from 'vue';
import UiCard from '../UiCard.vue';
import UiButton from '../UiButton.vue';
import StatusChip from '../StatusChip.vue';
import AlertBanner from '../AlertBanner.vue';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** The answer of `GET /admin/odoo/{id}/setup`. */
    guide: { type: Object, required: true },
    account: { type: Object, required: true },
    /** Why the last test signed nobody in, as the server puts it, or null. */
    failure: { type: Object, default: null },
    busy: { type: Boolean, default: false },
});

const emit = defineEmits(['act']);

const { t, locale } = useI18n();

const TONES = { done: 'positive', waiting: 'warning', blocked: 'neutral' };

const steps = computed(() => {
    const said = new Map((props.guide.meta?.steps ?? []).map((step) => [step.key, step]));

    return (props.guide.data?.steps ?? []).map((step) => ({ ...step, title: said.get(step.key)?.title ?? step.key, says: said.get(step.key)?.reason ?? null }));
});

const next = computed(() => steps.value.find((step) => step.key === props.guide.data?.next) ?? null);
const check = computed(() => props.guide.meta?.check ?? {});
const reading = computed(() => check.value.state === 'reading');

/** What Odoo said about the user of this account, each list only where it has something in it. */
const rights = computed(() => ['may_change', 'may_not_read', 'unanswered']
    .map((key) => ({ key, models: check.value[key] ?? [] }))
    .filter((group) => group.models.length > 0));

/** What the button of the next step leads to. A key that is there and lacks its login is not installed again. */
const ELSEWHERE = {
    this_odoo_signs_in_with_a_login: 'protocol',
    somebody_opened_this_address_inside_the_network: 'inside',
    this_address_inside_the_network_is_not_open_yet: 'inside',
};
const todo = computed(() => ELSEWHERE[next.value?.reason] ?? next.value?.key);

/** What it says. None while what it waits for is being read. */
const act = computed(() => {
    switch (todo.value) {
        case 'inside': return t('admin.odoo.setup.act.inside');
        case 'host_authorized': return t('admin.odoo.setup.act.authorise');
        case 'host_approved': return t('admin.odoo.approval.approve');
        case 'credential': return t('admin.odoo.installKey');
        case 'protocol': return t('admin.odoo.setup.act.login');
        case 'database_name': return t('admin.odoo.setup.act.database');
        case 'companies_selected': return t('admin.odoo.setup.act.companies');
        case 'activated': return t(props.account.provider === 'mock' ? 'admin.odoo.setup.act.goLive' : 'admin.odoo.setup.act.switchOn');
        case 'synchronised': return t('admin.odoo.setup.act.synchronise');
        case undefined: return null;
        default: return reading.value ? null : t('admin.odoo.testConnection');
    }
});
</script>

<template>
    <UiCard
        :title="t('admin.odoo.setup.title', { name: account.name })"
        :subtitle="t('admin.odoo.setup.progress', { done: guide.data.done, total: guide.data.total })"
    >
        <AlertBanner
            v-if="failure"
            tone="danger"
            :title="locale === 'ar' ? failure.title.ar : failure.title.en"
            :body="locale === 'ar' ? failure.fix.ar : failure.fix.en"
        >
            <!-- Where the next step below does not lead there already. -->
            <template v-if="failure.category === 'protocol_not_there' && todo !== 'protocol'" #actions>
                <UiButton size="sm" @click="emit('act', 'protocol')">{{ t('admin.odoo.setup.act.protocol') }}</UiButton>
            </template>
        </AlertBanner>
        <AlertBanner v-if="guide.meta?.carried_over" tone="info" :body="guide.meta.carried_over" />
        <AlertBanner v-if="check.says" :tone="reading ? 'info' : 'warning'" :body="check.says" />

        <div v-if="next" class="next">
            <div>
                <p class="next__title">{{ next.title }}</p>
                <p v-if="next.says && !reading" class="next__why">{{ next.says }}</p>
            </div>
            <UiButton v-if="act" variant="primary" size="sm" :loading="busy" @click="emit('act', todo)">{{ act }}</UiButton>
        </div>

        <dl v-if="rights.length" class="rights">
            <div v-for="group in rights" :key="group.key">
                <dt>{{ t(`admin.odoo.setup.rights.${group.key}`) }}</dt>
                <dd><bdi v-for="model in group.models" :key="model" dir="ltr">{{ model }}</bdi></dd>
            </div>
        </dl>

        <ol class="steps">
            <li v-for="step in steps" :key="step.key">
                <span>{{ step.title }}</span>
                <StatusChip :tone="TONES[step.state] ?? 'neutral'" :label="guide.meta?.states?.[step.state] ?? step.state" />
            </li>
        </ol>
    </UiCard>
</template>

<style scoped>
.next {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: var(--space-3) var(--space-5);
    flex-wrap: wrap;
    padding-block-end: var(--space-4);
}
.next > div { flex: 1 1 320px; }
.next__title { margin: 0; font-weight: 500; }
.next__why { margin: var(--space-1) 0 0; color: var(--text-muted); max-inline-size: 72ch; }
.rights {
    display: grid;
    gap: var(--space-2) var(--space-5);
    margin: 0 0 var(--space-3);
}
@media (min-width: 900px) {
    .rights { grid-template-columns: repeat(3, 1fr); }
}
.rights dt { font-weight: 500; font-size: var(--type-1); }
.rights dd { display: flex; flex-direction: column; margin: var(--space-1) 0 0; font-size: var(--type-1); color: var(--text-muted); }
.rights bdi { unicode-bidi: isolate; text-align: start; }
.steps {
    display: grid;
    gap: 0 var(--space-6);
    margin: 0;
    padding: 0;
    list-style: none;
    counter-reset: step;
    border-block-start: 1px solid var(--border);
}
@media (min-width: 900px) {
    .steps { grid-template-columns: 1fr 1fr; }
}
.steps li {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-3);
    padding-block: var(--space-2);
    border-block-end: 1px solid var(--border);
    counter-increment: step;
}
.steps li > span:first-child::before {
    content: counter(step) '. ';
    color: var(--text-muted);
    font-variant-numeric: tabular-nums;
}
</style>
