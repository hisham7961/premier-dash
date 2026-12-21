<script setup>
/*
 * The governance register — V4 §18, inside the Legal & Compliance Center (§3).
 *
 * Two kinds of fact on one screen, and the screen's whole job is to keep them apart:
 *
 *   **What a body decided.** A board resolved, a general meeting approved, a manager signed. That
 *   is this platform's record of a decision, and §18 says in capitals that it does not legally
 *   incorporate, authorize, transfer ownership or dissolve a company.
 *
 *   **What an authority did about it.** A registrar issued a certificate with a number on a date.
 *   That is a transcription of something that happened outside this platform, it lives in its own
 *   table, and it is the only thing here that lets the record say a company legally exists.
 *
 * ## The Arabic word that would collapse the distinction
 *
 * `recorded` must NOT be rendered «مسجَّل». That is precisely the word for *registered with an
 * authority*, so §18's separation would survive in English and vanish in the default locale, with
 * every test still green. The four state words are «مسوّدة», «مُدوَّن في هذه المنصة», «مسحوب» and
 * «مُستبدَل», and «مسجَّل لدى الجهة» is reserved for the proof. The hazard is not theoretical:
 * `lang/ar/legal.php` already uses «المُدخلات المسجَّلة» for locally recorded entries and «تسجيل»
 * for registering with an authority, so the two senses are fused in strings that have shipped.
 *
 * ## Three more sentences this screen will not say
 *
 * **"Not registered"** for an act with no proof row. There is no authority record held — which is
 * a fact about this platform's filing cabinet, not about the registry. The two read the same to a
 * reader and mean opposite things to an owner deciding whether to file.
 *
 * **"Not required"** for `requirement = 'unknown'`. Nobody has determined whether this needs
 * registering. An `unknown` printed as a negative is this platform inventing a legal conclusion,
 * which is the one thing §18 and the whole legal module exist not to do.
 *
 * **"In effect from"** over `operative_from`. M5d deliberately gave the act no `effective_from`
 * column, because a date under that heading is a claim about the world. `operative_from` is the
 * instrument's own term — how long the mandate runs — and labelling it as effect would rebuild
 * the forbidden column in the presentation layer, where no CHECK can object.
 */
import { computed, onMounted, ref, watch } from 'vue';
import LegalModuleNav from '../../components/LegalModuleNav.vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiCard from '../../components/UiCard.vue';
import UiSelect from '../../components/UiSelect.vue';
import { legal as api } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate } from '../../lib/format.js';

const { t, locale } = useI18n();

const entityId = ref(null);
const kindFilter = ref('');
const stateFilter = ref('');

const entities = useResource((signal) => api.entities({}, signal));
const kinds = useResource((signal) => api.governanceActKinds(signal));
const acts = useResource((signal) => api.governanceActs(entityId.value, {
    ...(kindFilter.value ? { kind: kindFilter.value } : {}),
    ...(stateFilter.value ? { record_state: stateFilter.value } : {}),
}, signal));
const standing = useResource((signal) => api.governanceStanding(entityId.value, signal));

onMounted(async () => {
    await Promise.all([entities.load(), kinds.load()]);

    const rows = entities.data.value?.data ?? [];

    if (rows.length > 0) {
        entityId.value = rows[0].id;
        await Promise.all([acts.load(), standing.load()]);
    }
});

watch([entityId, kindFilter, stateFilter], () => {
    if (entityId.value === null) return;
    acts.load();
    standing.load();
});

const entityRows = computed(() => entities.data.value?.data ?? []);
const actRows = computed(() => acts.data.value?.data ?? []);
const note = computed(() => (locale.value === 'ar' ? acts.data.value?.meta?.note_ar : acts.data.value?.meta?.note));
const existence = computed(() => standing.data.value?.data?.existence ?? null);
const lifecycle = computed(() => standing.data.value?.data?.lifecycle ?? {});

const kindOptions = computed(() => [
    { value: '', label: t('legal.governance.anyKind') },
    ...(kinds.data.value?.data ?? []).map((kind) => ({
        value: kind.key,
        label: t(`legal.governance.kind.${kind.key}`, {}, kind.key),
    })),
]);

