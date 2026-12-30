/*
 * Which language is being read, and nothing of what is said in it.
 *
 * It stands apart from the dictionaries so that a part used outside the shell as well (a box to
 * type in, which writes a day as the language writes it) does not bring a megabyte of words with it.
 */
import { reactive } from 'vue';
import { chosenLocale, LOCALE_KEY, opening } from './opening.js';

export { chosenLocale, LOCALE_KEY, opening };

export const state = reactive({ locale: opening() });
