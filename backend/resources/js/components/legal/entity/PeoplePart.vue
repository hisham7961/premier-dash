<script setup>
/* Who runs a company, who may sign for it, and who advises it. */
import { computed } from 'vue';
import AuthorityRows from '../governance/AuthorityRows.vue';
import FactSection from './FactSection.vue';
import Gripping from '../../layout/Gripping.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { factRow, nameOf } from '../../../lib/entityWords.js';
import { useDecisionActs } from '../../../composables/useDecisionActs.js';
import { useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const { may, dialog, facts, words, catalogue } = useEntityRecord();
const { draft } = useDecisionActs();

/** Each of them once, with everything they are here. */
const directors = computed(() => {
    const kind = catalogue.factKinds.director;
    const people = new Map();
    for (const fact of kind ? facts.data.value?.data ?? [] : []) {
        if (fact.fact_key !== 'director' || fact.state !== 'in_force') continue;
        const { name, aside } = factRow(fact, kind, words.value);
        people.set(name, [...people.get(name) ?? [], aside].filter(Boolean));
    }

    return [...people].map(([name, roles]) => ({ name, role: roles.join(locale.value === 'ar' ? '، ' : ', ') }));
});
</script>

<template>
  <Gripping form="step" :rows="[170, 150]">
    <template #lead="{ grips }">
      <Tile rank="lead" :title="t('legal.decision.whoSigns')" :wide="12" :grips="grips">
        <p class="note">{{ t('legal.decision.whoSignsBody') }}</p>
        <template v-if="may.write" #acts>
          <UiButton size="sm" :loading="dialog.opening.value === 'draft'" @click="draft(['signatory_authority', 'delegation_of_authority', 'authority_revocation'])">{{ t('legal.decision.write') }}</UiButton>
        </template>
        <AuthorityRows />
      </Tile>
    </template>
    <template #beside="{ grips }">
      <Tile hue="orchid" :title="nameOf(catalogue.factKinds.director, locale) ?? ''" :wide="12" :grips="grips">
        <ul v-if="directors.length > 0" class="names"><li v-for="one in directors" :key="one.name"><b><bdi>{{ one.name }}</bdi></b><span>{{ one.role }}</span></li></ul>
        <p v-else class="note">{{ t('legal.record.none') }}</p>
      </Tile>
    </template>
    <FactSection kind="assigned_advisor" :subtitle="t('legal.record.advisorsBody')" />
  </Gripping>
  <FactSection kind="director" told="beside" />
</template>

<style scoped>
.note { margin: 0 0 var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.names { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 11rem), 1fr)); gap: var(--space-4); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.names li { display: grid; min-width: 0; }
.names b { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
</style>
