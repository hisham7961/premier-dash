<script setup>
/*
 * What is left before one Odoo account can be synchronised: the one step to do next, with its reason and its button, and
 * what Odoo said this account's user may do. All the steps lie behind one line that says how many are done.
 *
 * The server decides the order, the state and the sentences, and this draws them. It never offers two
 * things to do, because the later one is refused until the earlier one is done.
 */
import { computed } from 'vue';
import FoldedPart from '../legal/FoldedPart.vue';
import UiButton from '../UiButton.vue';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** The answer of `GET /admin/odoo/{id}/setup`. */
    guide: { type: Object, required: true },
    account: { type: Object, required: true },
    /** Why the last test signed nobody in, as the server puts it, or null. */
    failure: { type: Object, default: null },
    busy: { type: Boolean, default: false },
    /** `next` is the one step to take, for the piece that leads; `rest` what lies behind it. Without it both stand together. */
    part: { type: String, default: null },
});
const shows = (part) => props.part === null || props.part === part;

const emit = defineEmits(['act']);

const { t, locale } = useI18n();

const steps = computed(() => {
    const said = new Map((props.guide.meta?.steps ?? []).map((step) => [step.key, step]));

    return (props.guide.data?.steps ?? []).map((step) => ({ ...step, title: said.get(step.key)?.title ?? step.key, says: said.get(step.key)?.reason ?? null }));
});

const next = computed(() => steps.value.find((step) => step.key === props.guide.data?.next) ?? null);
const check = computed(() => props.guide.meta?.check ?? {});
const said = (pair) => (locale.value === 'ar' ? pair.ar : pair.en);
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
    <component :is="part === 'rest' ? 'div' : 'section'" class="guide" :class="{ 'guide--part': part }" :aria-label="part === 'rest' ? null : t('admin.odoo.setup.title', { name: account.name })">
        <div v-if="failure && shows('next')" class="guide__failed" role="alert">
            <p class="guide__what">{{ said(failure.title) }}</p>
            <p>{{ said(failure.fix) }}</p>
            <!-- Where the next step below does not lead there already. -->
            <UiButton v-if="failure.category === 'protocol_not_there' && todo !== 'protocol'" size="sm" @click="emit('act', 'protocol')">{{ t('admin.odoo.setup.act.protocol') }}</UiButton>
        </div>

        <div v-if="next && shows('next')" class="guide__next">
            <p v-if="!part" class="guide__quiet">{{ t('admin.odoo.setup.nextStep') }}</p>
            <p class="guide__what">{{ next.title }}</p>
            <p v-if="next.says && !reading">{{ next.says }}</p>
      <!-- There is no act while what it waits for is being read, and it says what that is. -->
      <p v-if="part === 'next' && reading && check.says" role="status">{{ check.says }}</p>
            <UiButton v-if="act" variant="primary" :loading="busy" @click="emit('act', todo)">{{ act }}</UiButton>
        </div>
        <!-- One bead to a step: what is done is filled, the one that is next has a ring. -->
        <p v-if="part === 'next' && steps.length" class="beads"><span aria-hidden="true"><i v-for="step in steps" :key="step.key" :class="{ done: step.state === 'done', next: step.key === next?.key }" /></span>{{ t('admin.odoo.setup.progress', { done: guide.data.done, total: guide.data.total }) }}</p>
        <template v-if="shows('rest')">
        <p v-if="check.says && !(part === 'rest' && reading)" role="status">{{ check.says }}</p>
        <p v-if="guide.meta?.carried_over" class="guide__quiet">{{ guide.meta.carried_over }}</p>

        <dl v-if="rights.length" class="rights">
            <div v-for="group in rights" :key="group.key">
                <dt>{{ t(`admin.odoo.setup.rights.${group.key}`) }}</dt>
                <dd><bdi v-for="model in group.models" :key="model" dir="ltr">{{ model }}</bdi></dd>
            </div>
        </dl>

        <FoldedPart :label="t('admin.odoo.setup.everyStep')">
            <ol class="steps">
                <li v-for="step in steps" :key="step.key" :class="`steps__${step.state}`">
                    <span>{{ step.title }}</span>
                    <span class="steps__state">{{ guide.meta?.states?.[step.state] ?? step.state }}</span>
                </li>
            </ol>
        </FoldedPart>
        </template>
    </component>
</template>

<style scoped>
.guide { display: grid; gap: var(--space-4); padding: var(--space-4); background: var(--up); border-radius: var(--corner-inner); --control-ground: var(--tile); }
.guide--part { padding: 0; background: none; }
.guide--part .guide__what { font-size: var(--type-5); font-weight: var(--weight-lead); }
.beads { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); font-size: var(--type-1); }
.beads span { display: flex; align-items: center; gap: var(--space-1); }
.beads i { inline-size: 14px; block-size: 14px; border-radius: var(--corner-pill); box-shadow: inset 0 0 0 2px color-mix(in srgb, currentColor 60%, transparent); }
.beads .done { background: currentColor; box-shadow: none; }
.beads .next { inline-size: 26px; box-shadow: inset 0 0 0 3px currentColor; }
.guide p { margin: 0; max-width: 46rem; line-height: var(--leading-body); }
.guide__next, .guide__failed { display: grid; justify-items: start; gap: var(--space-2); }
.guide .guide__what { font-size: var(--type-3); font-weight: 500; line-height: var(--leading-head); }
.guide__failed .guide__what { color: var(--critical); }
.guide .guide__quiet { font-size: var(--type-1); color: var(--text-3); }
.rights { display: grid; gap: var(--space-3) var(--space-5); margin: 0; font-size: var(--type-1); }
@media (min-width: 1100px) { .rights { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
.rights dt { font-weight: 500; }
.rights dd { display: flex; flex-direction: column; margin: var(--space-1) 0 0; color: var(--text-3); }
.rights bdi { unicode-bidi: isolate; text-align: start; overflow-wrap: anywhere; }
.steps { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; counter-reset: step; }
.steps li { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; gap: var(--space-3); align-items: baseline; counter-increment: step; }
.steps li::before { content: counter(step); min-inline-size: 1.5em; color: var(--text-3); font-variant-numeric: tabular-nums; }
.steps__state { font-size: var(--type-1); color: var(--text-3); }
.steps__waiting .steps__state { color: var(--warning-text); }
</style>
