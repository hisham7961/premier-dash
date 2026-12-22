<script setup>
/*
 * Operations that wait for a person, oldest first, under the reason each group of them waits for.
 *
 * One button to a row. What can be answered is a choice with consequences, and it is made in the
 * dialog, where each choice says what it does.
 */
import { computed } from 'vue';
import UiButton from '../../UiButton.vue';
import { answersTo, byReason } from '../../../lib/guardrails.js';
import { isolateFigures } from '../../figureText.js';
import { formatDateTime } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useGuardrailWords } from '../../../composables/useGuardrailWords.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    holds: { type: Array, required: true },
    /** Name the legal entity in each row: these are not all about the one the page is on. */
    named: { type: Boolean, default: false },
    /** This reader may put a hold in front of more people. */
    mayAsk: { type: Boolean, default: false },
    /** The hold that is being passed on now. */
    asking: { type: Number, default: null },
});
const emit = defineEmits(['answer', 'ask']);

const { t, locale } = useI18n();
const { pick, operation, word } = useGuardrailWords();

const groups = computed(() => byReason(props.holds));
const at = (moment) => formatDateTime(moment, locale.value);

/** What happens to it next if nobody answers. */
function next(hold) {
    if (hold.escalated) return t('legal.guardrail.escalated');
    if (!hold.escalates_at) return null;

    return t(new Date(hold.escalates_at) > new Date() ? 'legal.guardrail.escalates' : 'legal.guardrail.escalatesLate', { at: at(hold.escalates_at) });
}
</script>

<template>
  <div class="waiting">
    <section v-for="group in groups" :key="group.key" class="waiting__group">
      <header>
        <h3>{{ operation(group.operation) }}</h3>
        <p>{{ isolateFigures(pick(group)) }}</p>
      </header>
      <ul>
        <li v-for="hold in group.holds" :key="hold.id">
          <div class="waiting__what">
            <router-link :to="{ name: 'legal.guardrail-decision', params: { decision: hold.id } }" class="waiting__name">{{ pick(hold.what) || operation(hold.operation) }}</router-link>
            <p v-if="named"><bdi>{{ inLocale(hold.entity, 'name', locale) }}</bdi></p>
          </div>
          <div class="waiting__who">
            <p><bdi>{{ hold.actor?.name ?? word('made_by', hold.made_by) }}</bdi></p>
            <p>{{ isolateFigures(t('legal.guardrail.since', { at: at(hold.decided_at) })) }}</p>
            <p v-if="next(hold)">{{ isolateFigures(next(hold)) }}</p>
          </div>
          <div class="waiting__act">
            <UiButton v-if="answersTo(hold).length > 0" size="sm" variant="secondary" @click="emit('answer', hold)">{{ t('legal.guardrail.answer') }}</UiButton>
            <template v-else>
              <p v-if="hold.may.own">{{ t('legal.guardrail.yourOwn') }}</p>
              <UiButton v-if="mayAsk && !hold.escalated" size="sm" variant="ghost" :loading="asking === hold.id" @click="emit('ask', hold)">{{ t('legal.guardrail.askMore') }}</UiButton>
            </template>
          </div>
        </li>
      </ul>
    </section>
  </div>
</template>

<style scoped>
.waiting { display: grid; gap: 12px; }
.waiting__group {
    overflow: hidden;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
}
.waiting header { padding: 12px 16px; background: var(--surface-sunken); border-block-end: 1px solid var(--border); }
.waiting h3 { margin: 0; font-size: 14px; font-weight: 600; color: var(--text); }
.waiting header p { margin: 2px 0 0; font-size: 13.5px; line-height: 1.8; color: var(--text-muted); overflow-wrap: anywhere; }
.waiting ul { margin: 0; padding: 0; list-style: none; }
.waiting li {
    display: grid;
    grid-template-columns: minmax(0, 3fr) minmax(0, 3fr) auto;
    align-items: center;
    gap: 6px 20px;
    padding: 12px 16px;
    font-size: 13.5px;
    line-height: 1.7;
    color: var(--text-muted);
}
.waiting li + li { border-block-start: 1px solid var(--border); }
.waiting li p { margin: 0; overflow-wrap: anywhere; }
.waiting__name { font-size: 14.5px; font-weight: 600; color: var(--text); text-decoration: none; }
.waiting__name:hover { color: var(--brand-ink); text-decoration: underline; }
.waiting__act { display: grid; justify-items: end; gap: 4px; max-width: 15rem; text-align: end; }
@media (max-width: 760px) {
    .waiting li { grid-template-columns: minmax(0, 1fr); }
    .waiting__act { justify-items: stretch; max-width: none; margin-block-start: 4px; text-align: start; }
}
</style>
