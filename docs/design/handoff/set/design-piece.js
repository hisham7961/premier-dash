export const meta = {
  name: 'design-piece',
  description: 'One piece of the redesign of Premier Dash: its parts built one after another in one tree, judged by others with the pictures in hand, mended, judged again',
  phases: [
    { title: 'Build', detail: 'six to ten pages a designer, each to its end, handed over and proven on GitHub' },
    { title: 'Judge', detail: 'somebody who did not build them, page by page, with the pictures in hand' },
    { title: 'Mend', detail: 'what was sent back is thought again and proven again' },
    { title: 'Judge again', detail: 'only what was sent back' },
  ],
}
// args: { key, center, title, phone, port, say, parts: [{ pages, say }], judge: [{ pages, say }], runs: ['RUN pages'], built }
//   parts   what one designer does in one go; judge   what one judge looks at; runs   proofs that were not read yet; built   true: begin with the judges
const P = args
const line = (what, n) => ({ type: 'array', items: { type: 'string' }, maxItems: n, description: what })
const BUILT = {
  type: 'object',
  properties: {
    commit: { type: 'string', description: 'last commit of the branch' },
    pages: line('each page that stands: its name, and what leads it now, in one short line', 40),
    runs: line('each proof handed over and not yet read: "RUN: the pages in it"', 8),
    settled: line('what was settled that whoever takes the next pages has to follow', 10),
    left: line('what is not finished or weak, with the reason', 30),
  },
  required: ['commit', 'pages', 'runs', 'settled', 'left'],
}
const JUDGED = {
  type: 'object',
  properties: {
    commit: { type: 'string' },
    passed: line('names of the lines that pass and were written', 120),
    mended: line('what the judge mended, a short line each', 30),
    back: {
      type: 'array', maxItems: 30, description: 'what goes back, the gravest first',
      items: { type: 'object', properties: { page: { type: 'string' }, what: { type: 'string', description: 'what is wrong and where, at most 50 words' }, wanted: { type: 'string', description: 'what would pass' } }, required: ['page', 'what', 'wanted'] },
    },
    everywhere: line('what goes wrong on many pages and belongs into a shared part', 8),
    runs: line('proofs handed over and not yet read: "RUN: the pages in it"', 6),
  },
  required: ['commit', 'passed', 'mended', 'back', 'everywhere', 'runs'],
}
const maker = P.phone ? 'mobile-designer' : 'web-designer'
const effort = P.effort ?? 'high'
const who = P.phone
  ? 'You are a head of mobile design who builds (Flutter: iOS, Android, tablet) on the redesign of Premier Dash, the owner\'s private control room for several companies, Arabic first.'
  : 'You are a head of web design who builds (Vue 3) on the redesign of Premier Dash, the owner\'s private control room for several companies, Arabic first.'
const first = `${who}\nRead /tmp/premier-v4/tmp/design/BRIEF.md first and keep to it: what to read, how to work fast, when a page stands, how to end. KEY=${P.key} · CENTER=${P.center} · PORT=${P.port} · your tree: /tmp/premier-v4/wt/${P.key} (it stands; others may have worked in it before you: \`git log --oneline -8\`, \`git status\`, /tmp/premier-v4/wt/${P.key}/docs/design/handoff/notes/${P.key}.md).\nThe piece: ${P.title}.${P.say ? ` ${P.say}` : ''}\n`
const list = (some) => some.map((one) => `- ${one}`).join('\n')

