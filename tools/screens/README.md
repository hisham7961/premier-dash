# Screen checks

How the web dashboard's screens were verified: rendered by the real application, under the
real Content-Security-Policy, with the API answered from `fixtures/`, then photographed and
the browser console read.

This is deliberately a tool rather than a test suite. It asserts nothing, because the faults
it is for are not assertable without a human looking: a panel that renders blank, a chart
drawn behind its own label, a Latin number running the wrong way inside an Arabic sentence. It
does fail the process when the console reported an error, which is the one part a machine can
judge.

```bash
cd backend
npm run build
php artisan serve --port=8099 &

node ../tools/screens/shoot.mjs \
  '["dashboard","/"]' \
  '["sales","/sales"]' \
  '["finance","/finance"]' \
  '["inventory","/inventory"]' \
  '["notifications","/notifications"]' \
  '["dashboard-en","/",{"locale":"en"}]' \
  '["dashboard-phone","/",{"viewport":{"width":414,"height":1200}}]' \
  '["tax-settings-ar","/admin/tax"]' \
  '["tax-settings-en-dark","/admin/tax",{"locale":"en","theme":"dark"}]'
```

Pictures land in `tools/screens/shots/`, which is not committed. `SHOT_DIR` moves them,
`SHOT_BASE` points at a different server, and `PLAYWRIGHT_PATH` names a Playwright that
`import` cannot find on its own.

## The fixtures

Captured from this application's own API running against the generated demo dataset
(`php artisan premier:generate-demo`), then trimmed. They contain no real business data and no real
person: the signed-in account in `me.json` is `owner@example.test`.

Most are not kept in step with the API automatically. `OpenApiDocumentTest` guards the
document and the backend tests guard the responses, but neither notices a captured payload
that has fallen behind the code it was captured from. One had: `analytics-metrics.json` sat
at 43 metrics while the registry held 48, and three money figures still carried the labels
they had before the two financial engines were made to name their basis. Two mobile
assertions passed against that snapshot while the application said something else.

So that one file now has a test of its own — `Tests\Architecture\ScreenFixtureDriftTest`,
which fails on a single changed label — and a command that derives it from the registry
rather than from a running server:

```bash
cd backend && php artisan premier:metrics-fixture \
  | python3 -m json.tool > ../tools/screens/fixtures/analytics-metrics.json
```

`tax-settings.json` and `tax-consistency.json` have a test of their own for a different
reason: they could not be captured from a server at all. `premier:generate-demo` produces no
`account.tax` records — every database in this environment reports zero rows in `taxes` — so a
demo server would have photographed an empty tax settings screen. They are captured from the
real controller instead, over a ledger seeded in `Tests\Feature\Tax\TaxScreenFixtureTest`,
which also fails when either file stops matching the shape the API answers with:

```bash
cd backend && CAPTURE_SCREEN_FIXTURES=1 php artisan test --filter=TaxScreenFixtureTest
```

For the rest, if a screen renders oddly here after an API change, re-capture rather than
edit by hand:

```bash
curl -s -H "Authorization: Bearer $TOKEN" http://127.0.0.1:8099/api/v1/dashboard \
  | python3 -m json.tool > tools/screens/fixtures/dashboard.json
```

Nothing in `fixtures/` is reachable from the application. The interception lives entirely in
`shoot.mjs`, so there is no path by which one of these files can be served as real data —
which is the only reason captured payloads are safe to keep in the repository at all.
