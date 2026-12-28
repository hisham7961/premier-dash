#!/bin/bash
# peekdart.sh FILE LINE 'DART EXPRESSION' 'PART OF THE TEST NAME' [WIDTH] — prints the expression before that line once, then puts the file back.
# Texts on screen: tester.widgetList(find.byType(RichText)).map((w) => (w as RichText).text.toPlainText()).toList()
cd /tmp/premier-v4/wt/int/mobile || exit 1
cp "$1" /tmp/premier-v4/tmp/peekdart.orig
python3 - "$1" "$2" "$3" <<'P'
import sys
p,l,e=sys.argv[1],int(sys.argv[2]),sys.argv[3]
if e=='T': e="tester.allWidgets.where((w) => w.runtimeType.toString() == 'RichText').map((w) => (w as dynamic).text.toPlainText()).toList()"
L=open(p,encoding='utf-8').read().split('\n')
L.insert(l-1,"    // ignore: avoid_print\n    print('PEEK ' + (%s).toString().replaceAll('\\n', ' / '));" % e)
open(p,'w',encoding='utf-8').write('\n'.join(L))
P
nice -n 5 timeout 280 /opt/flutter/bin/flutter test --plain-name "$4" "$1" 2>&1 | grep -A3 "PEEK\|Error:" | cut -c1-"${5:-1200}" | head -"${6:-6}"
cp /tmp/premier-v4/tmp/peekdart.orig "$1"
