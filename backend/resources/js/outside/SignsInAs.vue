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
        <dt class="t-label">{{ say('invitation.signsInAs') }}</dt>
        <dd><bdi>{{ name }}</bdi></dd>
    </dl>
    <a v-if="go" id="sign-in" class="go" href="/login">{{ say('invitation.signIn') }}</a>
</template>

<style scoped>
.who {
    margin: 0;
    padding: var(--space-3) var(--space-4);
    border-radius: var(--radius-md);
    background: var(--surface-sunken);
}
.who dt {
    color: var(--text-muted);
}
.who dd {
    margin: var(--space-1) 0 0;
    font-weight: 500;
    overflow-wrap: anywhere;
}
.go {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 40px;
    padding-inline: var(--space-4);
    border-radius: var(--radius-md);
    background: var(--brand-fill);
    color: var(--text-on-brand);
    font-weight: 500;
    text-decoration: none;
}
.go:hover {
    background: var(--brand-fill-hover);
}
</style>
