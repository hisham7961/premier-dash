export const meta = {
  name: 'design-read-states',
  description: 'The code of the areas of the connected companies and then of the strategy, read state by state beside the release before by a hand that did not build them',
  phases: [{ title: 'Mend' }, { title: 'Judge again' }],
}
// A lane that lets somebody read pages of the app in both releases, state by state (handoff/READING.md). Put the piece and its pages into 'only'; the three here are examples of 1 January.
// It takes no args: the list `pieces` is written anew for each round (key and port as in waves.py, runs: [] where no proof has to be read first), and the file is copied into the scratchpad before it is started.
const pieces = [
 { key: 'mn0', center: 'enterprise', port: 8544, phone: true, title: 'the app: the areas of the connected companies and what is asked of them (15 screens)', say: 'Read docs/design/handoff/pieces/_phone.md, pieces/mn0.md and notes/mn0.md.', runs: ['53091301315 (every window, began before the newest mends)', '53093513203 (after them, first window)'], only: 'two things the hand before you left open, and nothing else. (1) ViewPage: each of its parts in both releases beside each other, state by state: opening_of, opening, figures, table, course, view_block, sources, view_filters, view_file; one row, one day, a figure not known, withheld, refused, a reader without the right. (2) AreaScreen: the reason whose what is a single dot, and every line `hides.mjs enterprise ^AreaScreen$ --phone` names without a trace (about 495), each found on the view of its own area or put back; then narrow reasons in place of that one. The other 14 screens are read: leave them' },
 { key: 'ml4', center: 'legal', port: 8537, phone: true, title: 'the app: products, borders and the advisers (23 screens)', say: 'Read docs/design/handoff/pieces/_phone.md, pieces/ml4.md and notes/ml4.md.', runs: [], only: 'the CODE of the fifteen screens nobody has read in both releases yet, with their parts, state by state, as the last words in the notes say: ProductsScreen, ProductMakersScreen, ProductMarketsScreen, ProductReportsScreen, ProductRecallsScreen, CrossBorderScreen, CrossingScreen, ExpansionScreen, PackScreen, ReviewScreen, RequestScreen, PortalScreen, PortalRoomScreen, PortalPartScreen, PortalReportsScreen. The reasons and the proofs of this piece are read and settled: leave them' },
 { key: 'ms0', center: 'strategy', port: 8538, phone: true, title: 'the app: the front rooms of the strategy, its board and its plans (27 screens, closed)', say: 'Read docs/design/handoff/pieces/_phone.md, pieces/ms0.md and notes/ms0.md.', runs: [], only: 'whole what hides.mjs strategy --phone prints for the 27 pages of ms0 (their names stand at the end of notes/ms0.md): all 338 lines marked ~, one by one and not one of each reason, the page opened in both releases where a line is in doubt; and the reasons of 1 January 02:40 in known/strategy.ms0.json that nobody but their writer has read (the ground behind a sheet called Refuse, the press that names group and page on three pages, the kept view on OnboardingScreen). The lines marked - and / are read already. A reason that hides nothing is taken out' },
]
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

  const judge = (pages, say, again) => agent(
    `${first}\nYou **judge**, and did not build any of this; BRIEF.md, "Judging", says how. ${again ? 'These went back once and were mended; judge them again, and with them every reason written into `known/` since' : 'Your pages'}: ${pages}\n${say ? `${say}\n` : ''}` +
    `First of all \`bash /tmp/premier-v4/tools/proof.sh --kept ${P.key}\`: it asks for the proof of what the builders handed over since the last one.\n` +
    (runs.length > 0 ? `Proofs of these pages, as far as they ran (\`told.sh RUN\`, \`left.py\`): ${runs.join(' · ')}\n` : '') +
    `Open the pages yourself (dev.sh, snap.mjs, the release before on 8400${P.phone ? '; phone.sh for the app' : ''}), before beside after. Mend at once what takes minutes, in a commit of its own, and look at it again. Write a judgement for every line that passes: the pages, and the dialogs, drawings and parts of these pages that have lines of their own (\`node /tmp/premier-v4/tools/mine.mjs KEY\` names every line of the piece without a judge, those counted as \`shared\` too), each in words that fit it alone. A line whose maker has not said why it is as it is goes back for its words, and is judged all the same if it stands well. What needs a page built anew goes into \`back\`. Then hand over: \`proof.sh KEY PAGES\` where you changed pages, \`proof.sh --join KEY\` where you only judged. In \`untouched\` stand only pages that have no judgement yet, by their names alone; what was judged before and stands is in no list. End with the structured hand-in.`,
    { label: `${P.key}: judge${again ? ' again' : ''}`, phase: again ? 'Judge again' : 'Judge', agentType: maker, effort, schema: JUDGED },
  )
  // The last look goes from hand to hand as well, until every page was come to.
  const judgeRest = async (pages, say) => {
    let all = null, rest = pages
    for (let n = 1; n <= 6; n++) {
      const said = await judge(rest, say, true)
      if (!said) return all
      all = all ? { ...said, passed: [...all.passed, ...said.passed], mended: [...all.mended, ...said.mended], back: [...all.back, ...said.back], everywhere: [...all.everywhere, ...said.everywhere], runs: [...new Set([...all.runs, ...said.runs])].slice(-10) } : said
      // A page that was not opened again because its judgement stands wants no further judge.
      if (said.untouched.length === 0 || said.untouched.some((one) => /judge?ments? stands?|not opened again/i.test(one))) return all
      rest = said.untouched.join(', ')
    }
    return all
  }
  const relay = async (what, label) => {
    let all = null, rest = '', none = 0
    for (let n = 1; n <= 5; n++) {
      const said = await agent(`${first}\n${what}${rest}`, { label: `${P.key}: ${label}${n > 1 ? ` ${n}` : ''}`, phase: 'Mend', agentType: maker, effort, schema: BUILT })
      if (!said) return all
      all = { ...said, pages: [...(all?.pages ?? []), ...said.pages], left: [...(all?.left ?? []), ...said.left] }
      none = said.pages.length === 0 ? none + 1 : 0
      if (said.untouched.length === 0 || none === 2) return { ...all, left: [...all.left, ...said.untouched] }
      rest = `\n**Somebody began this and stopped before the end.** Still to do, and yours now:\n${list(said.untouched)}\n${said.runs.length > 0 ? `Proofs they handed over and nobody has read: ${said.runs.join(' · ')}\n` : ''}`
    }
    return { ...all, left: [...all.left, ...all.untouched] }
  }
  if (P.only) return { key: P.key, last: await judge('the pages named in your one task', `Your one task: read ${P.only}. Against the page and the release before. On this piece and on ms0 reasons had covered true losses. A reason that covers a loss goes out, the thing goes back on the page and a test holds it. The pages are judged: do not judge their looks again. Name in settled or mended how many you read, and every loss you found. Many at once, short outputs.`, true) }
  const mended = await relay(`**You close the piece: only what its newest proof names is left.** Everything is built and judged; nothing is thought anew.\n1. The proof: ${P.run}. The lines: ${P.list}. Look at each on the page, before beside after. What was lost goes back on the page; a save that no press sends goes back ALWAYS; what was meant gets an exact reason in known/${P.center}.${P.key}.json, one for each kind of line, bound with \`after\` or \`under\`, never a wide pattern.\n2. First: ${P.first}\n3. \`mine.mjs ${P.key}\` names nothing at your end. No test becomes looser. Hand over with proof.sh; where a page changed, one proof of the changed pages, all in one call. few looks, many commands in one call, short outputs.\nWrite no judgement. In \`pages\` name every page you changed or settled; in \`untouched\` every page that still has an open line. End with the structured hand-in.`, 'close last')
  if (!mended) return { key: P.key, error: 'no hand-in' }
  runs = mended.runs
  const last = await judge(mended.pages.length > 0 ? [...new Set(mended.pages.map((one) => one.split(/[:,]/)[0].trim()))].join(', ') : 'none was changed', 'Read the reasons written last against the pages, every one: a reason that covers a loss goes out and the thing goes back on the page. Say plainly whether anything of the release before is missing.', true)
  return { key: P.key, mended, last }
}
const done = []
for (const P of pieces) { try { done.push(await piece(P)) } catch (error) { log(`${P.key}: ${error.message}`); done.push({ key: P.key, error: error.message }) } }
return done
