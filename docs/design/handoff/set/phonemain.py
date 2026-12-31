#!/usr/bin/env python3
"""phonemain.py KEY [test/a_test.dart …]   writes what the standing app of wt/KEY begins with (tmp/phone/KEY/main.dart): the pages alone, or named files of tests as well.
The pages are drawn by test/live_pages.dart, which stays as it is. The tests run in the app that is up, by the compiler that has read everything already, so
that they want no second one (1.6 gigabytes and most of a minute). Written anew only where it says something else than before."""
import json,os,sys
key,*tests=sys.argv[1:]; S='/tmp/premier-v4'; M=f'{S}/wt/{key}/mobile'; own=f'{S}/tmp/phone/{key}'; main=own+'/main.dart'
said=f"""// Written by tools/phonemain.py. What the standing app of wt/{key} begins with.
// ignore_for_file: type=lint
import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'file://{M}/test/live_pages.dart' as pages;
"""+''.join(f"import 'file://{M}/{t}' as t{i};\n" for i,t in enumerate(tests))+"""
void main() {
  final ask = Platform.environment['SHOT_ASK']!;
  final said = jsonDecode(File(ask).readAsStringSync()) as Map;
  if (said['TESTS'] == null) return pages.main();
  tearDownAll(() => File('$ask.done').writeAsStringSync('the tests have run'));
"""+''.join(f"  group('{t}', t{i}.main);\n" for i,t in enumerate(tests))+"}\n"
os.makedirs(own,exist_ok=True)
if not os.path.exists(main) or open(main,encoding='utf8').read()!=said: open(main,'w',encoding='utf8').write(said)