const stateOptions = computed(() => [
    { value: '', label: t('legal.governance.anyState') },
    ...(kinds.data.value?.meta?.record_states ?? []).map((state) => ({
        value: state,
        label: t(`legal.governance.state.${state}`, {}, state),
    })),
]);

/*
 * The tone of a state chip.
 *
 * `recorded` is `info` and not `positive`, deliberately: a recorded act is a complete record of a
 * decision and not an accomplished legal fact, and green is what a reader reads as "done". The
 * proof's own chip below is where green belongs.
 */
const STATE_TONES = {
    drafted: 'neutral',
    recorded: 'info',
    withdrawn: 'warning',
    superseded: 'neutral',
};

/** What an act's proofs say, in one phrase, never as "registered" or "not registered". */
function proofSummary(act) {
    const proofs = act.registrations ?? [];

    if (proofs.length === 0) return t('legal.governance.noAuthorityRecord');

    const stand = proofs.filter((proof) => proof.standing);

    if (stand.length === 0) return t('legal.governance.noStandingProof');

    return t('legal.governance.registeredWithAuthority', { party: stand[0].external_party ?? '—' });
}

/**
 * The registration requirement, where `unknown` is never shown as a negative.
 *
 * `not_required` is an assertion that names its ground — the server refuses one without — so it
 * may be stated. `unknown` is the honest answer wherever practice differs enough that guessing
 * would be inventing law, and it reads as nobody having looked, which is what it is.
 */
function requirementText(requirement) {
    return t(`legal.governance.requirement.${requirement ?? 'unknown'}`, {}, requirement ?? '—');
}

function kindLabel(key) {
    return t(`legal.governance.kind.${key}`, {}, key);
}
</script>

<template>
    <PageHeader :title="t('legal.governance.title')" :subtitle="t('legal.governance.subtitle')" />

    <PageBody>
        <LegalModuleNav />

        <StateBlock v-if="entities.isLoading.value" state="loading" :rows="4" />

        <StateBlock
            v-else-if="entityRows.length === 0"
            state="empty"
            :body="t('legal.governance.noEntities')"
        />

        <template v-else>
            <UiCard :title="t('legal.governance.entity')">
                <div class="filters">
                    <UiSelect
                        v-model="entityId"
                        :label="t('legal.governance.entity')"
                        :options="entityRows.map((row) => ({ value: row.id, label: row.name }))"
                    />
                    <UiSelect v-model="kindFilter" :label="t('legal.governance.kindFilter')" :options="kindOptions" />
                    <UiSelect v-model="stateFilter" :label="t('legal.governance.stateFilter')" :options="stateOptions" />
                </div>
            </UiCard>

            <!-- What stands behind the company's existence, which is the question the register is
                 read to answer. Said before the owner tries a move and meets a refusal. -->
            <UiCard v-if="existence" :title="t('legal.governance.standing')">
                <p class="standing">
                    <StatusChip
                        :tone="existence.supported ? 'positive' : 'warning'"
                        :label="existence.supported
                            ? t('legal.governance.existenceSupported')
                            : t('legal.governance.existenceUnsupported')"
                    />
                </p>

                <ul v-if="existence.problems.length > 0" class="problems">
                    <li v-for="problem in existence.problems" :key="problem">
                        {{ t(`legal.governance.problem.${problem}`, {}, problem) }}
                    </li>
                </ul>

                <!-- Every move, so the owner sees which are open before choosing one. One per
                     row rather than inline: the reason a move is closed is a sentence, and a
                     sentence wrapped between two chips reads as belonging to the wrong one. -->
                <h4 class="moves__heading">{{ t('legal.governance.moves') }}</h4>
                <ul class="moves">
                    <li v-for="(readiness, status) in lifecycle" :key="status">
                        <StatusChip
                            :tone="readiness.ready ? 'positive' : 'neutral'"
                            :label="t(`legal.governance.entityStatus.${status}`, {}, status)"
                        />
                        <span class="moves__why">
                            {{ readiness.ready
                                ? t('legal.governance.moveReady')
                                : t(`legal.governance.problem.${readiness.problems[0]}`, {}, readiness.problems[0]) }}
                        </span>
                    </li>
                </ul>
            </UiCard>

            <UiCard :title="t('legal.governance.register')" :subtitle="note">
                <StateBlock v-if="acts.isLoading.value" state="loading" :rows="3" />
                <StateBlock
                    v-else-if="actRows.length === 0"
                    state="empty"
                    :body="t('legal.governance.noActs')"
                />

                <ul v-else class="acts">
                    <li v-for="act in actRows" :key="act.id" class="act">
                        <div class="act__head">
                            <StatusChip
                                :tone="STATE_TONES[act.record_state] ?? 'neutral'"
                                :label="t(`legal.governance.state.${act.record_state}`, {}, act.record_state)"
                            />
                            <span class="act__kind">{{ kindLabel(act.kind) }}</span>
                            <span v-if="act.masked" class="act__masked">{{ t('legal.governance.masked') }}</span>
                        </div>

                        <p class="act__title">
                            {{ act.masked ? t('legal.governance.titleWithheld') : (locale === 'ar' && act.title_ar ? act.title_ar : act.title) }}
                        </p>

                        <dl class="act__facts">
                            <div>
                                <dt>{{ t('legal.governance.decidedOn') }}</dt>
                                <dd>
                                    {{ act.decided_on_is_unknown
                                        ? t('legal.governance.decisionDateUnknown')
                                        : formatDate(act.decided_on, locale) }}
                                </dd>
                            </div>
                            <div v-if="act.decided_by_body">
                                <dt>{{ t('legal.governance.decidedBy') }}</dt>
                                <dd>{{ t(`legal.governance.body.${act.decided_by_body}`, {}, act.decided_by_body) }}</dd>
                            </div>
                            <!-- The instrument's own term, NOT when it took effect: see the note at
                                 the top of this file on the column M5d refused to carry. -->
                            <div v-if="act.operative_from || act.operative_to">
                                <dt>{{ t('legal.governance.instrumentTerm') }}</dt>
                                <dd>
                                    {{ formatDate(act.operative_from, locale) }}
                                    <template v-if="act.operative_to">– {{ formatDate(act.operative_to, locale) }}</template>
                                </dd>
                            </div>
                            <div>
                                <dt>{{ t('legal.governance.authorityRecord') }}</dt>
                                <dd>{{ proofSummary(act) }}</dd>
                            </div>
                            <div>
                                <dt>{{ t('legal.governance.registrationRequirement') }}</dt>
                                <dd>{{ requirementText(act.registrations?.[0]?.requirement ?? act.default_requirement) }}</dd>
                            </div>
                        </dl>
                    </li>
                </ul>
            </UiCard>
        </template>
    </PageBody>
