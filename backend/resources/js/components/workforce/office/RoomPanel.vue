<script setup>
/* A chosen room: who has their desk there and who is in it now, a meeting that is held in it, and what can be done from there. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import PersonRow from './PersonRow.vue';
import SideCard from './SideCard.vue';
import SinceWhen from '../shared/SinceWhen.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { inRoom } from '../../../lib/workforce/office.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    room: { type: Object, required: true },
    picture: { type: Object, required: true },
});
defineEmits(['close', 'pick']);

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.office.room.${key}`, values);
const people = computed(() => inRoom(props.picture.figures, props.room.id));
const held = computed(() => props.picture.gatherings.filter(({ room }) => room === props.room.id));
const count = computed(() => props.picture.counts.rooms[props.room.id] ?? null);
const floor = computed(() => inLocale(props.picture.layout.floors.find(({ id }) => id === props.room.floor), 'label', locale.value));
/** Whoever joined and has no desk in this house is not in the picture: said here, with the names where the reader may know them. */
function othersOf({ others }) {
    if (!others?.count) return null;
    const who = tn('workforce.office.room.others', others.count);

    return others.names.length === 0 ? who : word('names', { who, names: others.names.join(locale.value === 'ar' ? '، ' : ', ') });
}
</script>

<template>
  <SideCard :title="inLocale(room, 'label', locale)" closes @close="$emit('close')">
    <p class="room__where"><bdi>{{ floor }}</bdi><span v-if="count?.of">{{ isolateFigures(t('workforce.office.atWorkOf', { n: count.at_work, of: count.of })) }}</span></p>
    <section v-for="one in held" :key="one.id" class="room__meeting">
      <h3>{{ word('held') }}</h3>
      <p><OpenableName :to="one.to"><bdi>{{ one.subject ?? t('workforce.office.panel.meetingClosed') }}</bdi></OpenableName></p>
      <p v-if="othersOf(one)" class="room__others">{{ isolateFigures(othersOf(one)) }}</p>
      <SinceWhen :since="one.since" :zone="picture.office.zone" />
    </section>
    <ul v-if="people.length > 0" class="room__people"><li v-for="one in people" :key="one.id"><PersonRow :one="one" @pick="(id) => $emit('pick', id)" /></li></ul>
    <p v-else-if="held.length === 0" class="room__none">{{ word(['meeting', 'board'].includes(room.kind) ? 'nobodyMeets' : 'nobody') }}</p>
  </SideCard>
</template>

<style scoped>
.room__where { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: 0 0 var(--space-2); font-size: var(--type-1); color: var(--hq-muted); }
.room__meeting { display: grid; gap: var(--space-1); margin-block: var(--space-2) var(--space-2); padding: var(--space-3) var(--space-3); background: var(--hq-tint); border-radius: var(--corner-small); }
.room__meeting h3 { margin: 0; font-size: var(--type-0); font-weight: var(--weight-name); color: var(--hq-muted); }
.room__meeting p { margin: 0; font-size: var(--type-2); font-weight: var(--weight-figure); overflow-wrap: anywhere; }
.room__meeting :deep(a) { color: inherit; }
.room__people { margin: 0 calc(-1 * var(--space-3)); padding: 0; list-style: none; }
.room__none { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--hq-muted); }
</style>
