<script setup>
/*
 * Operations that wait for a person, oldest first, under the reason each group of them waits for.
 *
 * It stands in a piece of the page and has no ground of its own. One button to a row. What can be answered is a choice with consequences, and it is made in the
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
    /** The key of a reason that stands beside this list already. */
    told: { type: String, default: null },
    /** It stands in a narrow piece, so that each row is one column. */
    narrow: { type: Boolean, default: false },
});
const emit = defineEmits(['answer', 'ask']);

const { t, locale } = useI18n();
const { next, pick, operation, word } = useGuardrailWords();

const groups = computed(() => byReason(props.holds));
const at = (moment) => formatDateTime(moment, locale.value);
</script>

<template>
  <div class="waiting" :class="{ 'waiting--narrow': narrow }">
    <section v-for="group in groups" :key="group.key" class="waiting__group">
      <header v-if="group.key !== told">
        <h4>{{ operation(group.operation) }}</h4>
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
.waiting { display: grid; gap: var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); }
.waiting h4, .waiting p { margin: 0; overflow-wrap: anywhere; }
.waiting h4 { font-size: var(--type-2); font-weight: var(--weight-name); }
.waiting header { margin-block-end: var(--space-2); }
.waiting header p { max-width: 60ch; color: var(--text-2); }
.waiting ul { margin: 0; padding: 0; list-style: none; }
.waiting li { display: grid; grid-template-columns: minmax(0, 3fr) minmax(0, 4fr) auto; align-items: center; gap: var(--space-1) var(--space-4); padding-block: var(--space-3); color: var(--text-2); }
.waiting li + li { border-block-start: 1px solid var(--line); }
.waiting__name { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); text-decoration: none; }
.waiting__name:hover { text-decoration: underline; text-underline-offset: 4px; }
.waiting__act { display: grid; justify-items: end; gap: var(--space-1); max-width: 15rem; text-align: end; }
.waiting--narrow li { grid-template-columns: minmax(0, 1fr) auto; }
.waiting--narrow .waiting__who { grid-column: 1; }
.waiting--narrow .waiting__act { grid-column: 2; grid-row: 1 / span 2; }
@media (max-width: 760px) {
    .waiting li, .waiting--narrow li { grid-template-columns: minmax(0, 1fr); }
    .waiting .waiting__act { grid-column: 1; grid-row: auto; justify-items: start; max-width: none; margin-block-start: var(--space-1); text-align: start; }
}
</style>
