#!/usr/bin/env python3
"""lay.py FROM TO [WHOLE.md]   lays what a proof took down beside what is here of it already (told.sh and away.sh ask it).
Every proof of the app brings the walk through the whole of it along, which says of most pages only what is seen at first sight, and on the way to the pages it was asked about it
opens others, which it only looks at. That never takes the place of a page that was gone through with everything pressed: `still.mjs` would hold the page of today against a page
without what lay behind its presses and call it whole, or name as gone whatever lies behind a press now.
WHOLE.md says which pages were asked about ("Asked for: …"): of those the newest stands, whatever was pressed, for the walk looks at a window only where that finds everything."""
import os, re, shutil, sys
source, target = sys.argv[1:3]
asked = set()
if len(sys.argv) > 3 and os.path.exists(sys.argv[3]):
    with open(sys.argv[3], encoding='utf8') as file: asked = set((re.search(r'^Asked for: (.*)$', file.read(4000000), re.M) or ['', ''])[1].split())
def is_light(path):
    """`look` is the last word of a record that was only looked at, or only pressed for the pages behind it."""
    with open(path, 'rb') as file:
        file.seek(0, 2); file.seek(max(0, file.tell() - 60))
        return b'"look":' in file.read()
def is_asked(path):
    """The name of a page stands in the first line of what was taken down of it."""
    with open(path, 'rb') as file: name = re.search(rb'"name":"([^"]+)"', file.read(600))
    return bool(name) and name[1].decode('utf8') in asked
os.makedirs(target, exist_ok=True); laid = kept = 0
for name in os.listdir(source):
    one, there = os.path.join(source, name), os.path.join(target, name)
    if os.path.isdir(one): continue
    if name.endswith('.json') and os.path.exists(there) and is_light(one) and not is_light(there) and not is_asked(one): kept += 1; continue
    shutil.copy2(one, there); laid += 1
if kept: print(f'{kept} pages of {"the release before" if "before" in target else "now"} stay as they were pressed through', file=sys.stderr)
