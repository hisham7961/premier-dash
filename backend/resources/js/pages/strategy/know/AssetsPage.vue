<script setup>
/* Our sites, shops, accounts, names and words: what is ours by whose word, and how each is read. */
import { ref } from 'vue';
import AssetList from '../../../components/strategy/know/AssetList.vue';
import AssetRecord from '../../../components/strategy/know/AssetRecord.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import { provideKnow, useOpened } from '../../../composables/useKnow.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useRegisterForms } from '../../../composables/useRegisterForms.js';

const { t } = useI18n();
const know = provideKnow();
const opened = useOpened('asset');
const forms = useRegisterForms(know);
const list = ref(null);
const dialog = useDialog(() => list.value?.reload());
</script>

<template>
  <StrategyPage :title="t('strategy.know.assets.title')" :subtitle="t('strategy.know.assets.subtitle')">
    <template #actions>
      <UiButton v-if="know.may.value.assets && opened.id.value === null" variant="primary" :loading="dialog.opening.value !== null" @click="dialog.ask(forms.addAsset())">{{ t('strategy.know.form.addAsset') }}</UiButton>
    </template>
    <ResourceState :resource="know.choices" :rows="6">
      <AssetRecord v-if="opened.id.value" :id="opened.id.value" @back="opened.close()" />
      <template v-else>
        <AssetList ref="list" />
        <p class="note">{{ t('strategy.know.assets.noPassword') }}</p>
      </template>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </StrategyPage>
</template>

<style scoped>
.note { margin: var(--space-3) 0 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
