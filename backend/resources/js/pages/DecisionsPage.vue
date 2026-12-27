<script setup>
/*
 * The decision workspace — V3 §39.
 *
 * What is stored here is a finding's identity and the owner's own words about it: the detector
 * that found it, what it was about, which period, which companies, and a note. No figures. That
 * is deliberate, and the API's note says it plainly: "A saved finding keeps its identity and not
 * its figures." Opening the Insights Centre measures the period again, so nothing on this screen
 * can be a stale copy of a number — because there is no number on this screen to go stale.
 *
 * Two lists, not one. A follow-up has a date and is work the owner gave themselves; a saved
 * finding is a bookmark. Mixing them would make the dated ones invisible among the undated.
 * Dismissals are not here at all — they live on the Insights Centre, behind "show dismissed",
 * next to the findings they hide.
 */
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import StateBlock from '../components/StateBlock.vue';
import StatusChip from '../components/StatusChip.vue';
import UiButton from '../components/UiButton.vue';
import UiCard from '../components/UiCard.vue';
import { decisions as api } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';
import { formatDate, formatDateTime } from '../lib/format.js';

const { t, locale } = useI18n();
const router = useRouter();
const ui = useUiStore();

const list = useResource((signal) => api.list({}, signal));

const rows = computed(() => list.data.value?.data ?? []);
const meta = computed(() => list.data.value?.meta ?? null);

const followUps = computed(() => rows.value.filter((row) => row.state === 'follow_up'));
const saved = computed(() => rows.value.filter((row) => row.state === 'saved'));

const removing = ref(null);

/* Today, in the reader's own timezone, for deciding whether a due date has passed. */
const today = new Date().toISOString().slice(0, 10);
const isOverdue = (row) => Boolean(row.follow_up_on) && row.follow_up_on < today;

const kindName = (kind) => t(`insights.kind.${kind}`, {}, kind);

/**
 * What the saved finding is about, as a name.
 *
 * A decision is filed against an identity, and for several kinds that identity is a record's id:
 * "Excess stock / 56" names nothing a reader can recognise. The server resolves the ones it can,
 * within the companies the reader still holds, and sends the name beside the id. Where it could
 * not — the record has gone, or the subject was never a record, or the reader no longer holds
 * its company — the line is dropped rather than printed as a bare number.
 */
const subjectOf = (row) => row.subject_name ?? (/^\d+$/.test(String(row.subject ?? '')) ? null : row.subject);

/*
 * Back to the finding. The Insights Centre measures the period again when it opens, so the
 * stored period goes in the query: a decision taken about October is reopened against October
 * and not against whatever the filter happens to say.
 */
function reopen(row) {
    router.push({
        path: '/insights',
        query: { range: 'custom', start: row.period?.start, end: row.period?.end },
    });
}

async function forget(row) {
    removing.value = row.id;
    try {
        await api.undo(row.id);
        ui.toast(t('decisions.removed'), 'info');
        await list.load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        removing.value = null;
    }
}

onMounted(list.load);
</script>

