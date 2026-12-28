<script setup>
/*
 * What presses in the control tower of each company, on a dashboard that is about something else. It says and it
 * opens; whatever has to be done is done in the center. What is not known is said beside "nothing presses".
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import ResourceState from '../../ResourceState.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { strategy } from '../../../api/strategy.js';
import { useI18n } from '../../../i18n/index.js';
import { useResource } from '../../../composables/useResource.js';

const props = defineProps({
    /** The companies the dashboard is about, as the server held them against this reader. */
    companies: { type: Array, required: true },
});

const { t, tn, locale } = useI18n();
const word = (key) => t(`strategy.office.widget.${key}`);
const read = useResource((signal) => strategy.get({ kind: 'center' }, '/pressing', { companies: props.companies }, signal), { immediate: true });
const answer = computed(() => read.data.value?.data ?? null);
const calm = ({ not_known: notKnown }) => (notKnown > 0 ? tn('strategy.office.widget.calmButUnknown', notKnown) : word('calm'));
</script>

<template>
  <ResourceState :resource="read" :rows="3">
    <div v-if="answer" class="short">
      <p v-if="answer.companies.length === 0" class="short__quiet">{{ word('none') }}</p>
      <section v-for="one in answer.companies" :key="one.company.id">
        <h4><OpenableLink :to="one.link"><bdi>{{ inLocale(one.company, 'name', locale) }}</bdi></OpenableLink></h4>
        <p v-if="one.state === 'failed'" class="short__quiet">{{ word('failed') }}</p>
        <ul v-else-if="one.cards.length > 0">
          <li v-for="card in one.cards" :key="card.key">
            <OpenableLink v-if="card.link" :to="card.link">{{ sentenceOf(card.title, locale) }}</OpenableLink>
            <span v-else>{{ sentenceOf(card.title, locale) }}</span>
            <span class="short__quiet">{{ isolateFigures(sentenceOf(card.said, locale)) }}</span>
          </li>
        </ul>
        <p v-else class="short__quiet">{{ isolateFigures(calm(one)) }}</p>
        <p v-if="one.count > one.cards.length" class="short__quiet">{{ isolateFigures(tn('strategy.office.widget.more', one.count - one.cards.length)) }}</p>
      </section>
      <p v-if="answer.more > 0" class="short__quiet">{{ isolateFigures(tn('strategy.office.widget.moreCompanies', answer.more)) }}</p>
      <p v-if="answer.left_out > 0" class="short__quiet">{{ isolateFigures(tn('strategy.office.widget.leftOut', answer.left_out)) }}</p>
    </div>
  </ResourceState>
</template>

<style scoped>
.short { display: grid; gap: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.short h4 { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: 500; }
.short ul { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.short li { display: grid; }
.short a { color: var(--text); text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 0.3em; }
.short p { margin: 0; }
.short__quiet { color: var(--text-3); }
</style>
