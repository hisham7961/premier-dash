/* What is in view in the connectivity center: `centerInView.js` says how. */
import { defineStore } from 'pinia';
import { enterprise as api } from '../api/enterprise.js';
import * as filters from '../lib/enterprise/filters.js';
import { centerInView } from './centerInView.js';

export const useEnterpriseStore = defineStore('enterprise', centerInView({ keptAs: 'premier.enterprise', ask: api.center, filters }));
