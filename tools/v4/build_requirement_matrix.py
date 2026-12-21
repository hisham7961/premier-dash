#!/usr/bin/env python3
"""Build docs/v4/REQUIREMENT_COMPLETION_MATRIX.md.

Three inputs, in the order they are layered:

1. `extraction.json` — what two passes over the repository found. The first read each of the
   owner's thirty-five sections against the actual code and wrote one entry per sub-capability;
   the second was adversarial, given the first pass's claims of existing evidence and told to
   check every file path, class and line it named and downgrade anything it could not confirm.
   This file is the passes' own output, kept verbatim, so a claim can always be traced back.
2. `delivered.json` — what has been built since. The extraction is a snapshot of the repository
   before M1; this is the hand-maintained overlay that says what a milestone has since delivered
   and names the test that would fail if the claim were untrue. **This is the file to edit as
   milestones land.**
3. The matrix itself, which is generated and should not be hand-edited.

Usage, from the repository root:

    python3 tools/v4/build_requirement_matrix.py

Optional arguments, in order: the extraction file (a JSON array, or a raw workflow journal in
JSONL), the output path, the overlay file.
"""
import json
import sys
import collections
import pathlib

HERE = pathlib.Path(__file__).resolve().parent
JOURNAL = pathlib.Path(sys.argv[1]) if len(sys.argv) > 1 else (HERE / 'extraction.json')
OUT = pathlib.Path(sys.argv[2]) if len(sys.argv) > 2 else (
    HERE.parent.parent / 'docs' / 'v4' / 'REQUIREMENT_COMPLETION_MATRIX.md')
OVERLAY = pathlib.Path(sys.argv[3]) if len(sys.argv) > 3 else (HERE / 'delivered.json')

# States the owner's §34 defines, in the order they progress.
ORDER = ['planned', 'partial', 'implemented', 'tested', 'verified', 'externally blocked']


def records():
    """Yield each pass's result, from a committed JSON array or a raw workflow journal."""
    text = JOURNAL.read_text(encoding='utf-8')
    stripped = text.lstrip()
    if stripped.startswith('['):
        yield from json.loads(stripped)
        return
    for line in text.splitlines():
        try:
            d = json.loads(line)
        except json.JSONDecodeError:
            continue
        if d.get('type') != 'result':
            continue
        r = d.get('result')
        if isinstance(r, str):
            try:
                r = json.loads(r)
            except json.JSONDecodeError:
                continue
        if isinstance(r, dict):
            yield r


def load():
    extracts, verdicts = {}, {}
    for r in records():
        if 'capabilities' in r and 'owner_section' in r:
            extracts[int(r['owner_section'])] = r
        elif 'checked' in r:
            for c in r['checked'] or []:
                if c.get('id'):
                    verdicts[c['id']] = c
    return extracts, verdicts


# The passes ran inside a container and quoted absolute paths. A path is useful; the container's
# home directory is not, and this repository is public.
ABSOLUTE = '/home/user/premier-dash/'


def prose(text):
    """One line of readable prose, with container paths reduced to repository-relative ones."""
    return ' '.join(str(text or '').split()).replace(ABSOLUTE, '')


def clean(text):
    """One line, safe inside a markdown table cell."""
    return prose(text).replace('|', '\\|')


