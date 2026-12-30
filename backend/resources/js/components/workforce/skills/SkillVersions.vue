<script setup>
/*
 * What was looked at before a skill was put on: its contract, checked now, the tests every skill is held by, and
 * its versions with who reviewed each. A skill nobody has looked at yet has none, and that is said.
 */
import { computed } from 'vue';
import RowList from '../../legal/RowList.vue';
import SaidLines from '../../strategy/SaidLines.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime, formatList } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Of the library: `{ version, tests, check, versions, needs_a_review }`. */
    skill: { type: Object, required: true },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.skills.versions.${key}`, values);
const at = (moment) => formatDateTime(moment, locale.value);
const tests = computed(() => formatList(props.skill.tests.map((one) => word(`tests.${one}`)), locale.value));
const rows = computed(() => props.skill.versions.map((one) => ({
    key: one.version, name: word('version', { n: one.version }), state: word(one.on ? 'on' : 'notOn'), tone: one.on ? 'positive' : 'neutral',
    about: [
        one.reviewed_at === null ? null : one.reviewed_by === null ? word('reviewedAt', { when: at(one.reviewed_at) }) : word('reviewedBy', { who: asWritten(one.reviewed_by), when: at(one.reviewed_at) }),
        one.reviewed_at === null && one.checked_at !== null ? word(props.skill.needs_a_review ? 'checkedOnly' : 'checked', { when: at(one.checked_at) }) : null,
        one.off_because === null ? null : word('offBecause'),
    ],
    quote: one.off_because ?? one.note,
})));
</script>

<template>
  <div class="versions">
    <SaidLines v-if="!skill.check.passed" tone="danger" :title="word('found')" :said="skill.check.found" />
    <p v-else>{{ word('passed') }}</p>
    <p>{{ word('tested', { tests }) }}</p>
    <RowList v-if="rows.length > 0" bare :rows="rows" />
    <p v-else>{{ word('none') }}</p>
  </div>
</template>

<style scoped>
.versions { line-height: var(--leading-body); }
.versions > p { margin: 0 0 var(--space-2); }
</style>