let runs = [...(P.runs ?? [])]
const settled = [], left = [], built = []
if (!P.built) for (const [i, part] of P.parts.entries()) {
  const read = runs.length > 0 ? `\nProofs of the pages before yours that nobody has read yet. Read them once yours stand (they may still run when you begin), put back what was lost, write the reasons for what was meant:\n${list(runs)}\n` : ''
  const said = settled.length > 0 ? `\nSettled by whoever worked before you in this piece:\n${list(settled.slice(-10))}\n` : ''
  const over = left.length > 0 && i === P.parts.length - 1 ? `\nLeft over by those before you, yours after your own pages:\n${list(left)}\n` : ''
  const one = await agent(
    `${first}\n**Your part (${i + 1} of ${P.parts.length}): ${part.pages}**\n${part.say ?? ''}\n${said}${read}${over}\n` +
    'Take the pages one after another, each to its end: thought anew, seen, its line written, committed. Not all of them half. Commit after each. Hand over with proof.sh when they stand, four to six pages to a specification and several specifications in one call, so that they are proven side by side. If the time or the context runs out, say honestly which pages are untouched: a page that only took new clothes is untouched. End with the structured hand-in.',
    { label: `${P.key}: ${i + 1}/${P.parts.length}`, phase: 'Build', agentType: maker, effort, schema: BUILT },
  )
  if (!one) { log(`${P.key}: part ${i + 1} ended without a hand-in; the next goes on from what is committed`); left.push(`Part ${i + 1} (${part.pages}) ended without a hand-in: look at git log and the notes for how far it came`); continue }
  built.push(one); runs = one.runs; settled.push(...one.settled); left.push(...one.left)
  log(`${P.key} ${i + 1}/${P.parts.length}: ${one.pages.length} stand, ${one.left.length} left`)
}

const judge = (pages, again) => agent(
  `${first}\nYou **judge**, and did not build any of this; BRIEF.md, "Judging", says how. ${again ? 'These went back once and were mended; judge them again, and only them' : 'Your pages'}: ${pages}\n` +
  (runs.length > 0 ? `Proofs that may not be read yet: ${runs.join(' · ')}\n` : '') +
  'Open the pages yourself (dev.sh, snap.mjs, the release before on 8400' + (P.phone ? '; phone.sh for the app' : '') + '), before beside after. Mend at once what takes minutes, in a commit of its own, and look at it again. Write a judgement for every line of these pages that passes, for the pages and for the dialogs, drawings and parts of the piece that have lines of their own (`line.mjs CENTER PATTERN --open` shows them), each in words that fit it alone. What needs a page built anew goes into `back`. Then hand over what you committed: `proof.sh KEY PAGES` where you changed pages, `proof.sh --join KEY` where you only judged. End with the structured hand-in.',
  { label: `${P.key}: judge${again ? ' again' : ''}`, phase: again ? 'Judge again' : 'Judge', agentType: maker, effort, schema: JUDGED },
)
const judged = []
for (const one of P.judge ?? []) {
  const said = await judge(`${one.pages}${one.say ? `. ${one.say}` : ''}`, false)
  if (!said) { log(`${P.key}: a judge ended without a word`); continue }
  judged.push(said); if (said.runs.length > 0) runs = said.runs
  log(`${P.key}: ${said.passed.length} pass, ${said.mended.length} mended by the judge, ${said.back.length} sent back`)
}
const back = judged.flatMap((one) => one.back), everywhere = judged.flatMap((one) => one.everywhere)
let mended = null, last = null
if ((P.judge ?? []).length > 0 && (back.length > 0 || left.length > 0)) {
  mended = await agent(
    `${first}\nA severe judge went over the piece. **You mend what was sent back**, the gravest first:\n${JSON.stringify(back, null, 1)}\n${everywhere.length > 0 ? `What goes wrong on many pages:\n${list(everywhere)}\n` : ''}${left.length > 0 ? `What the builders left:\n${list(left)}\n` : ''}${runs.length > 0 ? `Proofs that may not be read yet: ${runs.join(' · ')}\n` : ''}\n` +
    'Look at each yourself before you change it; where the judge is wrong, say so in `settled`. Shared parts first, then the pages, each to its end. Hand over what you changed and read what the proof brings before you end (`proof.sh --wait RUN`). Write no judgement. End with the structured hand-in.',
    { label: `${P.key}: mend`, phase: 'Mend', agentType: maker, effort, schema: BUILT },
  )
  if (mended) {
    runs = mended.runs
    const again = [...new Set([...back.map(({ page }) => page), ...mended.pages.map((one) => one.split(/[:,]/)[0])])]
    last = again.length > 0 ? await judge(again.join(', '), true) : null
  }
}
return { key: P.key, built, judged, mended, last, runs, left }
