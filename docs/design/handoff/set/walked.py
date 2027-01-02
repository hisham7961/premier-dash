"""walked.py : the folder that a page of the web was brought into last, for pressed.py and twosides.py; nobody starts it by itself (walked.mjs is the same for the tools in JavaScript, and says why).
AWAY names one folder, and then that one alone is read. Where the page lies nowhere it says so and ends with 3: that is no "nothing differs"."""
import glob, os, sys
def folder_of(page):
    given, D, best = os.environ.get('AWAY'), '/tmp/premier-v4/tmp/design', None
    for at in [given] if given else [f'{D}/away', *sorted(glob.glob(f'{D}/all/web-*'))]:
        on, pressed = 0, False
        for path in glob.glob(f'{at}/after-design/*/says/*.json'):
            with open(path, 'rb') as file:
                if f'"name":"{page}"'.encode() not in file.read(900).replace(b'": "', b'":"'): continue
                file.seek(0, 2); file.seek(max(0, file.tell() - 60)); pressed = pressed or b'"look":' not in file.read()
            on = max(on, os.path.getmtime(path))
        if on and (best is None or (pressed, on) > best[:2]): best = (pressed, on, at)
    if best is None: print(f'NOTHING WAS FETCHED of {page}: unexplained/README.md says how. This is no "nothing differs".', file=sys.stderr); sys.exit(3)
    return best[2]
