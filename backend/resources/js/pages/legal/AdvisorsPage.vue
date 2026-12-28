<script setup>
/*
 * People from outside the business who work for it: who waits for what, what each is engaged for,
 * and inviting another.
 *
 * An adviser is one person, whichever of the entities they are engaged for, so this list is not the
 * chosen entity's. An entity this reader cannot open is not named in it.
 */
import { computed, ref } from 'vue';
import AdvisorTabs from '../../components/legal/advisors/AdvisorTabs.vue';
import DataTable from '../../components/DataTable.vue';
import FactList from '../../components/legal/FactList.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import LinkOnce from '../../components/legal/LinkOnce.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { counted } from '../../lib/legalRisk.js';
import { ENGAGEMENT_TONES, INVITATION_TONES } from '../../lib/advice.js';
import { formatDate, formatDateTime } from '../../lib/format.js';
import { isolateFigures } from '../../components/figureText.js';
import { legalAdvisers as api } from '../../api/endpoints.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useDialog } from '../../composables/useDialog.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();

const list = useCompanyResource((signal) => api.all(signal));
const people = computed(() => list.data.value?.data ?? []);
const meta = computed(() => list.data.value?.meta ?? null);
const name = (row) => inLocale(row, 'name', locale.value);

/** An engagement that stands or is about to. What is over is on the adviser's own page. */
const current = ({ engagements }) => engagements.filter(({ state }) => ['standing', 'not_begun'].includes(state));
const engagements = computed(() => people.value.flatMap(current));
const sum = (what) => engagements.value.reduce((all, { waiting }) => all + waiting[what], 0);
const askedOfUs = computed(() => sum('requests'));
const facts = computed(() => [
    { key: 'reviews', label: t('legal.adviser.lead.reviews'), value: tn('legal.adviser.questions', sum('reviews')), sentence: true },
    { key: 'engaged', label: t('legal.adviser.lead.engaged'), value: tn('legal.adviser.engagements', engagements.value.filter(({ state }) => state === 'standing').length), sentence: true },
]);

const columns = computed(() => [
    { key: 'who', label: t('legal.adviser.who'), primary: true, prose: true },
    { key: 'engaged', label: t('legal.adviser.engagedFor'), prose: true },
    { key: 'waiting', label: t('legal.adviser.waiting'), prose: true },
    { key: 'account', label: t('legal.adviser.account') },
]);
const open = (row) => ({ name: 'legal.advisor', params: { advisor: row.id } });
const toEngagement = (one) => ({ name: 'legal.engagement', params: { entity: one.entity.id, engagement: one.id } });

const waits = (row) => {
    const those = current(row);
    const reviews = those.reduce((all, { waiting }) => all + waiting.reviews, 0);
    const requests = those.reduce((all, { waiting }) => all + waiting.requests, 0);

    return [
        requests > 0 && { text: tn('legal.adviser.waitsForUs', requests), ours: true },
        reviews > 0 && { text: tn('legal.adviser.waitsForThem', reviews), ours: false },
    ].filter(Boolean);
};
/** An account in use says nothing about itself. */
const account = (row) => {
    if (!row.active) return { label: t('legal.adviser.blocked'), tone: 'warning' };
    if (row.invitation === null || row.invitation.state === 'accepted') return null;

    return { label: inLocale(row.invitation.state_label, 'name', locale.value), tone: INVITATION_TONES[row.invitation.state] };
};

/* ── Inviting ──────────────────────────────────────────────────────────────────────────── */

const invited = ref(null);
const dialog = useDialog((answer) => {
    invited.value = answer;
    list.load();
});

const invite = () => ({
    title: t('legal.adviser.invite.title'),
    body: t('legal.adviser.invite.body', { days: tn('legal.adviser.days', meta.value.invitation_days) }),
    action: t('legal.adviser.invite.act'),
    said: t('legal.adviser.invite.made'),
    fields: [
        { key: 'name', type: 'text', label: t('legal.adviser.invite.name'), required: true },
        { key: 'role', type: 'choice', label: t('legal.adviser.invite.role'), options: meta.value.choices.roles.map((row) => ({ value: row.key, label: name(row) })), required: true },
        { key: 'sign_in', as: 'username', type: 'text', label: t('legal.adviser.invite.signIn'), hint: t('legal.adviser.invite.signInHint'), required: true, wide: true },
        { key: 'locale', type: 'choice', label: t('legal.adviser.invite.language'), options: [{ value: 'ar', label: 'العربية' }, { value: 'en', label: 'English' }], start: locale.value, required: true },
    ],
    // One box for either: the server keeps an address and a name of one's own apart.
    send: ({ sign_in: signIn, ...body }) => api.invite({ ...body, [signIn.includes('@') ? 'email' : 'username']: signIn }),
});
</script>

