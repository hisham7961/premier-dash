#!/usr/bin/env python3
"""Writes mobile/test/strategy_still_to_come.dart anew: the pages of the strategic center that the server and the web
have and the phone has not. Run by the lead after pages were joined. Once the phone has them all the list is empty,
and `--none` fails for as long as it is not."""
import pathlib
import re
import sys

here = pathlib.Path(__file__).resolve().parents[2]
there = re.findall(r"new Page\('(strategy\.[\w.]+)'", (here / 'backend/app/Domain/Navigation/Pages/StrategyPages.php').read_text())
phone = set(re.findall(r"'(strategy\.[\w.]+)':", (here / 'mobile/lib/models/strategy_pages.dart').read_text()))
waits = [page for page in there if page not in phone]

(here / 'mobile/test/strategy_still_to_come.dart').write_text(
    '''/// Pages of the strategic center that the web has and this app has not yet. Written by `tools/v5/phone_waits.py`.
/// None is left when the center is finished.
library;

const strategyStillToCome = <String>{'''
    + ('\n' + ''.join(f"  '{page}',\n" for page in waits) if waits else '')
    + '};\n'
)
print(f'{len(waits)} pages of the center are not on the phone yet')
sys.exit(1 if waits and '--none' in sys.argv else 0)
