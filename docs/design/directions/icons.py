"""The icons that the directions may use, cut out of Lucide (ISC) into shared/icons.js. Add a name and run it again."""
import json, re, pathlib
here = pathlib.Path(__file__).parent
names = '''house layout-dashboard chart-line chart-column chart-no-axes-combined chart-pie wallet landmark banknote coins receipt receipt-text file-text files book-open scale shield shield-check shield-alert
users user user-check user-round building building-2 store truck package boxes warehouse shopping-cart shopping-bag megaphone target flag compass telescope brain bot sparkles workflow network git-branch git-merge route
bell bell-ring inbox mail send message-square search command settings sliders-horizontal filter list list-filter plus minus x check check-check circle-check circle-x circle-alert circle-help circle-dot circle circle-pause triangle-alert octagon-alert octagon-pause
arrow-up arrow-down arrow-left arrow-right arrow-up-right arrow-down-right arrow-up-left arrow-down-left arrow-left-right chevron-up chevron-down chevron-left chevron-right chevrons-up-down trending-up trending-down move-right undo-2 rotate-ccw refresh-cw
calendar calendar-days calendar-clock clock clock-alert history timer hourglass sun moon languages globe map-pin panel-left panel-right maximize-2 expand zoom-in ellipsis ellipsis-vertical grip-vertical grip
eye eye-off lock key plug plug-zap database server cloud link unlink activity gauge zap play pause square layers folder download upload share-2 copy bookmark star pin table table-2 rows-3 columns-3 square-check hand-coins handshake briefcase scan-line fingerprint percent calculator waypoints radar circle-gauge badge-check smartphone monitor split'''.split()
sprite = (here / 'vendor/lucide.svg').read_text()
out, gone = {}, []
def drawing(name):
    m = re.search(r'<symbol id="%s"[^>]*>(.*?)</symbol>' % re.escape(name), sprite, re.S)
    other = m and re.search(r'<use href="#([^"]+)"', m[1])  # an earlier name of the same icon
    return drawing(other[1]) if other else m
for n in names:
    m = drawing(n)
    if m: out[n] = re.sub(r'\s+', ' ', m[1]).strip()
    else: gone.append(n)
(here / 'shared/icons.js').write_text('/* Lucide 1.96.0, ISC License, (c) Lucide Icons and Contributors; parts from Feather, MIT License, (c) Cole Bemis. */\nwindow.PD_ICONS = ' + json.dumps(out, indent=0) + ';\n')
print(len(out), 'icons; not there:', gone)
