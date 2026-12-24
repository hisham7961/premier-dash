/// What the pieces of the strategic center say, each in a file of its own.
///
/// A key that stands in two of them does not compile. The tests of the dictionary read these files
/// beside `strings.dart`.
library;

import 'board.dart';
import 'chances.dart';
import 'cso.dart';
import 'fetch.dart';
import 'group.dart';
import 'guard.dart';
import 'know.dart';
import 'lawfind.dart';
import 'look.dart';
import 'markets.dart';
import 'office.dart';
import 'parts.dart';
import 'phone.dart';
import 'plans.dart';
import 'presence.dart';
import 'rivals.dart';
import 'spend.dart';
import 'web.dart';

const Map<String, String> strategyEn = {
  ...webEn,
  ...phoneEn,
  ...partsEn,
  ...fetchEn,
  ...spendEn,
  ...knowEn,
  ...lookEn,
  ...presenceEn,
  ...rivalsEn,
  ...marketsEn,
  ...chancesEn,
  ...guardEn,
  ...plansEn,
  ...groupEn,
  ...lawfindEn,
  ...boardEn,
  ...officeEn,
  ...csoEn,
};

const Map<String, String> strategyAr = {
  ...webAr,
  ...phoneAr,
  ...partsAr,
  ...fetchAr,
  ...spendAr,
  ...knowAr,
  ...lookAr,
  ...presenceAr,
  ...rivalsAr,
  ...marketsAr,
  ...chancesAr,
  ...guardAr,
  ...plansAr,
  ...groupAr,
  ...lawfindAr,
  ...boardAr,
  ...officeAr,
  ...csoAr,
};
