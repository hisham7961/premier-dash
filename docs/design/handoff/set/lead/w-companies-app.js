export const meta = {
  name: 'design-lane-companies-app',
  description: 'The companies, the borders and what is written about the connected companies, in the app of Premier Dash, one piece after another: each built in short parts one after another in its own tree, judged by others with the pictures in hand, mended, judged again',
  phases: [
    { title: 'Build', detail: 'six to ten pages a designer, each to its end, handed over and proven on GitHub' },
    { title: 'Judge', detail: 'somebody who did not build them, page by page, with the pictures in hand' },
    { title: 'Mend', detail: 'what was sent back is thought again; what the proofs name is put back or gets its reason' },
    { title: 'Judge again', detail: 'only what was sent back, and the reasons written since' },
  ],
}
const { lanes, pieces } = {
 "lanes": [
  [
   "phone"
  ]
 ],
 "pieces": [
  {
   "key": "ml3",
   "center": "legal",
   "port": 8536,
   "title": "the app: the companies, their papers and their contracts (30 screens)",
   "say": "Read docs/design/handoff/pieces/_phone.md and docs/design/handoff/pieces/ml3.md first. The web of these pages is of `dl3`. The companies, their days and their books stand (`notes/ml3.md`).",
   "runs": [
    "52870284097",
    "52866154983"
   ],
   "phone": true,
   "left": [
    "still as before inside the pages of a company: `MonthsPanel`, `BooksPanel`, `HandPanel`, `CompletePanel`, `MonthEvidence`, `StatementsPanel`, `BooksRightsPart`, `EntrySheet`, `BankRequests`, `BooksFootprint`, `DividendsPanel`; in the violet block of a company that is not on Odoo the amounts are hard to read",
    "a licence that ends after 409 days has the amber of one that ends after 25, as the server sends no limit: the first of them alone has the colour"
   ],
   "parts": [
    {
     "pages": "EntityAccessScreen, EntityFileScreen, RelatedPartiesScreen, RelatedPartyScreen, OnboardingScreen, OnboardingStepsScreen",
     "say": "They are thought anew. What the one before you had open is committed in your tree already (`git log -3 --stat`); it was never tested as a whole, so begin with `near.mjs` or `near-phone.py` over it. With them four files of tests (`legal_cross_border_test`, `legal_entity_access_test`, `legal_entity_file_test`, `legal_onboarding_test`). See the six through to their end, then the panels named as still as before, which stand in the pages of the parts before you."
    },
    {
     "pages": "DocumentsScreen, DocumentScreen, RecordPage, DecisionScreen, LetterScreen, WritingScreen, CorrespondenceScreen",
     "say": ""
    },
    {
     "pages": "AgreementsScreen, AgreementScreen, ContractTextsScreen, ContractTextScreen, ContractWritingScreen, RedactedCopyScreen, DataRoomsScreen, DataRoomScreen",
     "say": ""
    }
   ],
   "judge": [
    {
     "pages": "EntitiesScreen, EntitiesComparedScreen, CompaniesScreen, CompanyPage, CompanyDayScreen, CompanyLifeScreen, CompanyPartScreen, BookScreen, MonthScreen, EntityAccessScreen, EntityFileScreen, RelatedPartiesScreen, RelatedPartyScreen, OnboardingScreen, OnboardingStepsScreen",
     "say": ""
    },
    {
     "pages": "DocumentsScreen, DocumentScreen, RecordPage, DecisionScreen, LetterScreen, WritingScreen, CorrespondenceScreen, AgreementsScreen, AgreementScreen, ContractTextsScreen, ContractTextScreen, ContractWritingScreen, RedactedCopyScreen, DataRoomsScreen, DataRoomScreen",
     "say": ""
    }
   ]
  },
  {
   "key": "ml4",
   "center": "legal",
   "port": 8537,
   "title": "the app: products, borders and the advisers (23 screens)",
   "say": "Read docs/design/handoff/pieces/_phone.md and docs/design/handoff/pieces/ml4.md first. The web of these pages is of `dl4`.",
   "phone": true,
   "parts": [
    {
     "pages": "ProductsScreen, ProductFileScreen, ProductMakersScreen, ProductMarketsScreen, ProductReportsScreen, ProductReportScreen, ProductRecallsScreen, ProductRecallScreen",
     "say": ""
    },
    {
     "pages": "CrossBorderScreen, CrossingScreen, ExpansionScreen, ExpansionStudyScreen, ExpansionSubjectScreen",
     "say": ""
    },
    {
     "pages": "AdvisersScreen, AdviserScreen, EngagementScreen, PackScreen, ReviewScreen, RequestScreen",
     "say": ""
    },
    {
     "pages": "PortalScreen, PortalRoomScreen, PortalPartScreen, PortalReportsScreen",
     "say": ""
    }
   ],
   "judge": [
    {
     "pages": "ProductsScreen, ProductFileScreen, ProductMakersScreen, ProductMarketsScreen, ProductReportsScreen, ProductReportScreen, ProductRecallsScreen, ProductRecallScreen, CrossBorderScreen, CrossingScreen, ExpansionScreen, ExpansionStudyScreen, ExpansionSubjectScreen",
     "say": ""
    },
    {
     "pages": "AdvisersScreen, AdviserScreen, EngagementScreen, PackScreen, ReviewScreen, RequestScreen, PortalScreen, PortalRoomScreen, PortalPartScreen, PortalReportsScreen",
     "say": ""
    }
   ]
  },
  {
   "key": "mn1",
   "center": "enterprise",
   "port": 8545,
   "title": "the app: what people write about the connected companies (27 screens)",
   "say": "Read docs/design/handoff/pieces/_phone.md and docs/design/handoff/pieces/mn1.md first. The web of these pages is of `dn3`, and for the way of money and the accounts of `dn2`.",
   "phone": true,
   "parts": [
    {
     "pages": "BeginImprovementScreen, ImprovementScreen, LeakScreen, PriceRulesScreen, HangsOnScreen, keep/PlanScreen, keep/PlansScreen",
     "say": ""
    },
    {
     "pages": "ProcedureScreen, WriteProcedureScreen, ExperimentScreen, ExperimentsScreen, ThemesScreen, ProcessesScreen",
     "say": ""
    },
    {
     "pages": "BudgetScreen, BudgetsOfCompanyScreen, SupplyRulesScreen, CostRulesScreen, tech/PlanScreen, tech/PlansScreen",
     "say": ""
    },
    {
     "pages": "AgreementScreen, AgreementsScreen, CaseScreen, CasesScreen, MoneyScreen, TolerancesScreen, WayScreen, AccountsScreen",
     "say": ""
    }
   ],
   "judge": [
    {
     "pages": "BeginImprovementScreen, ImprovementScreen, LeakScreen, PriceRulesScreen, HangsOnScreen, keep/PlanScreen, keep/PlansScreen, ProcedureScreen, WriteProcedureScreen, ExperimentScreen, ExperimentsScreen, ThemesScreen, ProcessesScreen",
     "say": ""
    },
    {
     "pages": "BudgetScreen, BudgetsOfCompanyScreen, SupplyRulesScreen, CostRulesScreen, tech/PlanScreen, tech/PlansScreen, AgreementScreen, AgreementsScreen, CaseScreen, CasesScreen, MoneyScreen, TolerancesScreen, WayScreen, AccountsScreen",
     "say": ""
    }
   ]
  }
 ]
}
const line = (what, n) => ({ type: 'array', items: { type: 'string' }, maxItems: n, description: what })
const BUILT = {
  type: 'object',
  properties: {
    commit: { type: 'string', description: 'last commit of the branch' },
    pages: line('each page that stands: its name, and what leads it now, in one short line', 40),
    runs: line('each proof handed over whose words nobody has worked through yet: "RUN: the pages in it"', 8),
    settled: line('what was settled that whoever takes the next pages has to follow', 8),
    left: line('what is not finished or weak: the page first, then the reason', 24),
    untouched: line('pages of your part that nobody has thought anew yet, by their names alone', 40),
  },
  required: ['commit', 'pages', 'runs', 'settled', 'left', 'untouched'],
}
const JUDGED = {
  type: 'object',
  properties: {
    commit: { type: 'string' },
    passed: line('names of the lines that pass and were written', 140),
    mended: line('what the judge mended, a short line each', 30),
    back: {
      type: 'array', maxItems: 24, description: 'what goes back, the gravest first',
      items: { type: 'object', properties: { page: { type: 'string' }, what: { type: 'string', description: 'what is wrong and where, at most 50 words' }, wanted: { type: 'string', description: 'what would pass' } }, required: ['page', 'what', 'wanted'] },
    },
    everywhere: line('what goes wrong on many pages and belongs into a shared part', 6),
    runs: line('proofs handed over whose words nobody has worked through yet: "RUN: the pages in it"', 8),
    untouched: line('pages of yours that you did not come to, by their names alone', 40),
  },
  required: ['commit', 'passed', 'mended', 'back', 'everywhere', 'runs', 'untouched'],
}
const list = (some) => some.map((one) => `- ${one}`).join('\n')

