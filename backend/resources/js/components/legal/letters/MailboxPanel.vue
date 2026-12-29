<script setup>
/*
 * Which company mailboxes may be read once a mail service is connected, and that none is read now.
 *
 * It opens when somebody asks, and says first what is not happening: a list of mailboxes above an
 * inbox would otherwise read as the inbox being fed by them.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import ExplainNotes from '../../ExplainNotes.vue';
import RefusalNote from '../RefusalNote.vue';
import ResourceState from '../../ResourceState.vue';
import UiButton from '../../UiButton.vue';
import { formatDate } from '../../../lib/format.js';
import { inLanguage, named } from '../../../lib/legalWords.js';
import { isolateFigures } from '../../figureText.js';
import { legal as api } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const { busy, refusals, run } = useAct();

const mailboxes = useCompanyResource((signal) => api.mailboxes(signal));
const rows = computed(() => mailboxes.data.value?.data ?? []);
const meta = computed(() => mailboxes.data.value?.meta ?? {});

const day = (value) => formatDate(value, locale.value);
const standing = (row) => (row.withdrawn_at
    ? t('legal.letter.mailbox.withdrawn', { when: day(row.withdrawn_at) })
    : t('legal.letter.mailbox.waiting', { who: named(row.authorised_by), when: day(row.authorised_at) }));

const adding = ref(false);
const fields = computed(() => [
    { key: 'company_id', type: 'choice', label: t('legal.letter.mailbox.company'), required: true, options: auth.companies.map((company) => ({ value: company.id, label: company.name })) },
    { key: 'address', type: 'text', label: t('legal.letter.mailbox.address'), required: true },
]);

const withdrawing = ref(null);
async function withdraw(row) {
    withdrawing.value = row.id;
    if (await run(() => api.withdrawMailbox(row.id))) mailboxes.load();
}
</script>

<template>
  <ExplainNotes :title="t('legal.letter.mailbox.title')">
    <ResourceState :resource="mailboxes" :rows="2">
      <p>{{ inLanguage(locale, meta.note, meta.note_ar) }}</p>
      <p v-if="rows.length === 0">{{ t('legal.letter.mailbox.none') }}</p>
      <ul v-else class="boxes">
        <li v-for="row in rows" :key="row.id" class="boxes__one">
          <div class="boxes__name">
            <p><bdi>{{ row.company }}</bdi></p>
            <p v-if="!row.masked" class="boxes__address"><bdi>{{ row.address }}</bdi></p>
            <p class="boxes__state">{{ isolateFigures(standing(row)) }}</p>
          </div>
          <UiButton v-if="meta.may_authorise && !row.withdrawn_at" size="sm" variant="ghost" :loading="busy && withdrawing === row.id" @click="withdraw(row)">{{ t('legal.letter.mailbox.withdraw') }}</UiButton>
        </li>
      </ul>
      <RefusalNote :reasons="refusals" />
      <UiButton v-if="meta.may_authorise" size="sm" variant="secondary" @click="adding = true">{{ t('legal.letter.mailbox.authorise') }}</UiButton>
    </ResourceState>
  </ExplainNotes>

  <ActForm
    :open="adding"
    :title="t('legal.letter.mailbox.authorise')"
    :action="t('legal.letter.mailbox.save')"
    :body="t('legal.letter.mailbox.body')"
    size="sm"
    :fields="fields"
    :send="(body) => api.authoriseMailbox({ ...body, company_id: Number(body.company_id) })"
    @close="adding = false"
    @done="mailboxes.load()"
  />
</template>

<style scoped>
.boxes { margin: 0 0 var(--space-3); padding: 0; list-style: none; }
.boxes__one {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-1) var(--space-4);
    padding-block: var(--space-2);
    border-block-end: 1px solid var(--border);
}
.boxes__one:last-child { border-block-end: 0; }
.boxes__name { flex: 1 1 14rem; min-width: 0; }
.boxes__name p { margin: 0; }
.boxes__name > :first-child { font-weight: var(--weight-word); color: var(--text); }
.boxes__address { overflow-wrap: anywhere; }
</style>
