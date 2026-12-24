<script setup>
/* The companies somebody chose beside one another: how each stands, who each is, where they meet, and what is missing before anybody can plan with one. */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import CommonGround from '../../../components/strategy/group/CommonGround.vue';
import CompaniesBeside from '../../../components/strategy/group/CompaniesBeside.vue';
import GroupHead from '../../../components/strategy/group/GroupHead.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import WhatPlanningLacks from '../../../components/strategy/group/WhatPlanningLacks.vue';
import { exportsApi } from '../../../api/endpoints.js';
import { tokenOf } from '../../../lib/download.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useDownload } from '../../../composables/useDownload.js';
import { useGroupForms } from '../../../composables/useGroupForms.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const { t } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const center = useStrategyApi();
const word = (key) => t(`strategy.group.portfolio.${key}`);

const overview = useStrategyResource((ask) => ask('/overview'));
const ground = useStrategyResource((ask) => ask('/ground'));
const scope = computed(() => overview.data.value?.scope ?? ground.data.value?.scope ?? null);
const forms = useGroupForms(() => scope.value, (answer) => router.push(`/strategy/portfolio/records/${answer.data.id}`));
const writes = computed(() => auth.can('strategy.prepare'));
/** Something two companies do together rests on figures of both. */
const joins = computed(() => writes.value && auth.can('strategy.view_finance'));

const { fetching, download } = useDownload();
const mayTake = computed(() => ['strategy.view_finance', 'strategy.export', 'reports.export'].every((one) => auth.can(one)));
const file = useDialog(({ file: made }) => download(() => exportsApi.download(tokenOf(made.download_url)), `${t('strategy.group.pages.portfolio')}.${made.format}`, 'file'));
const take = () => file.ask({
    title: word('fileTitle'), body: word('fileBody'), action: word('fileAct'), held: { format: 'xlsx' },
    fields: [{ key: 'format', type: 'choice', label: word('format'), required: true, options: ['xlsx', 'csv', 'pdf'].map((value) => ({ value, label: word(`formats.${value}`) })) }],
    send: async (body) => ({ file: (await center.post('/export', body)).data }),
});
</script>

<template>
  <StrategyPage :title="t('strategy.group.pages.portfolio')" :subtitle="word('subtitle')">
    <template #actions>
      <UiButton v-if="mayTake" :loading="fetching === 'file'" @click="take">{{ word('file') }}</UiButton>
      <UiButton v-if="writes && scope?.companies.length > 1" @click="forms.begin('selection')">{{ word('keep') }}</UiButton>
    </template>
    <GroupHead :scope="scope" />
    <CenterRegion :title="word('beside')" :resource="overview" :rows="8"><template #default="{ answer }"><CompaniesBeside :overview="answer.data" :scope="answer.scope" /></template></CenterRegion>
    <CenterRegion :title="word('ground')" :subtitle="word('groundNote')" :resource="ground">
      <template #default="{ answer }"><CommonGround :ground="answer.data" :scope="answer.scope" :writes="joins" @together="(held) => forms.begin('collaboration', held)" /></template>
    </CenterRegion>
    <WhatPlanningLacks v-if="overview.data.value" :companies="overview.data.value.data.companies" :scope="overview.data.value.scope" />
    <LegalDialog :dialog="forms.dialog" />
    <LegalDialog :dialog="file" />
  </StrategyPage>
</template>