<template>
  <LegalPage :title="t('legal.adviser.title')" :subtitle="t('legal.adviser.subtitle')">
    <template v-if="meta" #actions>
      <UiButton variant="primary" @click="dialog.ask(invite)">{{ t('legal.adviser.invite.title') }}</UiButton>
    </template>
    <AdvisorTabs />

    <ResourceState :resource="list" :rows="6">
      <NothingYet v-if="people.length === 0" :text="t('legal.adviser.none')" />
      <template v-else>
        <LeadFigure
          :label="t('legal.adviser.lead.requests')"
          :metric="askedOfUs > 0 ? counted(askedOfUs) : null"
          :statement="askedOfUs > 0 ? null : t('legal.adviser.lead.nothing')"
          kind="count"
        >
          <FactList :facts="facts" />
        </LeadFigure>

        <PageSection :title="t('legal.adviser.everybody')" framed>
          <DataTable :columns="columns" :rows="people" :row-to="open">
            <template #cell-who="{ row }">
              <router-link :to="open(row)" class="name" @click.stop><bdi>{{ row.name }}</bdi></router-link>
              <span v-if="row.role" class="under">{{ name(row.role) }}</span>
            </template>
            <template #cell-engaged="{ row }">
              <span v-if="current(row).length === 0" class="quiet">{{ t('legal.adviser.notEngaged') }}</span>
              <span v-else class="stack">
                <span v-for="one in current(row)" :key="one.id">
                  <router-link :to="toEngagement(one)" class="link" @click.stop><bdi>{{ name(one.entity) }}</bdi></router-link>
                  <StatusChip v-if="one.state !== 'standing'" :tone="ENGAGEMENT_TONES[one.state]" :label="name(one.state_label)" />
                  <span class="under">{{ isolateFigures(t('legal.adviser.untilDay', { field: name(one.discipline_label), date: formatDate(one.until, locale) })) }}</span>
                </span>
              </span>
            </template>
            <template #cell-waiting="{ row }">
              <span v-if="waits(row).length > 0" class="stack">
                <span v-for="line in waits(row)" :key="line.text" :class="line.ours ? 'ours' : 'quiet'">{{ isolateFigures(line.text) }}</span>
              </span>
              <span v-else class="quiet" aria-hidden="true">—</span>
            </template>
            <template #cell-account="{ row }">
              <StatusChip v-if="account(row)" :tone="account(row).tone" :label="account(row).label" />
              <span v-else class="quiet">
                {{ t('legal.adviser.inUse') }}
                <span v-if="!row.vouched" class="under">{{ t('legal.adviser.vouch.missing') }}</span>
              </span>
            </template>
          </DataTable>
        </PageSection>
      </template>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
    <LinkOnce
      :link="invited?.data.link ?? null"
      :title="t('legal.adviser.invite.link', { name: asWritten(invited?.data.name) })"
      :body="invited ? t('legal.adviser.invite.linkBody', { at: formatDateTime(invited.data.invitation?.expires_at, locale) }) : null"
      :note="invited ? inLocale(invited.meta.note, 'text', locale) : null"
      @close="invited = null"
    />
  </LegalPage>
</template>

<style scoped>
.name { font-weight: 500; color: var(--text); text-decoration: none; }
.name:hover { text-decoration: underline; }
.link { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.link + .chip { margin-inline-start: var(--space-2); }
.stack { display: inline-grid; gap: var(--space-2); }
.quiet { color: var(--text-muted); }
.ours { font-weight: 500; color: var(--warning-text); }
@media (max-width: 640px) {
    .stack { justify-items: end; text-align: end; }
}
</style>
