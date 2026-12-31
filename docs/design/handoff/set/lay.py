#!/usr/bin/env python3
"""lay.py FROM TO   lays what a proof took down of the release before beside what is here of it already (told.sh and away.sh ask it).
Every proof of the app brings the walk through the whole of it along, which says of most pages only what is seen at first sight. That never takes the place of a
page that was gone through with everything pressed: `still.mjs` would hold the page of today against a page without what lay behind its presses, and call it whole."""
import os, shutil, sys
source, target = sys.argv[1:3]
def is_light(path):
    """`look` is the last word of a record that was only looked at, or only pressed for the pages behind it."""
    with open(path, 'rb') as file:
        file.seek(0, 2); file.seek(max(0, file.tell() - 60))
        return b'"look":' in file.read()
os.makedirs(target, exist_ok=True); laid = kept = 0
for name in os.listdir(source):
    one, there = os.path.join(source, name), os.path.join(target, name)
    if os.path.isdir(one): continue
    if name.endswith('.json') and os.path.exists(there) and is_light(one) and not is_light(there): kept += 1; continue
    shutil.copy2(one, there); laid += 1
if kept: print(f'{kept} pages of the release before stay as they were pressed through', file=sys.stderr)