def main():
    extracts, verdicts = load()
    overlay = {}
    if OVERLAY.exists():
        overlay = {k: v for k, v in json.loads(OVERLAY.read_text(encoding='utf-8')).items()
                   if not k.startswith('_')}
    if not extracts:
        raise SystemExit('The journal holds no extraction results; nothing to write.')

    sections = sorted(extracts)
    rows = []            # (section, cap, state, corrected_from, evidence)
    for n in sections:
        for cap in extracts[n].get('capabilities') or []:
            cid = cap.get('id') or ''
            state = (cap.get('state') or 'planned').strip()
            evidence = cap.get('evidence') or ''
            notes = cap.get('notes') or ''
            corrected_from = None
            verify_corrected = False
            v = verdicts.get(cid)
            if v:
                cs = (v.get('corrected_state') or '').strip()
                if cs and cs != state:
                    corrected_from, state = state, cs
                    verify_corrected = True
                if v.get('corrected_evidence'):
                    evidence = v['corrected_evidence']
            delivered = overlay.get(cid)
            if delivered:
                if delivered.get('state') and delivered['state'] != state:
                    corrected_from, state = state, delivered['state']
                if delivered.get('evidence'):
                    evidence = delivered['evidence']
            rows.append({
                'section': n, 'id': cid, 'requirement': cap.get('requirement') or '',
                'milestone': cap.get('milestone') or '', 'acceptance': cap.get('acceptance') or '',
                'state': state, 'corrected_from': corrected_from,
                'verify_corrected': verify_corrected,
                'evidence': evidence, 'notes': notes,
                'verified_by_second_pass': bool(v),
                'delivered': bool(delivered),
            })

    by_state = collections.Counter(r['state'] for r in rows)
    by_milestone = collections.Counter(r['milestone'] for r in rows)
    checked = sum(1 for r in rows if r['verified_by_second_pass'])
    corrected = sum(1 for r in rows if r['verify_corrected'])
    verified_sections = sorted({r['section'] for r in rows if r['verified_by_second_pass']})
    # A section only needed the second pass if its first pass claimed evidence at all. A section
    # whose capabilities were all `planned` had nothing to re-check, and saying it was "not
    # re-checked" would read as a gap where there is none.
    claimed_sections = sorted({r['section'] for r in rows
                               if r['state'] != 'planned' or r['corrected_from']})
    unverified_sections = [n for n in claimed_sections if n not in verified_sections]
    delivered_rows = [r for r in rows if r['delivered']]

    L = []
    w = L.append

    w('# V4 requirement completion matrix')
    w('')
    w('One entry for every sub-capability in every one of the owner\'s thirty-five sections of')
    w('[`docs/specifications/MASTER_V4.md`](../specifications/MASTER_V4.md), as §34 of that file')
    w('requires: the requirement itself, the milestone that owns it, what would show it done, its')
    w('state, and the evidence behind that state.')
    w('')
    w('**This file is generated.** Rebuild it with')
    w('')
    w('```bash')
    w('python3 tools/v4/build_requirement_matrix.py')
    w('```')
    w('')
    w('from `tools/v4/extraction.json` — the two repository passes\' own verbatim output — and')
    w('`tools/v4/delivered.json`, the overlay recording what each milestone has since delivered.')
    w('**As a milestone lands, edit `tools/v4/delivered.json` and rebuild.** Do not hand-edit this')
    w('file: the next rebuild would discard the edit, and a matrix nobody can rebuild is a matrix')
    w('nobody will trust.')
    w('')
    w('## How to read a state')
    w('')
    w('§34 defines six. Their meaning here is deliberately strict:')
    w('')
    w('| State | What it means in this file |')
    w('|---|---|')
    w('| `planned` | The requirement is understood and nothing has been built for it. |')
    w('| `partial` | Something the requirement needs already exists in the repository — usually a V1–V3 engine, service or table that V4 is to reuse — but the requirement itself is not met. |')
    w('| `implemented` | Code exists that meets the requirement. No claim about tests. |')
    w('| `tested` | Code exists and a test that would fail without it was executed and passed. |')
    w('| `verified` | Tested, and the behaviour was observed end to end — a rendered screen, a real response, a measured figure. |')
    w('| `externally blocked` | Cannot be completed inside this repository: it needs an official source, a paid provider, a government endpoint, a device, or a qualified human. |')
    w('')
    w('A `partial` is **not** progress toward delivery. It is a note that the reuse §2 demands is')
    w('available. Counting `partial` as part-done is exactly the arithmetic §34 forbids when it says')
    w('"country added does not mean country certified".')
    w('')
    w('## Totals')
    w('')
    w(f'- Owner sections: **{len(sections)}** of 35')
    w(f'- Sub-capabilities: **{len(rows)}**')
    w('')
    w('| State | Count |')
    w('|---|---:|')
    for s in ORDER:
        if by_state.get(s):
            w(f'| `{s}` | {by_state[s]} |')
    for s in sorted(set(by_state) - set(ORDER)):
        w(f'| `{s}` | {by_state[s]} |')
    w(f'| **total** | **{len(rows)}** |')
    w('')
    w('| Milestone | Sub-capabilities |')
    w('|---|---:|')
    for m in sorted(by_milestone, key=lambda x: (len(x), x)):
        w(f'| {m or "(unassigned)"} | {by_milestone[m]} |')
    w('')
    w('## How this was built, and what the second pass changed')
    w('')
    w('Two passes. The first read each owner section against the repository and wrote the entries')
    w('below. The second was adversarial: it was given the first pass\'s claims of existing evidence')
    w('and told to check every file path, class and line number named, and to downgrade anything it')
    w('could not confirm.')
    w('')
    w(f'- Claims re-checked by the second pass: **{checked}**')
    w(f'- Claims it corrected: **{corrected}**')
    w('')
    if corrected:
        w('Each correction is marked in place below, with the state it replaced. The pattern worth')
        w('noticing: most corrections were `partial` → `planned`, where the named code existed at')
        w('exactly the line claimed and was not the thing the requirement asked for. A file path that')
        w('resolves is not evidence that the requirement is met.')
        w('')
    if unverified_sections:
        many = len(unverified_sections) > 1
        w('**Not re-checked.** '
          + ('Sections ' if many else 'Section ')
          + ', '.join('§' + str(n) for n in unverified_sections)
          + (' claimed existing evidence that was not put through the second pass. Treat an'
             ' `evidence` line there as a first-pass claim, not a confirmed one.'))
        w('')
    else:
        w('Every section that claimed existing evidence had that claim re-checked. The sections'
          ' not listed as re-checked in the index below are the ones whose capabilities were all'
          ' `planned` — there was nothing to confirm.')
        w('')
    if delivered_rows:
        w('## What has been delivered since the extraction')
        w('')
        w('The two passes above ran against the repository as it stood before M1 was built, so'
          ' their states are a snapshot. The entries below have since been delivered, and the'
          ' matrix shows their current state with the snapshot state beside it. Each evidence line'
          ' names the test that would fail if the claim were untrue.')
        w('')
        w('| ID | Section | From | To |')
        w('|---|---|---|---|')
        for r in delivered_rows:
            w(f'| `{r["id"]}` | §{r["section"]} | `{r["corrected_from"] or r["state"]}` | '
              f'`{r["state"]}` |')
        w('')
        dcount = collections.Counter(r['state'] for r in delivered_rows)
        w('That is '
          + ', '.join(f'**{dcount[s]}** now `{s}`' for s in ORDER if dcount.get(s))
          + f' — {len(delivered_rows)} of {len(rows)} sub-capabilities.')
        w('')

    w('## Index')
    w('')
    w('| Section | Title | Sub-capabilities | Re-checked |')
    w('|---|---|---:|---|')
    for n in sections:
        cnt = sum(1 for r in rows if r['section'] == n)
        w(f'| [§{n}](#{n}) | {clean(extracts[n].get("section_title_en"))} | {cnt} | '
          f'{"yes" if n in verified_sections else "no"} |')
    w('')
    w('---')
    w('')

    for n in sections:
        sec = extracts[n]
        srows = [r for r in rows if r['section'] == n]
        w(f'<a id="{n}"></a>')
        w('')
        w(f'## §{n} — {clean(sec.get("section_title_en"))}')
        w('')
        summary = prose(sec.get('summary'))
        if summary:
            w(summary)
            w('')
        counts = collections.Counter(r['state'] for r in srows)
        w('| ' + ' | '.join(f'`{s}`' for s in ORDER if counts.get(s)) + ' |')
        w('|' + '---|' * len([s for s in ORDER if counts.get(s)]))
        w('| ' + ' | '.join(str(counts[s]) for s in ORDER if counts.get(s)) + ' |')
        w('')
        w('| ID | Milestone | State | Requirement |')
        w('|---|---|---|---|')
        for r in srows:
            mark = ' ⟵' if r['corrected_from'] else ''
            w(f'| `{r["id"]}` | {r["milestone"]} | `{r["state"]}`{mark} | {clean(r["requirement"])} |')
        w('')

        detailed = [r for r in srows if r['acceptance'] or r['evidence'] or r['notes']]
        if detailed:
            w('<details>')
            w(f'<summary>Acceptance and evidence for §{n}</summary>')
            w('')
            for r in detailed:
                w(f'**`{r["id"]}` — {r["milestone"]} · `{r["state"]}`**')
                if r['corrected_from']:
                    w('')
                    w(f'> Corrected by the verification pass from `{r["corrected_from"]}`.')
                w('')
                if r['acceptance']:
                    w('*Acceptance.* ' + prose(r['acceptance']))
                    w('')
                if r['evidence']:
                    w('*Evidence.* ' + prose(r['evidence']))
                    w('')
                if r['notes']:
                    w('*Notes.* ' + prose(r['notes']))
                    w('')
            w('</details>')
            w('')

        blockers = sec.get('external_blockers') or []
        if blockers:
            w('**External prerequisites.** Nothing in this repository can satisfy these.')
            w('')
            for b in blockers:
                w('- ' + prose(b))
            w('')

        prohibitions = sec.get('prohibitions') or []
        if prohibitions:
            w('**Prohibitions.** The owner\'s own words, carried forward so they are not lost between')
            w('milestones.')
            w('')
            for p in prohibitions:
                w('- ' + prose(p))
            w('')

        w('---')
        w('')

    OUT.parent.mkdir(parents=True, exist_ok=True)
    OUT.write_text('\n'.join(L) + '\n', encoding='utf-8')
    print(f'{OUT}: {len(rows)} capabilities across {len(sections)} sections, '
          f'{checked} re-checked, {corrected} corrected, {len(L)} lines')


if __name__ == '__main__':
    main()
