<script setup>
/*
 * What waits for the reader in this office, by what is asked of them, with the way to do it. It stands above
 * everything else and is one quiet line where nothing waits.
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import WorkRow from './WorkRow.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ what, label, label_ar, total, rows }]`, the most pressing first. */
    groups: { type: Array, required: true },
});

const { t, tn, locale } = useI18n();
const waiting = computed(() => props.groups.filter(({ total }) => total > 0));
const act = (what) => t(`workforce.work.yours.act.${what}`);
</script>

<template>
  <p v-if="waiting.length === 0" class="nothing">{{ t('workforce.work.yours.none') }}</p>
  <div v-else class="yours">
    <section v-for="group in waiting" :key="group.what" class="yours__group">
      <h3>{{ inLocale(group, 'label', locale) }} <span class="num yours__many">{{ group.total }}</span></h3>
      <ul>
        <WorkRow v-for="row in group.rows" :key="row.id" v-slot="{ order }" :row="row" :own="group.what === 'yours'">
          <OpenableLink v-if="order.to && ['asks_you', 'to_approve', 'to_review'].includes(group.what)" class="yours__act" :to="order.to" :aria-label="`${act(group.what)}: ${order.title}`">{{ act(group.what) }}</OpenableLink>
        </WorkRow>
      </ul>
      <OpenableLink v-if="group.what === 'yours' && group.total > group.rows.length" class="yours__act" to="/workforce/work?as=list&who=me">{{ tn('workforce.work.yours.all', group.total) }}</OpenableLink>
    </section>
  </div>
</template>

<style scoped>
.nothing { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.yours { padding: var(--space-1) var(--space-4); background: var(--surface); border: 1px solid var(--warning); border-radius: var(--radius-lg); }
.yours__group + .yours__group { border-block-start: 1px solid var(--border); }
.yours__group h3 { margin: 0; padding-block-start: var(--space-3); font-size: var(--type-1); font-weight: 500; color: var(--text); }
.yours__many { color: var(--text-muted); font-weight: 500; }
.yours__group ul { list-style: none; margin: 0; padding: 0; }
.yours__act { display: inline-flex; align-items: center; min-height: 40px; color: var(--brand-ink); font-size: var(--type-1); font-weight: 500; }
</style>
