#!/usr/bin/env python3
"""longer.py SCRIPT…   gives the workflow of a lane that runs already as many hands as its piece needs, and changes no word that a worker was told:
- a piece goes on being built as long as every hand-in closes a page (before, four parts more than it began with, and the rest was left to those who mend);
- its judges go on until every page was come to, and what no judge came to is named and not passed over;
- the last judge hands on what was not come to, as the first ones do.
- mending and closing go from hand to hand up to seven times (three before; the closing of a big piece needs more: 1,000 lines of `ml0` wanted a reason), and end where two hands in a row closed no page.
Stop the lane when a hand-in has come (TaskStop), run this on its w-NAME.js, then go on: Workflow({scriptPath, resumeFromRunId}); what is done is not done again.
design-wave.js has the same since 31 December. A script that has it already is left as it is."""
import sys
PAIRS = [
    ("const parts = [...(P.parts ?? [])], MOST = parts.length + 4\n",
     "const parts = [...(P.parts ?? [])], MOST = parts.length + 16\n  let idle = 0 // Hand-ins that closed no page: three of them, and the rest goes to those who mend.\n"),
    ("    if (one.untouched.length > 0 && parts.length < MOST) parts.splice(",
     "    if (one.pages.length === 0) idle += 1\n    if (one.untouched.length > 0 && parts.length < MOST && idle < 3) parts.splice("),
    ("benches = [...(P.judge ?? [])], SEATS = benches.length + 2\n", "benches = [...(P.judge ?? [])], SEATS = benches.length + 7\n"),
    ("    if (said.untouched.length > 0 && benches.length < SEATS) benches.push({ pages: said.untouched.join(', '), say: one.say })\n",
     "    if (said.untouched.length > 0 && benches.length < SEATS) benches.push({ pages: said.untouched.join(', '), say: one.say })\n    else left.push(...said.untouched.map((page) => `${page}: no judge has come to it yet`))\n"),
    ("  const judged = [], benches",
     "  // The last look goes from hand to hand as well, until every page was come to.\n  const judgeRest = async (pages, say) => {\n    let all = null, rest = pages\n    for (let n = 1; n <= 6; n++) {\n      const said = await judge(rest, say, true)\n      if (!said) return all\n      all = all ? { ...said, passed: [...all.passed, ...said.passed], mended: [...all.mended, ...said.mended], back: [...all.back, ...said.back], everywhere: [...all.everywhere, ...said.everywhere], runs: [...new Set([...all.runs, ...said.runs])].slice(-10) } : said\n      if (said.untouched.length === 0) return all\n      rest = said.untouched.join(', ')\n    }\n    return all\n  }\n  const judged = [], benches"),
    ("      last = await judge(again.length > 0 ? [...new Set(again)].join(', ') : 'none was changed', ", "      last = await judgeRest(again.length > 0 ? [...new Set(again)].join(', ') : 'none was changed', "),
]
HANDS = [
    ("    let all = null, rest = ''\n    for (let n = 1; n <= 3; n++) {\n      const said = await agent(", "    let all = null, rest = '', none = 0\n    for (let n = 1; n <= 7; n++) {\n      const said = await agent("),
    ("...said.left] }\n      if (said.untouched.length === 0) return all\n", "...said.left] }\n      none = said.pages.length === 0 ? none + 1 : 0\n      if (said.untouched.length === 0 || none === 2) return { ...all, left: [...all.left, ...said.untouched] }\n"),
]
for path in sys.argv[1:]:
    s = open(path, encoding='utf8').read()
    if all(s.count(old) == 1 for old, _ in HANDS):
        for old, new in HANDS: s = s.replace(old, new)
        open(path, 'w', encoding='utf8').write(s); print(path, 'mends and closes in up to seven hands')
    elif 'none === 2' not in s: print(path, 'MENDS AND CLOSES AS BEFORE: it says it otherwise')
    if 'judgeRest' in s: print(path, 'has it already'); continue
    missing = [old[:70] for old, _ in PAIRS if s.count(old) != 1]
    if missing: print(path, 'IS LEFT AS IT IS, for these stand in it otherwise:', *missing, sep='\n  '); continue
    for old, new in PAIRS: s = s.replace(old, new)
    # The call of the last judge ended with `, true)`, which judgeRest says itself.
    at = s.index('last = await judgeRest('); end = s.index(', true)\n', at); s = s[:end] + ')\n' + s[end + len(', true)\n'):]
    open(path, 'w', encoding='utf8').write(s); print(path, 'goes on until every page is built and judged')
