<script setup>
import { ref, defineAsyncComponent, h } from 'vue';
import { L } from './figures.js';
import HueDefs from '../../backend/resources/js/components/charts/HueDefs.vue';
const parts = import.meta.glob('./parts/*.vue', { eager: true });
const only = (location.hash.split('&')[1] ?? '').split(',').filter(Boolean);
const sections = Object.entries(parts).map(([path, part]) => ({ id: path.replace(/^.*\/\d*-?|\.vue$/g, ''), part: part.default, title: part.title ?? path })).filter(({ id }) => only.length === 0 || only.includes(id));
const looks = ['ar-dark', 'ar-light', 'en-dark', 'en-light'];
</script>

<template>
  <main class="g">
    <HueDefs />
    <header class="g__top"><h1>{{ L('معرض الرسوم والحركة', 'Drawings and movement') }}</h1><span>{{ L('أرقام مخترعة', 'Invented figures') }}</span><a v-for="look in looks" :key="look" :href="`#${look}`">{{ look }}</a></header>
    <section v-for="one in sections" :id="one.id" :key="one.id"><h2>{{ one.id }}</h2><component :is="one.part" /></section>
  </main>
</template>
