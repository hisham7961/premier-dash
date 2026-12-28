<script setup>
/* Everybody who has an account, a bead each, under what they may do. A ring is one that cannot sign in now, coral one that is locked. */
import { computed } from 'vue';
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    people: { type: Array, required: true },
    roleOf: { type: Function, required: true },
    /** `(person) => 'open' | 'closed' | 'locked'` */
    stands: { type: Function, required: true },
});
const { locale } = useI18n();
const roles = computed(() => [...Map.groupBy(props.people, (one) => props.roleOf(one) ?? '')]
    .map(([name, all]) => ({ name, all: all.map((one) => ({ id: one.id, stands: props.stands(one) })).sort((a, b) => a.stands.localeCompare(b.stands) * -1) }))
    .sort((a, b) => b.all.length - a.all.length));
</script>

<template>
  <ul class="crowd">
    <li v-for="role in roles" :key="role.name" class="crowd__role" :style="{ '--many': Math.min(12, Math.max(3, Math.ceil(role.all.length / 3))) }">
      <span class="crowd__beads" aria-hidden="true"><i v-for="one in role.all" :key="one.id" :class="`is-${one.stands}`" /></span>
      <span class="crowd__name"><b class="num">{{ formatNumber(role.all.length, { locale }) }}</b> {{ role.name || '—' }}</span>
    </li>
  </ul>
</template>

<style scoped>
.crowd { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-5) var(--space-6); margin: 0; padding: 0; list-style: none; }
.crowd__role { display: grid; gap: var(--space-3); }
.crowd__beads { display: flex; flex-wrap: wrap-reverse; gap: var(--space-2); max-inline-size: calc(var(--many) * 27px); }
.crowd__beads i { box-sizing: border-box; inline-size: 20px; block-size: 20px; border-radius: var(--corner-pill); background: linear-gradient(160deg, var(--orchid-lit), var(--orchid-hue)); }
.crowd__beads .is-closed { border: 2px solid var(--orchid-hue); background: none; }
.crowd__beads .is-locked { background: var(--coral-hue); }
.crowd__name { color: var(--text-2); font-size: var(--type-1); }
.crowd__name b { color: var(--text); font-size: var(--figure-small); font-weight: var(--weight-lead); }
</style>