async function piece(P) {
  const maker = P.phone ? 'mobile-designer' : 'web-designer'
  const effort = P.effort ?? 'high'
  const first = `You are a head of ${P.phone ? 'mobile design who builds (Flutter: iOS, Android, tablet)' : 'web design who builds (Vue 3)'} on the redesign of Premier Dash, the owner's private control room for several companies, Arabic first.\n` +
    `Read /tmp/premier-v4/tmp/design/BRIEF.md first and keep to it: what to read, how to work fast, when a page stands, how to end. KEY=${P.key} · CENTER=${P.center} · PORT=${P.port} · your tree: /tmp/premier-v4/wt/${P.key} (begin with \`bash /tmp/premier-v4/tools/fresh.sh ${P.key}\`; others may have worked in it before you: \`git log --oneline -8\`, docs/design/handoff/notes/${P.key}.md in it).\nThe piece: ${P.title}.${P.say ? ` ${P.say}` : ''}\n`
  let runs = [...(P.runs ?? [])]
  const settled = [...(P.settled ?? [])], left = [...(P.left ?? [])], built = []

  // A part whose maker stopped before its last page goes on with somebody else: contexts stay short, and no page is left in new clothes alone.
  const parts = [...(P.parts ?? [])], MOST = parts.length + 16
  let idle = 0 // Hand-ins that closed no page: three of them, and the rest goes to those who mend.
  for (let i = 0; i < parts.length; i++) {
    const part = parts[i], isLast = i === parts.length - 1
    const one = await agent(
      `${first}\n**Your part (${i + 1} of ${parts.length}): ${part.pages}**\n${part.say ?? ''}\n` +
      (settled.length > 0 ? `\nSettled by whoever worked before you in this piece:\n${list(settled.slice(-8))}\n` : '') +
      (runs.length > 0 ? `\nProofs of the pages before yours that nobody has worked through. Read them once your own pages stand (they may still run when you begin), put back what was lost, write the reasons for what was meant:\n${list(runs)}\n` : '') +
      (isLast && left.length > 0 ? `\nLeft over by those before you, yours after your own pages:\n${list(left)}\n` : '') +
      '\nTake the pages one after another, each to its end: thought anew, seen, its line and those of its dialogs, filters and parts written (`node /tmp/premier-v4/tools/mine.mjs KEY` names them), committed; not all of them half. Hand over with proof.sh when they stand, four or five pages to a specification and several specifications in one call, so that they are proven side by side; do not wait for the answer. When your context is as long as the brief allows, end there and name in `untouched` every page of your part that is not thought anew, by its name alone: a page that only took new clothes is untouched. End with the structured hand-in.',
      { label: `${P.key}: build ${i + 1}/${parts.length}`, phase: 'Build', agentType: maker, effort, schema: BUILT },
    )
    if (!one) { log(`${P.key}: part ${i + 1} ended without a hand-in; the next goes on from what is committed`); left.push(`Part ${i + 1} (${part.pages}) ended without a hand-in: git log and the notes say how far it came`); continue }
    if (isLast) left.length = 0
    built.push(one); runs = one.runs; settled.push(...one.settled); left.push(...one.left)
    if (one.pages.length === 0) idle += 1
    if (one.untouched.length > 0 && parts.length < MOST && idle < 3) parts.splice(i + 1, 0, { pages: one.untouched.join(', '), say: `${part.say ?? ''} Somebody began this part and stopped before these pages; what they learnt is in the notes.`.trim() })
    else if (one.untouched.length > 0) left.push(...one.untouched.map((page) => `${page}: not thought anew yet`))
    log(`${P.key} build ${i + 1}/${parts.length}: ${one.pages.length} pages stand, ${one.untouched.length} untouched, ${one.left.length} things left`)
  }

  const judge = (pages, say, again) => agent(
    `${first}\nYou **judge**, and did not build any of this; BRIEF.md, "Judging", says how. ${again ? 'These went back once and were mended; judge them again, and with them every reason written into `known/` since' : 'Your pages'}: ${pages}\n${say ? `${say}\n` : ''}` +
    (runs.length > 0 ? `Proofs of these pages, as far as they ran (\`told.sh RUN\`, \`left.py\`): ${runs.join(' · ')}\n` : '') +
    `Open the pages yourself (dev.sh, snap.mjs, the release before on 8400${P.phone ? '; phone.sh for the app' : ''}), before beside after. Mend at once what takes minutes, in a commit of its own, and look at it again. Write a judgement for every line that passes: the pages, and the dialogs, drawings and parts of these pages that have lines of their own (\`node /tmp/premier-v4/tools/mine.mjs KEY\` names every line of the piece without a judge, those counted as \`shared\` too), each in words that fit it alone. A line whose maker has not said why it is as it is goes back for its words, and is judged all the same if it stands well. What needs a page built anew goes into \`back\`. Then hand over: \`proof.sh KEY PAGES\` where you changed pages, \`proof.sh --join KEY\` where you only judged. End with the structured hand-in.`,
    { label: `${P.key}: judge${again ? ' again' : ''}`, phase: again ? 'Judge again' : 'Judge', agentType: maker, effort, schema: JUDGED },
  )
  // The last look goes from hand to hand as well, until every page was come to.
  const judgeRest = async (pages, say) => {
    let all = null, rest = pages
    for (let n = 1; n <= 6; n++) {
      const said = await judge(rest, say, true)
      if (!said) return all
      all = all ? { ...said, passed: [...all.passed, ...said.passed], mended: [...all.mended, ...said.mended], back: [...all.back, ...said.back], everywhere: [...all.everywhere, ...said.everywhere], runs: [...new Set([...all.runs, ...said.runs])].slice(-10) } : said
      if (said.untouched.length === 0 || said.untouched.some((one) => /judge?ments? stands?|not opened again/i.test(one))) return all
      rest = said.untouched.join(', ')
    }
    return all
  }
  const judged = [], benches = [...(P.judge ?? [])], SEATS = benches.length + 7
  for (let i = 0; i < benches.length; i++) {
    const one = benches[i], said = await judge(one.pages, one.say, false)
    if (!said) { log(`${P.key}: a judge ended without a word`); left.push(`Not judged: ${one.pages}`); continue }
    judged.push(said); runs = [...new Set([...runs, ...said.runs])].slice(-8)
    if (said.untouched.length > 0 && benches.length < SEATS) benches.push({ pages: said.untouched.join(', '), say: one.say })
    else left.push(...said.untouched.map((page) => `${page}: no judge has come to it yet`))
    log(`${P.key}: ${said.passed.length} lines pass, ${said.mended.length} things mended by the judge, ${said.back.length} sent back, ${said.untouched.length} not come to`)
  }

  const back = judged.flatMap((one) => one.back), everywhere = judged.flatMap((one) => one.everywhere)
  // Few things that came back and the proofs go to one agent; many are mended by one and closed by the next, so that neither carries the other's pages about.
  let mended = null, last = null
  const things = back.length + everywhere.length + left.length
  const sent = `1. What was sent back, the gravest first:\n${back.length > 0 ? JSON.stringify(back, null, 1) : '(nothing)'}\n${everywhere.length > 0 ? `What goes wrong on many pages, to be mended in the shared part:\n${list(everywhere)}\n` : ''}${left.length > 0 ? `What the builders left:\n${list(left)}\n` : ''}`
  const closing = (n) => `${n}. What the proofs name (${runs.join(' · ') || 'none is open'}): \`told.sh RUN\`, then \`left.py\`; what was lost goes back on the page, what was meant gets its reason, \`faults.md\` ends empty.\n${n + 1}. \`node /tmp/premier-v4/tools/mine.mjs ${P.key}\` names every line of this piece that still wants something, those counted as \`shared\` too: at your end none wants words or a look (\`mine.mjs ${P.key} --words\` is the sheet to fill in; \`line.mjs CENTER ${P.key} --same\` where the thing stands as it was judged and only its words were missing).\n`
  const hand = 'Write no judgement. In `pages` name every page you changed; in `untouched` whatever of the list above you did not come to. End with the structured hand-in.'
  const look = 'Look at each thing yourself before you change it; where the judge is wrong, say so in `settled`. '
  // One after another until the list is done, three at the most: whoever stops with a long context names what is still to do.
  const relay = async (what, label) => {
    let all = null, rest = '', none = 0
    for (let n = 1; n <= 7; n++) {
      const said = await agent(`${first}\n${what}${rest}`, { label: `${P.key}: ${label}${n > 1 ? ` ${n}` : ''}`, phase: 'Mend', agentType: maker, effort, schema: BUILT })
      if (!said) return all
      all = { ...said, pages: [...(all?.pages ?? []), ...said.pages], left: [...(all?.left ?? []), ...said.left] }
      none = said.pages.length === 0 ? none + 1 : 0
      if (said.untouched.length === 0 || none === 2) return { ...all, left: [...all.left, ...said.untouched] }
      rest = `\n**Somebody began this and stopped before the end.** Still to do, and yours now:\n${list(said.untouched)}\n${said.runs.length > 0 ? `Proofs they handed over and nobody has read: ${said.runs.join(' · ')}\n` : ''}`
    }
    return { ...all, left: [...all.left, ...all.untouched] }
  }
  if (things > 4) {
    mended = await relay(`**You mend what came back.** A severe judge went over the piece. In this order:\n${sent}${look}The proofs and the lines of the register are not yours: whoever comes after you closes them. Hand over what you changed with proof.sh and do not wait for its answer. ${hand}`, 'mend')
    if (mended) { runs = [...new Set([...runs, ...mended.runs])].slice(-10); left.length = 0; left.push(...mended.left) }
  }
  if (things + runs.length > 0) {
    const closed = await relay(`**You close the piece.** What a judge sent back ${things > 4 ? `was mended by somebody before you${mended ? `; it changed: ${mended.pages.join(' · ')}` : ', who ended without a hand-in: `git log` says how far it came'}. In this order:\n${left.length > 0 ? `What is still left, as far as it can be done:\n${list(left)}\n` : ''}${closing(1)}` : `is little and yours. In this order:\n${sent}${closing(2)}`}${look}Hand over what you changed. A proof whose answer is not there when everything else is done stays in \`runs\`: whoever judges after you reads it. ${hand}`, 'close')
    if (closed) mended = { ...closed, pages: [...(mended?.pages ?? []), ...closed.pages] }
  }
  if (mended) {
    runs = mended.runs
    let again = [...back.map(({ page }) => page), ...mended.pages.map((one) => one.split(/[:,]/)[0].trim())]
    // What goes back a second time is mended and judged once more.
    for (const round of [1, 2]) {
      last = await judgeRest(again.length > 0 ? [...new Set(again)].join(', ') : 'none was changed', 'Look also for whatever of the piece has no judgement yet (`node /tmp/premier-v4/tools/mine.mjs KEY` names it), and give it one or say what is wrong with it. Work through the proofs named above that nobody has read: put back what was lost, write the reasons for what was meant.')
      if (!last) break
      log(`${P.key}: ${last.passed.length} more lines pass, ${last.back.length} still go back`)
      if (last.back.length === 0 || round === 2) break
      const once = await relay(`**You mend what came back a second time.** The gravest first:\n${JSON.stringify(last.back, null, 1)}\n${look}Hand over what you changed and do not wait for the answer. ${hand}`, 'mend again')
      if (!once) break
      runs = [...new Set([...last.runs, ...once.runs])].slice(-10)
      again = [...last.back.map(({ page }) => page), ...once.pages.map((one) => one.split(/[:,]/)[0].trim())]
    }
  }
  return { key: P.key, built: built.map(({ pages, left: rest }) => ({ pages: pages.length, left: rest })), back: back.length, mended: mended?.left ?? null, still: last?.back ?? (mended ? 'no last judge' : back), everywhere, runs: last?.runs ?? runs }
}

// Each lane takes the next piece as soon as it is free; the app of a tree holds much memory, so only some lanes take phones.
const queue = [...pieces]
const next = (kinds) => { const at = queue.findIndex((one) => kinds.includes(one.phone ? 'phone' : 'web')); return at < 0 ? null : queue.splice(at, 1)[0] }
const done = []
await parallel(lanes.map((kinds) => async () => { for (let P = next(kinds); P; P = next(kinds)) { try { done.push(await piece(P)) } catch (error) { log(`${P.key}: ${error.message}`); done.push({ key: P.key, error: error.message }) } } }))
return done
