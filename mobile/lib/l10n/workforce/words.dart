/// What the pieces of the workforce center say, each in a file of its own.
///
/// A key that stands in two of them does not compile. The tests of the dictionary read these files
/// beside `strings.dart`. Those with the words of the web are written by `tools/v6/phone_words.mjs`.
library;

import 'academy.dart';
import 'arrange.dart';
import 'chief.dart';
import 'cost.dart';
import 'cost_phone.dart';
import 'gov.dart';
import 'gov_phone.dart';
import 'memory.dart';
import 'office.dart';
import 'ops.dart';
import 'parts.dart';
import 'people.dart';
import 'quality.dart';
import 'quality_phone.dart';
import 'shell.dart';
import 'shell_phone.dart';
import 'skills.dart';
import 'studio.dart';
import 'talk.dart';
import 'work.dart';

const Map<String, String> workforceEn = {
  ...shellEn,
  ...shellPhoneEn,
  ...partsEn,
  ...officeEn,
  ...peopleEn,
  ...studioEn,
  ...skillsEn,
  ...workEn,
  ...opsEn,
  ...talkEn,
  ...academyEn,
  ...memoryEn,
  ...chiefEn,
  ...arrangeEn,
  ...costEn,
  ...costPhoneEn,
  ...govEn,
  ...govPhoneEn,
  ...qualityEn,
  ...qualityPhoneEn,
};

const Map<String, String> workforceAr = {
  ...shellAr,
  ...shellPhoneAr,
  ...partsAr,
  ...officeAr,
  ...peopleAr,
  ...studioAr,
  ...skillsAr,
  ...workAr,
  ...opsAr,
  ...talkAr,
  ...academyAr,
  ...memoryAr,
  ...chiefAr,
  ...arrangeAr,
  ...costAr,
  ...costPhoneAr,
  ...govAr,
  ...govPhoneAr,
  ...qualityAr,
  ...qualityPhoneAr,
};
