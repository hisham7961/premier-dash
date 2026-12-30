<script setup>
/*
 * That somebody confirmed a party to be on a sanctions list, wherever the party's name stands.
 *
 * It says who confirmed it, when, and as whom the list names the party. It leads to the risk that is
 * open about it, and otherwise to the page where names are compared.
 */
import StatusChip from '../../StatusChip.vue';
import OpenableLink from '../OpenableLink.vue';
import { isolateFigures } from '../../figureText.js';
import { listedAs } from '../../../lib/compliance.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `listed`, as the server puts it beside a name. */
    mark: { type: Object, required: true },
    entity: { type: Number, required: true },
    /** Whose mark it is, where the entry it stands on names several. */
    name: { type: String, default: null },
    /** The line it opens from says already that they are listed. */
    told: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
</script>

<template>
  <div class="listed">
    <p v-if="!told || name" class="listed__head">
      <StatusChip v-if="!told" tone="danger" :label="t('legal.compliance.listed.is')" />
      <bdi v-if="name" class="listed__name">{{ name }}</bdi>
    </p>
    <p class="listed__as">{{ isolateFigures(listedAs(mark, { t, locale })) }}</p>
    <OpenableLink v-if="mark.risk_id" class="listed__go" :to="`/legal/risks/${mark.risk_id}?entity=${entity}`">{{ t('legal.compliance.listed.risk') }}</OpenableLink>
    <OpenableLink v-else class="listed__go" :to="`/legal/controls/sanctions_screening?entity=${entity}`">{{ t('legal.compliance.listed.compared') }}</OpenableLink>
  </div>
</template>

<style scoped>
.listed { display: grid; gap: var(--space-1); margin-block: var(--space-2); max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); }
.listed p { margin: 0; }
.listed__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); }
.listed__name { font-weight: 500; color: var(--text); }
.listed__as { color: var(--text-muted); }
.listed__go { width: fit-content; font-weight: 500; color: var(--brand-ink); }
</style>
