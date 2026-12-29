<script setup>
/*
 * Who holds how much of a company, as one band with a piece a holder and the names under it. What nobody has accounted for is
 * hatched, because a band that ended at what is known would read as the whole.
 *
 * It stands on a block or a plain piece and takes its ink: the largest holding is the fullest.
 */
import { computed } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import { isolateFigures } from '../../figureText.js';
import { nameIn } from '../../../lib/legalRisk.js';
import { isWithheld, percentage } from '../../../lib/entityWords.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `register` of the company's ownership: `{ state, withheld, classes }`. */
    register: { type: Object, default: null },
});

const { t } = useI18n();
const classes = computed(() => (props.register?.classes ?? []).map((one) => {
    /** More than the whole is drawn to its own length, and said to be wrong. */
    const whole = Math.max(100, Number(one.total));
    const holders = [...one.holders].sort((a, b) => Number(b.value.percentage) - Number(a.value.percentage)).map((fact, n) => ({
        key: fact.id,
        name: isWithheld(fact.value.name) ? t('legal.record.nameWithheld') : fact.value.name,
        share: percentage(fact.value.percentage),
        wide: (Number(fact.value.percentage) / whole) * 100,
        weak: Math.max(28, 100 - n * 28),
    }));

    return {
        key: one.class ?? '',
        name: props.register.classes.length > 1 ? one.class ?? t('legal.owners.noClass') : null,
        holders,
        rest: one.state === 'incomplete' ? percentage(one.unknown) : null,
        isWrong: one.state === 'over_one_hundred',
        says: t(`legal.owners.${one.state}`, { known: percentage(one.total), rest: percentage(one.unknown) }),
    };
}));
const told = computed(() => (props.register === null || props.register.state === 'unknown' ? 'unknown' : props.register.withheld ? 'withheld' : null));
</script>

<template>
  <p v-if="told" class="owners__says">{{ t(`legal.owners.${told}`) }}</p>
  <template v-else>
    <div v-for="one in classes" :key="one.key" class="owners">
      <p v-if="one.name" class="owners__class"><bdi>{{ one.name }}</bdi></p>
      <div class="owners__band" aria-hidden="true">
        <i v-for="holder in one.holders" :key="holder.key" class="owners__part" :style="{ inlineSize: `${holder.wide}%`, opacity: holder.weak / 100 }" />
        <Stretch v-if="one.rest" class="owners__open" look="unknown" hue="chalk" />
      </div>
      <ul class="owners__names">
        <li v-for="holder in one.holders" :key="holder.key"><bdi>{{ holder.name }}</bdi><b class="num">{{ holder.share }}</b></li>
        <li v-if="one.rest"><span>{{ t('legal.folder.unowned') }}</span><b class="num">{{ one.rest }}</b></li>
      </ul>
      <p class="owners__says" :class="{ 'owners__says--wrong': one.isWrong }">{{ isolateFigures(one.says) }}</p>
    </div>
  </template>
</template>

<style scoped>
.owners { min-width: 0; }
.owners + .owners { margin-block-start: var(--space-5); }
.owners__class { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-name); }
.owners__band { display: flex; gap: var(--space-1); block-size: 48px; }
.owners__part { min-inline-size: 4px; border-radius: var(--corner-small); background: currentColor; }
.owners__open { flex: 1 1 0; min-inline-size: 4px; block-size: 100%; }
.owners__names { display: grid; gap: var(--space-1); margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.owners__names li { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-3); min-width: 0; overflow-wrap: anywhere; }
.owners__names b { font-size: var(--type-2); font-weight: var(--weight-lead); }
.owners__says { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.owners__says:first-child { margin: 0; }
.owners__says--wrong { font-weight: var(--weight-name); }
</style>
