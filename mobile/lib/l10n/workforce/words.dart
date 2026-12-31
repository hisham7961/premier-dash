/// What the pieces of the workforce center say, each in a file of its own.
///
/// A key that stands in two of them does not compile. The tests of the dictionary read these files
/// beside `strings.dart`. Those with the words of the web are written by `tools/v6/phone_words.mjs`.
library;

import 'academy.dart';
import 'academy_phone.dart';
import 'acts.dart';
import 'arrange.dart';
import 'chief.dart';
import 'cost.dart';
import 'cost_phone.dart';
import 'gov.dart';
import 'gov_phone.dart';
import 'memory.dart';
import 'office.dart';
import 'office_phone.dart';
import 'ops.dart';
import 'ops_phone.dart';
import 'parts.dart';
import 'people.dart';
import 'people_phone.dart';
import 'quality.dart';
import 'shell.dart';
import 'shell_phone.dart';
import 'skills.dart';
import 'studio.dart';
import 'studio_phone.dart';
import 'talk.dart';
import 'talk_phone.dart';
import 'work.dart';
import 'work_phone.dart';

const Map<String, String> workforceEn = {
  ...actsEn,
  ...shellEn,
  ...shellPhoneEn,
  ...partsEn,
  ...officeEn,
  ...officePhoneEn,
  ...peopleEn,
  ...peoplePhoneEn,
  ...studioEn,
  ...studioPhoneEn,
  ...skillsEn,
  ...workEn,
  ...workPhoneEn,
  ...opsEn,
  ...opsPhoneEn,
  ...talkEn,
  ...talkPhoneEn,
  ...academyEn,
  ...academyPhoneEn,
  ...memoryEn,
  ...chiefEn,
  ...arrangeEn,
  ...costEn,
  ...costPhoneEn,
  ...govEn,
  ...govPhoneEn,
  ...qualityEn,
};

const Map<String, String> workforceAr = {
  ...actsAr,
  ...shellAr,
  ...shellPhoneAr,
  ...partsAr,
  ...officeAr,
  ...officePhoneAr,
  ...peopleAr,
  ...peoplePhoneAr,
  ...studioAr,
  ...studioPhoneAr,
  ...skillsAr,
  ...workAr,
  ...workPhoneAr,
  ...opsAr,
  ...opsPhoneAr,
  ...talkAr,
  ...talkPhoneAr,
  ...academyAr,
  ...academyPhoneAr,
  ...memoryAr,
  ...chiefAr,
  ...arrangeAr,
  ...costAr,
  ...costPhoneAr,
  ...govAr,
  ...govPhoneAr,
  ...qualityAr,
};
