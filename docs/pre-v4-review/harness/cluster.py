import json, os, re, collections

RULES = [
 ('IDENT',      r'identity|counterparty|partner|category-dimension|subscribed-customers|product-category-budget|collapses|merges-two|namespaced'),
 ('MONEY',      r'money-figures|cash-position|convert|conversion|rate|currency|precision|margin|gross|net-profit|balances-translated|reciprocal|monetary'),
 ('ACCTG',      r'collections|credit-note|ageing|receivab|payab|ledger|intercompany|transfer|reconcil|journal|invoice-state|move-state|residual'),
 ('TAX',        r'^tax-|tax-basis|tax-switch|tax-inclusive|taxable|purchase-cost-claims|credit-notes-ignore-the-tax'),
 ('INVENTORY',  r'^INV-|reorder|stock|lot|quantity-on-hand|packaging|abc|valuation|warehouse'),
 ('SUBS',       r'churn|cohort|subscription|recurring|mrr|arpa|arr|renewal|retention|observed-book|observation'),
 ('SYNC',       r'keyset|cursor|mapper|sync|cycle|404|model-not-installed|capability|check-access|fallback-rung|freshness|never-synced'),
 ('AUTHZ',      r'^sec-|permission|scope|admin|sidenav|router-meta|notification-detectors|sign-out|sign-in|403|company-scope|default-company'),
 ('AIPRIV',     r'minimis|tokenis|ceiling|withheld|unmasked|privacy|memory|redact|corpus|grounding|scale-words|invented-reference'),
 ('AIARCH',     r'benchmark|budget-never|paid-turn|artefact|tool-|orchestr|answerer|agent|ask-panel|figures-stated'),
 ('FORECAST',   r'season|anomaly|projection|forecast|baseline|demand-rate|trend|growth-chart|snapshot-ratio'),
 ('REPORTS',    r'report-export|export-and|scheduled|queued-report|provenance|dashboard-builder|donut|widget'),
 ('WEB',        r'^web-|vue|datatable|filter-store|sidenav|page-scrolls|coverage-tab|control-centre|chart-and-bucket'),
 ('MOBILE',     r'^flt-|handset|phone|filter-sheet|mobile'),
]

def bucket(f):
    hay = ' '.join([f['id'] or '', f['subsystem'] or '', ' '.join(f['files'])]).lower()
    for name, pat in RULES:
        if re.search(pat, hay, re.I):
            return name
    return 'OTHER'

if __name__ == '__main__':
    rows = json.load(open('findings.json'))
    by = collections.defaultdict(list)
    for f in rows:
        by[bucket(f)].append(f)
    for k in sorted(by, key=lambda k: -len(by[k])):
        sev = collections.Counter(x['severity'] for x in by[k])
        print(f"{k:10s} {len(by[k]):3d}  {dict(sev)}")
    json.dump({k: v for k, v in by.items()}, open('clusters.json','w'), indent=1)
