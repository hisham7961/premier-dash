/// What the pieces of the connectivity center say, each in a file of its own.
///
/// A key that stands in two of them does not compile. The tests of the dictionary read these files beside
/// `strings.dart`, and `enterprise_frame_test.dart` fails for a file that is not joined here. Those with the
/// words of the web are written by `tools/v6/phone_words.mjs enterprise/<piece>`.
library;

import 'acts.dart';
import 'base.dart';
import 'builder.dart';
import 'builder_phone.dart';
import 'center.dart';
import 'center_phone.dart';
import 'files.dart';
import 'files_phone.dart';
import 'ground.dart';
import 'ground_phone.dart';
import 'hub.dart';
import 'hub_phone.dart';
import 'links.dart';
import 'marketing.dart';
import 'supply.dart';
import 'ties.dart';
import 'treasury.dart';
import 'trust.dart';

const Map<String, String> enterpriseEn = {
  ...actsEn,
  ...baseEn,
  ...builderEn,
  ...builderPhoneEn,
  ...centerEn,
  ...centerPhoneEn,
  ...filesEn,
  ...filesPhoneEn,
  ...groundEn,
  ...groundPhoneEn,
  ...hubEn,
  ...hubPhoneEn,
  ...linksEn,
  ...marketingEn,
  ...supplyEn,
  ...tiesEn,
  ...treasuryEn,
  ...trustEn,
};

const Map<String, String> enterpriseAr = {
  ...actsAr,
  ...baseAr,
  ...builderAr,
  ...builderPhoneAr,
  ...centerAr,
  ...centerPhoneAr,
  ...filesAr,
  ...filesPhoneAr,
  ...groundAr,
  ...groundPhoneAr,
  ...hubAr,
  ...hubPhoneAr,
  ...linksAr,
  ...marketingAr,
  ...supplyAr,
  ...tiesAr,
  ...treasuryAr,
  ...trustAr,
};
