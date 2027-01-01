<script setup>
/*
 * What a company's bodies decided, what an authority did about it, and who may act for the company because of that.
 *
 * The decisions lead on the days they were taken, with the authority's line under them; what still waits stands beside them on the
 * signal. A decision written here is this platform's record of it. It forms, transfers and dissolves nothing: what an authority did
 * about it is another record, on the decision's own page.
 */
import { computed, ref, watch } from 'vue';
import ActRegister from '../../components/legal/governance/ActRegister.vue';
import AuthorityRows from '../../components/legal/governance/AuthorityRows.vue';
import DecisionsInTime from '../../components/legal/governance/DecisionsInTime.vue';
import Gripping from '../../components/layout/Gripping.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import OpenableName from '../../components/OpenableName.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StandingSection from '../../components/legal/governance/StandingSection.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import { isolateFigures } from '../../components/figureText.js';
import { provideEntityRecord } from '../../composables/useEntityRecord.js';
import { useDecisionActs } from '../../composables/useDecisionActs.js';
import { useI18n } from '../../i18n/index.js';
import { useLegalEntity } from '../../composables/useLegalScope.js';

const { t } = useI18n();
const { entityId } = useLegalEntity();
const record = provideEntityRecord(entityId);
const { may, dialog } = record;
const { draft } = useDecisionActs(record);
const opening = computed(() => dialog.opening.value === 'draft');
const mayWrite = computed(() => may.write && entityId.value !== null);

/** Everything on record, whatever the register is narrowed to. Null until it is read. */
const all = ref(null);
/** The register was asked and did not answer. */
const isUnread = ref(false);
watch(entityId, () => { all.value = null; });
const waits = computed(() => (all.value ?? []).filter((one) => one.waits));
const to = (id) => ({ name: 'legal.decision', params: { act: id }, query: { entity: entityId.value } });
</script>

<template>
  <LegalPage :title="t('legal.governance.title')" :subtitle="t('legal.governance.subtitle')" entity>
    <template v-if="mayWrite && all === null && isUnread" #actions><UiButton variant="primary" :loading="opening" @click="draft()">{{ t('legal.decision.write') }}</UiButton></template>
    <Gripping v-if="all !== null" form="step" :rows="all.length > 0 ? [200, 208] : [150, 90]">
      <template #lead="{ grips }">
        <Tile rank="lead" :title="t('legal.governance.register')" :wide="12" :grips="grips">
          <DecisionsInTime v-if="all.length > 0" :rows="all" :to="to" />
          <p v-else class="none">{{ t('legal.governance.noActs') }}</p>
          <div v-if="mayWrite" class="write"><UiButton :variant="waits.length > 0 ? 'secondary' : 'primary'" :loading="opening" @click="draft()">{{ t('legal.decision.write') }}</UiButton></div>
        </Tile>
      </template>
      <template #beside="{ grips }">
        <Tile v-if="waits.length > 0" rank="signal" :title="t('legal.folder.waits')" :grips="grips">
          <ul class="waits"><li v-for="one in waits" :key="one.id"><OpenableName :to="to(one.id)"><bdi>{{ one.title }}</bdi></OpenableName><span>{{ one.chip.label }}</span><span>{{ isolateFigures(one.about) }}</span></li></ul>
        </Tile>
        <StandingSection v-else :grips="grips" />
      </template>
      <template v-if="waits.length > 0" #default><StandingSection /></template>
    </Gripping>
    <!-- The register does not answer: a decision is written all the same, and what the company rests on stands. -->
    <StandingSection v-else-if="isUnread" />

    <Sheet>
      <SheetPart :title="t('legal.decision.whoSigns')" :note="t('legal.decision.whoSignsBody')" beside><AuthorityRows /></SheetPart>
      <SheetPart v-show="all === null || all.length > 0" :title="t('legal.governance.register')">
        <ActRegister filters :empty="t('legal.governance.noActs')" @whole="all = $event" @unread="isUnread = $event" />
      </SheetPart>
    </Sheet>
    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.none { margin: 0; font-size: var(--type-5); font-weight: var(--weight-name); line-height: var(--leading-head); }
.write { margin-block-start: auto; padding-block-start: var(--space-4); }
.waits { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.waits li { display: grid; min-width: 0; }
.waits a { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: inherit; overflow-wrap: anywhere; }
</style>
