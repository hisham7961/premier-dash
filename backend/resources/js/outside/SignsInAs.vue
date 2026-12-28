<script setup>
/* The name somebody signs in with, and the way to the sign-in page once they can. */
import { say } from './language.js';

defineProps({
    name: { type: String, default: null },
    go: { type: Boolean, default: false },
});
</script>

<template>
  <dl class="who">
    <dt>{{ say('invitation.signsInAs') }}</dt>
    <dd><bdi>{{ name }}</bdi></dd>
  </dl>
  <a v-if="go" id="sign-in" class="go" href="/login">{{ say('invitation.signIn') }}</a>
</template>

<style scoped>
.who { display: grid; gap: var(--space-1); margin: 0; }
.who dt { color: var(--text-3); font-size: var(--type-1); font-weight: 400; }
.who dd { margin: 0; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
/* The one act that is left, and it is a page: a link with the look of the button. */
.go {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 52px;
    padding-inline: var(--space-5);
    border-radius: var(--corner-pill);
    background: var(--signal);
    color: var(--on-signal);
    font-weight: var(--weight-name);
    text-decoration: none;
}
.go:hover { background: color-mix(in srgb, var(--signal) 86%, var(--bone)); }
</style>
