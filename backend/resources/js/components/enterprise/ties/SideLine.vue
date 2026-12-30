<script setup>
/* One record on the way of the money: what it is, where it stands, its day and its amount. It leads to its own way. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import OpenableLink from '../../legal/OpenableLink.vue';
import ViewFigure from '../ViewFigure.vue';
import { entityOf, wayOf } from '../../../lib/enterprise/money.js';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    side: { type: Object, required: true },
    /** The amount that counts here, where it is another than that of the whole record. */
    amount: { type: Object, default: null },
    /** It leads nowhere where the page is its own. */
    still: { type: Boolean, default: false },
});
const { t, locale } = useI18n();
const to = computed(() => (props.still ? null : wayOf(props.side, entityOf(useRoute()))));
const kind = computed(() => sentenceOf(props.side.kind.title, locale.value));
const missing = computed(() => (props.side.hidden ? t('enterprise.ties.hidden') : props.side.gone ? t('enterprise.ties.gone') : null));
</script>

<template>
  <div class="side">
    <span class="side__what">
      <span class="side__kind">{{ kind }}</span>
      <OpenableLink v-if="to" :to="to"><bdi>{{ side.name }}</bdi></OpenableLink>
      <bdi v-else-if="side.name" class="side__name">{{ side.name }}</bdi>
      <span v-if="missing" class="side__quiet">{{ missing }}</span>
    </span>
    <span class="side__quiet"><bdi v-if="side.place">{{ side.place }}</bdi><time v-if="side.day" :datetime="side.day">{{ formatDate(side.day, locale) }}</time></span>
    <ViewFigure v-if="amount ?? side.amount" class="side__amount" :metric="amount ?? side.amount" signed />
  </div>
</template>

<style scoped>
.side { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-1) var(--space-4); align-items: baseline; }
.side__what { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-2); min-width: 0; overflow-wrap: anywhere; }
.side__what a { display: inline-flex; align-items: center; min-height: 32px; color: var(--brand-ink); text-decoration-line: underline; font-weight: 500; }
.side__kind { color: var(--text-muted); }
.side__name { font-weight: 500; }
.side__quiet { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-1); color: var(--text-muted); }
.side__amount { grid-column: 2; grid-row: 1; justify-self: end; font-weight: 500; }
/* On a phone the name keeps its line, and where it stands with its day has the next one. */
@media (max-width: 640px) { .side > .side__quiet { grid-column: 1 / -1; } }
</style>
