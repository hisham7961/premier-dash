<script setup>
/*
 * Everybody who has an account, a bead each, under what they may do. A ring is one that cannot sign in now, coral one that is locked.
 * A heap that is pressed is the one read below, and the others step back.
 */
import { computed } from 'vue';
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    people: { type: Array, required: true },
    roleOf: { type: Function, required: true },
    /** `(person) => 'open' | 'closed' | 'locked'` */
    stands: { type: Function, required: true },
    /** The role that is read below, by its name, or null. */
    chosen: { type: String, default: null },
});
defineEmits(['choose']);
const { locale } = useI18n();
const roles = computed(() => [...Map.groupBy(props.people, (one) => props.roleOf(one) ?? '')]
    .map(([name, all]) => ({ name, all: all.map((one) => ({ id: one.id, stands: props.stands(one) })).sort((a, b) => a.stands.localeCompare(b.stands) * -1) }))
    .sort((a, b) => b.all.length - a.all.length));
</script>

<template>
  <ul class="crowd">
    <li v-for="role in roles" :key="role.name" class="crowd__role" :class="{ 'is-back': chosen !== null && chosen !== role.name }" :style="{ '--many': Math.min(12, Math.max(3, Math.ceil(role.all.length / 3))) }">
      <button type="button" class="crowd__press" :aria-pressed="chosen === role.name" @click="$emit('choose', chosen === role.name ? null : role.name)">
        <span class="crowd__beads" aria-hidden="true"><i v-for="one in role.all" :key="one.id" :class="`is-${one.stands}`" /></span>
        <span class="crowd__name"><b class="num">{{ formatNumber(role.all.length, { locale }) }}</b> {{ role.name || '—' }}</span>
      </button>
    </li>
  </ul>
</template>

<style scoped>
/* Each role is a heap of its own, and the heaps share the room between them: the widest crowd takes the most. */
.crowd { display: flex; flex: 1; flex-wrap: wrap; align-items: end; align-content: end; gap: var(--space-5) var(--space-6); margin: 0; padding: 0; list-style: none; }
.crowd__role { flex: var(--many) 1 calc(var(--many) * 24px); min-inline-size: 92px; }
.crowd__press { display: grid; gap: var(--space-2); inline-size: 100%; padding: 0; border: 0; border-radius: var(--corner-inner); background: none; color: inherit; font: inherit; text-align: start; cursor: pointer; }
.crowd__press:hover .crowd__name { color: var(--text); }
.crowd__press:focus-visible { outline: 2px solid var(--text); outline-offset: 6px; }
.is-back .crowd__beads { opacity: .35; }
.crowd__beads { display: flex; flex-wrap: wrap-reverse; gap: var(--space-2); max-inline-size: calc(var(--many) * 34px); }
.crowd__beads i { box-sizing: border-box; inline-size: 26px; block-size: 26px; border-radius: var(--corner-pill); background: linear-gradient(160deg, var(--orchid-lit), var(--orchid-hue)); }
.crowd__beads .is-closed { border: 2px solid var(--orchid-hue); background: none; }
.crowd__beads .is-locked { background: var(--coral-hue); }
.crowd__name { color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.crowd__name b { display: block; color: var(--text); font-size: var(--figure-small); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
/* A name of two lines beside one of a single line: the beads stand on one ground, and the figures in one line. */
@media (min-width: 720px) { .crowd__name { min-block-size: calc(var(--figure-small) * var(--leading-tight) + 2 * var(--type-1) * var(--leading-body)); } }
</style>
