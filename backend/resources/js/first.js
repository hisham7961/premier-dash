/*
 * What is asked for before the program itself has arrived: the words of the language this window opens in. It is a file of its own in
 * the head of the page, so that they come beside the program and not after it.
 */
import './boot.js';
import { opening } from './i18n/opening.js';
import { spokenIn, wordsOf } from './i18n/words.js';

// What does not arrive is asked for again by whoever waits for it.
wordsOf(spokenIn(opening())).catch(() => {});
