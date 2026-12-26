/* What is in view in the strategic center: `centerInView.js` says how. A brand, an activity or a market belongs to one company. */
import { defineStore } from 'pinia';
import { strategy as api } from '../api/strategy.js';
import * as filters from '../lib/strategy/filters.js';
import { centerInView } from './centerInView.js';

export const useStrategyStore = defineStore('strategy', centerInView({ keptAs: 'premier.strategy', ask: api.companies, filters }));