<template>
    <PageBody>
        <PageHeader :title="t('decisions.title')" :subtitle="t('decisions.subtitle')" />

        <StateBlock v-if="list.state.value !== 'ready'" :state="list.state.value" :rows="4" @retry="list.load()" />

        <template v-else>
            <StateBlock
                v-if="!rows.length"
                state="empty"
                :title="t('decisions.emptyTitle')"
                :body="t('decisions.emptyBody')"
            />

            <template v-else>
                <!-- Follow-ups first, soonest first: they are the ones with a date on them. -->
                <section v-if="followUps.length" class="group">
                    <h2 class="group__head">
                        {{ t('decisions.followUp') }}
                        <span class="group__count" dir="ltr">{{ followUps.length }}</span>
                    </h2>

                    <ol class="cards">
                        <li v-for="row in followUps" :key="row.id">
                            <UiCard padded>
                                <div class="card__top">
                                    <StatusChip
                                        v-if="row.follow_up_on"
                                        :tone="isOverdue(row) ? 'danger' : 'info'"
                                        :label="isOverdue(row)
                                            ? t('decisions.overdue', { on: formatDate(row.follow_up_on, locale) })
                                            : t('decisions.due', { on: formatDate(row.follow_up_on, locale) })"
                                    />
                                    <StatusChip v-else tone="neutral" :label="t('decisions.noDate')" />
                                    <h3 class="card__kind">{{ kindName(row.kind) }}</h3>
                                </div>

                                <p v-if="subjectOf(row)" class="card__subject" dir="auto">{{ subjectOf(row) }}</p>

                                <p class="card__period">
                                    {{ formatDate(row.period?.start, locale) }} – {{ formatDate(row.period?.end, locale) }}
                                </p>

                                <p v-if="row.note" class="card__note" dir="auto">{{ row.note }}</p>

                                <div class="card__actions">
                                    <UiButton variant="ghost" size="sm" @click="reopen(row)">
                                        {{ t('decisions.reopen') }}
                                    </UiButton>
                                    <UiButton variant="ghost" size="sm" :loading="removing === row.id" @click="forget(row)">
                                        {{ t('decisions.forget') }}
                                    </UiButton>
                                    <span class="card__decided">{{ formatDateTime(row.decided_at, locale) }}</span>
                                </div>
                            </UiCard>
                        </li>
                    </ol>
                </section>

                <section v-if="saved.length" class="group">
                    <h2 class="group__head">
                        {{ t('decisions.saved') }}
                        <span class="group__count" dir="ltr">{{ saved.length }}</span>
                    </h2>

                    <ol class="cards">
                        <li v-for="row in saved" :key="row.id">
                            <UiCard padded>
                                <div class="card__top">
                                    <h3 class="card__kind">{{ kindName(row.kind) }}</h3>
                                </div>

                                <p v-if="subjectOf(row)" class="card__subject" dir="auto">{{ subjectOf(row) }}</p>

                                <p class="card__period">
                                    {{ formatDate(row.period?.start, locale) }} – {{ formatDate(row.period?.end, locale) }}
                                </p>

                                <p v-if="row.note" class="card__note" dir="auto">{{ row.note }}</p>

                                <div class="card__actions">
                                    <UiButton variant="ghost" size="sm" @click="reopen(row)">
                                        {{ t('decisions.reopen') }}
                                    </UiButton>
                                    <UiButton variant="ghost" size="sm" :loading="removing === row.id" @click="forget(row)">
                                        {{ t('decisions.forget') }}
                                    </UiButton>
                                    <span class="card__decided">{{ formatDateTime(row.decided_at, locale) }}</span>
                                </div>
                            </UiCard>
                        </li>
                    </ol>
                </section>
            </template>

            <!-- Why there are no figures here. Printed once, at the bottom. -->
            <UiCard v-if="meta?.note" padded class="footnotes">
                <p dir="auto">{{ locale === 'ar' ? (meta.note_ar ?? meta.note) : meta.note }}</p>
            </UiCard>
        </template>
    </PageBody>
</template>

<style scoped>
.group { margin-block-start: var(--space-4); }
.group__head {
    display: flex;
    align-items: baseline;
    gap: var(--space-2);
    margin: 0 0 var(--space-2);
    font-size: var(--type-2);
    font-weight: 500;
}
.group__count {
    color: var(--text-muted);
    font-variant-numeric: tabular-nums;
    font-weight: 500;
}

.cards { list-style: none; margin: 0; padding: 0; display: grid; gap: var(--space-2); }

.card__top { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2); }
.card__kind { margin: 0; font-size: var(--type-2); font-weight: 500; }
.card__subject { margin-block: var(--space-2) 0; }
.card__period {
    margin-block: var(--space-1) 0;
    color: var(--text-muted);
    font-size: var(--type-1);
    font-variant-numeric: tabular-nums;
}
.card__note {
    margin-block: var(--space-2) 0;
    padding-inline-start: var(--space-3);
    border-inline-start: 2px solid var(--border-strong);
    color: var(--text-muted);
    line-height: var(--leading-body);
}
.card__actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-2) var(--space-2);
    margin-block-start: var(--space-2);
}
.card__decided { color: var(--text-subtle); font-size: var(--type-0); margin-inline-start: auto; }

.footnotes { margin-block-start: var(--space-4); }
.footnotes p { margin: 0; color: var(--text-muted); font-size: var(--type-1); }
</style>