</template>

<style scoped>
.filters {
    display: grid;
    gap: 10px;
    grid-template-columns: 1fr;
}
@media (min-width: 900px) {
    .filters { grid-template-columns: 2fr 1fr 1fr; }
}

.standing {
    margin: 0 0 8px;
}

.problems,
.moves,
.acts {
    margin: 0;
    padding: 0;
    list-style: none;
}

.problems li {
    color: var(--text-muted);
    font-size: 13px;
    padding-block: 2px;
}

.moves__heading {
    margin: 14px 0 8px;
    padding-block-start: 12px;
    border-block-start: 1px solid var(--border);
    font-size: 12.5px;
    font-weight: 600;
    color: var(--text-muted);
}
.moves {
    display: grid;
    gap: 7px;
}
.moves li {
    display: grid;
    grid-template-columns: 8.5rem 1fr;
    align-items: baseline;
    gap: 10px;
}
.moves__why {
    color: var(--text-muted);
    font-size: 12.5px;
}

.act {
    padding-block: 12px;
    border-block-start: 1px solid var(--border);
}
.act:first-child {
    border-block-start: 0;
}
.act__head {
    display: flex;
    align-items: baseline;
    gap: 8px;
}
.act__kind {
    font-weight: 600;
}
.act__masked {
    color: var(--text-muted);
    font-size: 12.5px;
}
.act__title {
    margin: 6px 0 8px;
}
.act__facts {
    display: grid;
    gap: 6px 18px;
    margin: 0;
    grid-template-columns: 1fr;
}
@media (min-width: 720px) {
    .act__facts { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
.act__facts dt {
    color: var(--text-muted);
    font-size: 12.5px;
}
.act__facts dd {
    margin: 0;
}
</style>
