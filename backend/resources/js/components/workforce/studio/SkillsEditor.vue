<script setup>
/*
 * What an employee can do, and what it may see at most. Each skill says whether it can be used here now, and what a
 * skill reads is given with it in one press: a skill beyond the ceiling is refused at work.
 */
import { computed, useId } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import PickSeveral from '../../legal/PickSeveral.vue';
import StateMark from '../shared/StateMark.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { formatList } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { standingOf } from '../../../lib/workforce/skills.js';
import { useI18n } from '../../../i18n/index.js';
import UiIcon from '../../UiIcon.vue';

const props = defineProps({
    /** The skills of the office as `GET skills` tells them. */
    library: { type: Array, required: true },
    /** `permissions` and `asks` of `GET studio/choices`. */
    choices: { type: Object, required: true },
});
const skills = defineModel({ type: Array, required: true });
const permissions = defineModel('permissions', { type: Array, required: true });

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.skills.${key}`, values);
const id = useId();
const nameOf = (one) => inLocale(one, 'name', locale.value);

const held = computed(() => skills.value.map((key) => props.library.find((one) => one.key === key) ?? { key, name: key, name_ar: key, ready: false, why: 'its_piece_is_not_there', said: null }));
const left = computed(() => props.library.filter(({ key, isGone }) => !isGone && !skills.value.includes(key))
    .map((one) => ({ value: one.key, label: one.ready ? nameOf(one) : word('notReady', { name: nameOf(one) }) }))
    .sort((one, other) => one.label.localeCompare(other.label, locale.value)));

const rights = computed(() => props.choices.permissions.map((one) => ({ value: one.key, label: nameOf(one) })));
/** What its skills read and its ceiling does not hold. */
const beyond = computed(() => [...new Set(skills.value.flatMap((key) => props.choices.asks[key] ?? []))].filter((key) => !permissions.value.includes(key)));
/** What its skills would say more with, and little or nothing without. */
const more = computed(() => [...new Set(skills.value.flatMap((key) => props.choices.more_with?.[key] ?? []))].filter((key) => !permissions.value.includes(key) && !beyond.value.includes(key)));
const inWords = (keys) => formatList(keys.map((key) => rights.value.find(({ value }) => value === key)?.label ?? key), locale.value);

const take = (key) => { if (key) skills.value = [...skills.value, key]; };
const drop = (key) => { skills.value = skills.value.filter((one) => one !== key); };
</script>

<template>
  <div class="skills">
    <ul v-if="held.length > 0" class="skills__held">
      <li v-for="one in held" :key="one.key">
        <span class="skills__words"><strong><bdi>{{ nameOf(one) }}</bdi></strong><span v-if="one.purpose">{{ inLocale(one, 'purpose', locale) }}</span><StateMark v-if="!one.ready" of="skill" :state="standingOf(one)" :why="saidIn(one.said, locale)" /></span>
        <button type="button" class="skills__drop" :aria-label="t('legal.form.remove', { name: nameOf(one) })" @click="drop(one.key)"><UiIcon name="close" :size="14" /></button>
      </li>
    </ul>
    <UiField :label="word('add')" :for-id="`${id}-add`"><UiSelect :id="`${id}-add`" model-value="" :options="left" :placeholder="word('choose')" @update:model-value="take" /></UiField>
    <div v-if="beyond.length > 0" class="skills__beyond" role="status">
      <p>{{ word('beyond', { rights: inWords(beyond) }) }}</p>
      <UiButton size="sm" @click="permissions = [...permissions, ...beyond]">{{ word('allow') }}</UiButton>
    </div>
    <div v-if="more.length > 0" class="skills__beyond skills__more" role="status">
      <p>{{ word('more', { rights: inWords(more) }) }}</p>
      <UiButton size="sm" @click="permissions = [...permissions, ...more]">{{ word('allowMore') }}</UiButton>
    </div>
    <FoldedPart :label="word('ceiling')" :says="tn('workforce.studio.skills.rights', permissions.length)">
      <p class="skills__note">{{ word('ceilingNote') }}</p>
      <PickSeveral :id="`${id}-rights`" v-model="permissions" :options="rights" />
    </FoldedPart>
  </div>
</template>

<style scoped>
.skills { display: grid; gap: var(--space-3); }
.skills__held { list-style: none; margin: 0; padding: 0; border: 1px solid var(--border); border-radius: var(--radius-md); }
.skills__held li { display: grid; grid-template-columns: minmax(0, 1fr) 40px; gap: var(--space-2); align-items: start; padding: var(--space-3) var(--space-4); border-block-end: 1px solid var(--border); }
.skills__held li:last-child { border-block-end: 0; }
.skills__words { display: grid; gap: var(--space-1); line-height: var(--leading-body); }
.skills__words > span:not(:last-child), .skills__words > strong + span { font-size: var(--type-1); color: var(--text-muted); }
.skills__drop { width: 40px; height: 40px; border: 0; border-radius: var(--radius-sm); background: none; color: var(--text-muted); font-size: var(--type-4); line-height: var(--leading-tight); cursor: pointer; }
.skills__drop:hover { background: var(--surface-sunken); color: var(--text); }
.skills__beyond { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); padding: var(--space-3) var(--space-4); border-radius: var(--radius-sm); background: var(--warning-tint); color: var(--warning-text); }
.skills__more { background: var(--surface-sunken); color: var(--text); }
.skills__beyond p { flex: 1 1 260px; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.skills__note { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
