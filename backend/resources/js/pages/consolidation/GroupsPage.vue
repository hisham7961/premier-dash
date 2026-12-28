<script setup>
/* The groups whose companies are added up together, each with whose books are in it. */
import { computed } from 'vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
import UiButton from '../../components/UiButton.vue';
import { consolidation as api } from '../../api/endpoints.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { companyOptions } from '../../lib/consolidation.js';
import { formatList, formatNumber } from '../../lib/format.js';
import { useAddressFilters } from '../../composables/useAddressFilters.js';
import { useDialog } from '../../composables/useDialog.js';
import { useResource } from '../../composables/useResource.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';
import { useRouter } from 'vue-router';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const { asked, set } = useAddressFilters(['archived']);
const withPutAway = computed(() => asked.value.archived === '1');

// Every group at once, and the page hides the ones put away: how many there are is worth saying.
const listed = useResource((signal) => api.groups({ archived: 1 }, signal), { immediate: true });
const groups = computed(() => listed.data.value?.data ?? []);
const putAway = computed(() => groups.value.filter((group) => group.archived_at).length);
const number = (n) => formatNumber(n, { locale: locale.value });

const rows = computed(() => groups.value.filter((group) => withPutAway.value || !group.archived_at).map((group) => ({
    key: group.id,
    name: inLocale(group, 'name', locale.value),
    to: { name: 'consolidation.group', params: { group: group.id } },
    about: [
        group.head ? t('consolidation.groups.head', { company: asWritten(group.head.name) }) : null,
        formatList(group.companies.map(({ name }) => asWritten(name)), locale.value),
        group.holds_all ? null : tn('consolidation.partOfIt', group.company_count, { held: number(group.companies.length), n: number(group.company_count) }),
    ],
    state: group.archived_at ? t('consolidation.groups.isPutAway') : null,
    tone: 'neutral',
})));

const dialog = useDialog(({ data }) => router.push({ name: 'consolidation.group', params: { group: data.id } }));
const mayPrepare = computed(() => auth.can('finance.prepare_consolidation'));

const open = () => dialog.ask(async () => {
    const companies = companyOptions((await api.options()).data.companies, t);

    return {
        title: t('consolidation.groups.new'),
        action: t('consolidation.groups.open'),
        body: t('consolidation.groups.newBody'),
        fields: [
            { key: 'name', type: 'text', label: t('consolidation.groups.name'), required: true },
            { key: 'name_ar', type: 'text', label: t('consolidation.groups.nameArabic'), hint: t('consolidation.groups.nameArabicHint') },
            { key: 'head_company_id', type: 'choice', label: t('consolidation.groups.headLabel'), hint: t('consolidation.groups.headHint'), required: true, wide: true, options: companies },
            { key: 'company_ids', type: 'several', label: t('consolidation.groups.companies'), hint: t('consolidation.groups.companiesHint'), required: true, options: companies },
        ],
        send: (body) => api.open({ ...body, head_company_id: Number(body.head_company_id) }),
        said: t('consolidation.groups.opened'),
    };
}, 'open');
</script>

<template>
  <PageBody>
    <PageHeader :title="t('nav.consolidation')" :subtitle="t('consolidation.groups.subtitle')" :show-scope="false">
      <template #actions>
        <UiButton v-if="mayPrepare" variant="primary" size="sm" :loading="dialog.opening.value === 'open'" @click="open">{{ t('consolidation.groups.new') }}</UiButton>
      </template>
    </PageHeader>

    <ResourceState :resource="listed" :rows="5">
      <RowList v-if="rows.length > 0" :rows="rows" />
      <NothingYet v-else :text="t(mayPrepare ? 'consolidation.groups.none' : 'consolidation.groups.noneToSee')">
        <UiButton v-if="mayPrepare" size="sm" @click="open">{{ t('consolidation.groups.new') }}</UiButton>
      </NothingYet>
      <p v-if="putAway > 0" class="more">
        <button type="button" class="more__button" :aria-pressed="withPutAway" @click="set({ archived: withPutAway ? null : '1' })">
          {{ withPutAway ? t('consolidation.groups.hidePutAway') : tn('consolidation.groups.showPutAway', putAway, { n: number(putAway) }) }}
        </button>
      </p>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </PageBody>
</template>

<style scoped>
.more { margin: var(--space-3) 0 0; }
.more__button { min-height: 32px; padding: 0; border: 0; background: none; font: inherit; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); cursor: pointer; }
.more__button:hover { text-decoration: underline; }
</style>
