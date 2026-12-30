<script setup>
/* One message in a list: from whom, the beginning of its words, and what it is about, which opens with one step. */
import { computed } from 'vue';
import MessageHead from './MessageHead.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import OpenableName from '../../OpenableName.vue';
import StateMark from '../shared/StateMark.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    message: { type: Object, required: true },
    /** On the page of what it is about, where that is said already. */
    own: { type: Boolean, default: false },
    /** In the list beside the open one, where the row itself is what is pressed. */
    listed: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.talk.message.${key}`, values);
const isNew = computed(() => props.message.in_your_inbox?.read_at === null);
const why = computed(() => (props.message.in_your_inbox && props.message.in_your_inbox.why !== 'to_you' ? word(`why.${props.message.in_your_inbox.why}`) : null));
const about = computed(() => props.message.about && (inLocale(props.message.about, 'title', locale.value) ?? word(`closedAbout.${props.message.about.kind}`)));
</script>

<template>
  <span v-if="listed" class="row" :class="{ 'row--new': isNew }">
    <span v-if="message.isElsewhere" class="row__words">{{ t('workforce.talk.pages.message') }}</span>
    <template v-else>
      <MessageHead :message="message" />
      <span class="row__words"><bdi>{{ message.words ?? word('wordsGone') }}</bdi></span>
      <span class="row__about"><strong v-if="isNew">{{ word('new') }}</strong><span v-if="why">{{ why }}</span><span>{{ word('about') }}{{ ' ' }}<bdi>{{ about }}</bdi></span><StateMark v-if="message.asked?.stage" of="order" :state="message.asked.stage" /><span v-if="message.withheld > 0">{{ isolateFigures(tn('workforce.talk.refs.withheld', message.withheld)) }}</span></span>
    </template>
  </span>
  <li v-else class="line" :class="{ 'line--new': isNew }">
    <MessageHead :message="message" />
    <p class="line__words"><OpenableLink :to="`/workforce/messages/${message.id}`"><span class="line__cut"><bdi>{{ message.words ?? word('wordsGone') }}</bdi></span></OpenableLink></p>
    <p class="line__about">
      <strong v-if="isNew">{{ word('new') }}</strong>
      <span v-if="why">{{ why }}</span>
      <span v-if="!own">{{ word('about') }}{{ ' ' }}<OpenableName :to="message.about.to ?? null"><bdi>{{ about }}</bdi></OpenableName></span>
      <StateMark v-if="message.asked?.stage" of="order" :state="message.asked.stage" />
      <span v-if="message.withheld > 0">{{ isolateFigures(tn('workforce.talk.refs.withheld', message.withheld)) }}</span>
    </p>
  </li>
</template>

<style scoped>
.row { display: grid; gap: var(--space-2); inline-size: 100%; text-align: start; }
.row__words { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; font-size: var(--type-2); line-height: var(--leading-body); }
.row--new .row__words { font-size: var(--type-3); font-weight: var(--weight-name); }
.row__about { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.row__about strong { padding-inline: var(--space-2); border-radius: var(--corner-pill); background: var(--lime); color: var(--lime-on); font-weight: var(--weight-name); }
.line { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-1); padding: var(--space-4) 0; }
.line p { margin: 0; }
.line__words { font-size: var(--type-2); line-height: var(--leading-body); }
.line__words a { color: var(--text); text-decoration: none; }
.line__words a:hover, .line__words a:focus-visible { text-decoration: underline; }
.line__cut { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow-wrap: anywhere; }
.line--new .line__words { font-weight: 500; }
.line__about { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
.line__about strong { color: var(--brand-ink); }
</style>
