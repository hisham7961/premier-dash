<script setup>
/*
 * One product in one market, for one of our entities: whether its file supports selling it there, and what it still lacks.
 *
 * The first window answers and says what is missing, what only a person can decide and what runs out (`FileStanding`). Under it stands
 * what it rests on: the papers on file in one list, who answers for it, its label, its claims, how it is classed and what limits
 * bringing it in. What nobody has recorded yet is a line each at the foot, with the act that fills it.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import CaseWork from '../../components/legal/products/CaseWork.vue';
import FileStanding from '../../components/legal/products/FileStanding.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import MarketClaims from '../../components/legal/products/MarketClaims.vue';
import MarketLabel from '../../components/legal/products/MarketLabel.vue';
import MarketPapers from '../../components/legal/products/MarketPapers.vue';
import MarketPeople from '../../components/legal/products/MarketPeople.vue';
import MarketReads from '../../components/legal/products/MarketReads.vue';
import NotYetRecorded from '../../components/legal/products/NotYetRecorded.vue';
import RecordState from '../../components/legal/RecordState.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import UiButton from '../../components/UiButton.vue';
import { productFiles as api } from '../../api/endpoints.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useDialog } from '../../composables/useDialog.js';
import { useFileActs } from '../../components/legal/products/useFileActs.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { schemesWithoutAClass } from '../../lib/legalProducts.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const route = useRoute();
const id = computed(() => Number(route.params.file));

const resource = useCompanyResource((signal) => api.file(id.value, signal), () => id.value);
const file = computed(() => resource.data.value?.data ?? null);

const dialog = useDialog(() => resource.load());
const acts = useFileActs(dialog, file);
const { opening } = dialog;

const title = computed(() => (file.value
    ? t('legal.products.file.title', { product: asWritten(file.value.product?.name), market: inLocale(file.value.market, 'name', locale.value) })
    : t('legal.products.title')));
const whose = computed(() => (file.value
    ? t('legal.products.file.as', { role: t(`legal.products.role.${file.value.role}`), entity: asWritten(file.value.legal_entity) })
    : null));

const hasLabel = computed(() => file.value.label.faces.length > 0);
const hasClaims = computed(() => file.value.claims.length > 0);
/** What holds nothing yet, a line each, with what would fill it for whoever may. */
const lacks = computed(() => {
    const { classifications, restrictions, tasks } = file.value;
    const said = (key) => t(`legal.products.file.${key}`);
    const act = (may, key, label, go) => (may ? [{ key, label, do: go }] : []);

    return [
        !hasLabel.value && { key: 'label', name: said('label'), says: said('labelNone'), acts: act(acts.mayWrite, 'label', said('addLabel'), acts.addLabel) },
        !hasClaims.value && { key: 'claims', name: said('claims'), says: said('claimsNone') },
        classifications.length === 0 && {
            key: 'classes', name: said('classes'), acts: act(acts.mayWrite, 'class', said('addClass'), () => acts.addClass()),
            says: [said('classesNone'), ...schemesWithoutAClass(file.value).map((scheme) => t('legal.products.file.classAsked', { scheme: asWritten(scheme) }))].join(' '),
        },
        restrictions.length === 0 && {
            key: 'limits', name: said('limits'), says: said(acts.importRules ? 'limitsNone' : 'limitNoRule'), acts: act(acts.mayWrite && acts.importRules, 'limit', said('addLimit'), acts.addLimit),
        },
        tasks.length === 0 && acts.mayAssign && { key: 'work', name: said('work'), says: t('legal.products.recalls.workNone'), acts: act(true, 'task', t('legal.products.recalls.addTask'), () => acts.assign()) },
    ].filter(Boolean);
});
</script>

<template>
  <LegalPage :title="title" :whose="whose ?? false">
    <template v-if="file" #actions>
      <router-link :to="`/legal/products/${file.product_id}`" class="back">{{ t('legal.products.file.allMarkets') }}</router-link>
      <UiButton v-if="acts.mayWrite" size="sm" @click="acts.research()">{{ t('legal.products.file.updateResearch') }}</UiButton>
    </template>

    <RecordState :resource="resource" :title="t('legal.products.file.missing')" :body="t('legal.products.file.missingWhy')">
      <FileStanding :file="file" :acts="acts" :opening="opening" />
      <TileGrid>
        <CaseWork v-if="file.tasks.length > 0" :title="t('legal.products.file.work')" :tasks="file.tasks" :may-write="acts.mayAssign" :opening="opening === 'task'" @add="acts.assign()" @done="resource.load()" />
        <MarketPapers :file="file" :acts="acts" :opening="opening" />
        <MarketPeople :file="file" :acts="acts" />
        <MarketLabel v-if="hasLabel" :file="file" :acts="acts" :opening="opening" :wide="hasClaims ? 6 : 12" />
        <MarketClaims v-if="hasClaims" :file="file" :acts="acts" :wide="hasLabel ? 6 : 12" />
        <MarketReads :file="file" :acts="acts" />
        <NotYetRecorded v-if="lacks.length > 0" :parts="lacks" :opening="opening" />
      </TileGrid>
    </RecordState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.back { align-self: center; color: var(--text); font-size: var(--type-1); font-weight: var(--weight-word); text-underline-offset: 3px; }
</style>
