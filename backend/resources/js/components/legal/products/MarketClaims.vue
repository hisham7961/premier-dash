<script setup>
/*
 * What is claimed about a product, and what this market makes of each claim.
 *
 * A verdict somebody proposed is shown as a proposal, whoever or whatever proposed it: only one that
 * was approved is the verdict.
 */
import ApprovalStep from '../ApprovalStep.vue';
import ListNotes from '../ListNotes.vue';
import StatusChip from '../../StatusChip.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { calledBy, inLocale } from '../../../lib/bilingual.js';
import { verdictTone } from '../../../lib/legalProducts.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    file: { type: Object, required: true },
    acts: { type: Object, required: true },
    wide: { type: Number, default: 7 },
});
const { t, locale } = useI18n();
const word = (verdict) => t(`legal.products.file.verdict.${verdict}`);
</script>

<template>
  <Tile :title="t('legal.products.file.claims')" :wide="wide">
    <ul class="claims">
      <li v-for="claim in file.claims" :key="claim.claim_id">
        <div class="claims__head">
          <p class="claims__text"><bdi>{{ inLocale(claim, 'text', locale) }}</bdi></p>
          <StatusChip :tone="verdictTone(claim.verdict)" :label="word(claim.verdict)" />
        </div>
        <p v-if="claim.in_force" class="claims__why">
          <span>{{ inLocale(claim.in_force, 'rule_title', locale) }}</span>
          <bdi v-if="claim.in_force.reasoning">{{ claim.in_force.reasoning }}</bdi>
        </p>
        <div v-for="offer in claim.suggested" :key="offer.id" class="claims__offer">
          <p class="claims__why">
            <strong>{{ t('legal.products.file.suggestedVerdict', { verdict: word(offer.verdict) }) }}</strong>
            <span v-if="offer.provenance === 'ai_proposed'">{{ t('legal.shared.suggested') }}</span>
            <span>{{ inLocale(offer, 'rule_title', locale) }}</span>
            <bdi v-if="offer.reasoning">{{ offer.reasoning }}</bdi>
          </p>
          <div class="claims__acts">
            <ApprovalStep
              :approval="offer.approval"
              :may="acts.mayDecide"
              :action="t('legal.products.file.approve')"
              @ask="acts.askVerdict(offer)"
              @carry-out="acts.approveVerdict(offer)"
            />
            <UiButton v-if="acts.mayDecide" size="sm" variant="ghost" @click="acts.rejectVerdict(offer)">{{ t('legal.products.file.reject') }}</UiButton>
          </div>
        </div>
        <UiButton
          v-if="acts.mayWrite && acts.claimRules && claim.suggested.length === 0" size="sm" :variant="claim.in_force ? 'ghost' : 'secondary'" class="claims__propose"
          :aria-label="calledBy(t('legal.products.file.suggest'), inLocale(claim, 'text', locale))" @click="acts.propose(claim)"
        >{{ t('legal.products.file.suggest') }}</UiButton>
      </li>
    </ul>
    <template v-if="!acts.claimRules" #foot><ListNotes :notes="[t('legal.products.file.suggestNoRule')]" /></template>
  </Tile>
</template>

<style scoped>
.claims { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.claims > li { display: grid; gap: var(--space-1); }
.claims__head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-4); }
.claims__text { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-body); overflow-wrap: anywhere; }
.claims__why { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.claims__why strong { font-weight: var(--weight-name); color: var(--text); }
.claims__offer { display: grid; gap: var(--space-2); padding: var(--space-4); border-radius: var(--corner-inner); background: var(--control); }
.claims__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.claims__propose { justify-self: start; margin-block-start: var(--space-1); }
.claims__propose[class*='ghost'] { margin-inline-start: calc(-1 * var(--space-3)); }
</style>
