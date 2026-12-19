import json, os, re, collections, cluster

# Refuter batches: name -> list of cluster keys, or ('OTHER', predicate)
ENG_IDS = {
 'saved-filters-table-and-model-are-entirely-dead',
 'dead-config-and-an-env-var-the-production-template-advertises-that-nothing-reads',
 'lar-dashboard-company-eager-load-names-a-missing-column',
 'lar-shared-dashboard-record-routes-name-another-odoo-account',
 'lar-push-notification-skips-the-company-re-authorisation',
 'lar-saved-analysis-routes-do-not-check-the-row-kind',
 'the-published-queries-column-is-the-warm-count-presented-beside-the-cold-timings',
 'money-through-a-float-in-the-http-layer-outside-the-architecture-guard',
 'analytics-metrics-fetched-twice-per-page-load',
 'voice-duration-bound-depends-on-the-client-volunteering-it',
 'language-switch-does-not-persist',
 'fourth-read-only-layer-is-a-diagnostic-not-an-enforcement-layer-and-is-untested',
}

def batches(rows):
    by = collections.defaultdict(list)
    for f in rows:
        by[cluster.bucket(f)].append(f)

    def take(key, pred=None):
        out = [f for f in by[key] if pred is None or pred(f)]
        return out

    money = sorted(by['MONEY'], key=lambda f: f['id'])
    authz = sorted(by['AUTHZ'], key=lambda f: f['id'])
    other = by['OTHER']

    b = {
      'ident':      by['IDENT'],
      'money-rates':  [f for f in money if any(k in (f['id'] or '') for k in ('convert','rate','currency','precision','reciprocal','translated','monetary','stale'))],
      'money-agg':    [f for f in money if not any(k in (f['id'] or '') for k in ('convert','rate','currency','precision','reciprocal','translated','monetary','stale'))],
      'accounting': by['ACCTG'],
      'tax-reports': by['TAX'] + by['REPORTS'],
      'inventory':  by['INVENTORY'],
      'subscriptions': by['SUBS'],
      'sync-runner':  [f for f in by['SYNC'] if re.search(r'cycle|keyset|cursor|mapper|sync-error|step|lane|resume|skipped|completeness|retention|horizon|worker|queue', (f['id'] or ''), re.I)],
      'odoo-contract': [f for f in by['SYNC'] if not re.search(r'cycle|keyset|cursor|mapper|sync-error|step|lane|resume|skipped|completeness|retention|horizon|worker|queue', (f['id'] or ''), re.I)],
      'authz-gates':  authz[:len(authz)//2],
      'authz-scope':  authz[len(authz)//2:],
      'ai-privacy': by['AIPRIV'],
      'ai-architecture': by['AIARCH'],
      'forecasting': by['FORECAST'],
      'web':        by['WEB'],
      'mobile':     by['MOBILE'],
      'engineering': [f for f in other if f['id'] in ENG_IDS],
      'tests-vacuity': [f for f in other if f['id'] not in ENG_IDS and re.search(r'test|vacu|untested|unmeasured|exercise|claims-a-self|no-caller|passes-after|binds-a-card', (f['id'] or ''), re.I)],
      'docs-accuracy': [f for f in other if f['id'] not in ENG_IDS and not re.search(r'test|vacu|untested|unmeasured|exercise|claims-a-self|no-caller|passes-after|binds-a-card', (f['id'] or ''), re.I)],
    }
    return b

if __name__ == '__main__':
    rows = json.load(open('findings.json'))
    b = batches(rows)
    os.makedirs('batches', exist_ok=True)
    total = 0
    for k, v in b.items():
        json.dump(v, open(f'batches/{k}.json','w'), indent=1)
        total += len(v)
        sev = collections.Counter(x['severity'] for x in v)
        print(f"{k:18s} {len(v):3d}  {dict(sorted(sev.items()))}")
    print('total routed:', total, 'of', len(rows))
