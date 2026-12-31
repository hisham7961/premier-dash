<script setup>
/* Our sites, shops, accounts, names and words: what is ours by whose word, and how each is read. */
import { computed, ref } from 'vue';
import AssetList from '../../../components/strategy/know/AssetList.vue';
import AssetRecord from '../../../components/strategy/know/AssetRecord.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import { provideKnow, useOpened } from '../../../composables/useKnow.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useI18n } from '../../../i18n/index.js';
import { useRegisterForms } from '../../../composables/useRegisterForms.js';

const { t } = useI18n();
const know = provideKnow();
const opened = useOpened('asset');
const forms = useRegisterForms(know);
const list = ref(null);
/** On a phone the first row is what the page is asked for, and the act stands in the piece that leads, once there is one. */
const narrow = useNarrow('row');
const leads = computed(() => list.value?.leads ?? true);
const isInLead = computed(() => narrow.value && leads.value && opened.id.value === null);
const dialog = useDialog(() => list.value?.reload());
</script>

<template>
  <StrategyPage :title="t('strategy.know.assets.title')" :subtitle="t('strategy.know.assets.subtitle')">
    <template v-if="!isInLead" #actions>
      <UiButton v-if="know.may.value.assets && opened.id.value === null" variant="primary" :loading="dialog.opening.value !== null" @click="dialog.ask(forms.addAsset())">{{ t('strategy.know.form.addAsset') }}</UiButton>
    </template>
    <ResourceState :resource="know.choices" :rows="6">
      <AssetRecord v-if="opened.id.value" :id="opened.id.value" @back="opened.close()" />
      <template v-else>
        <AssetList ref="list">
          <template v-if="isInLead && know.may.value.assets" #act><UiButton size="sm" :aria-label="t('strategy.know.form.addAsset')" :loading="dialog.opening.value !== null" @click="dialog.ask(forms.addAsset())">{{ t('strategy.know.sections.add') }}</UiButton></template>
        </AssetList>
      </template>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </StrategyPage>
</template>

<style scoped>
</style>
