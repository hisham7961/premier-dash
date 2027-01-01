/// What the pieces of the connectivity center say, each in a file of its own.
///
/// A key that stands in two of them does not compile. The tests of the dictionary read these files beside
/// `strings.dart`, and `enterprise_frame_test.dart` fails for a file that is not joined here. Those with the
/// words of the web are written by `tools/v6/phone_words.mjs enterprise/<piece>`.
library;

import 'acts.dart';
import 'assure.dart';
import 'assure_phone.dart';
import 'base.dart';
import 'builder.dart';
import 'builder_phone.dart';
import 'center.dart';
import 'center_phone.dart';
import 'commerce.dart';
import 'supply_phone.dart';
import 'tech_phone.dart';
import 'terms.dart';
import 'terms_phone.dart';
import 'files.dart';
import 'files_phone.dart';
import 'ground.dart';
import 'ground_phone.dart';
import 'hub.dart';
import 'hub_phone.dart';
import 'keep.dart';
import 'keep_phone.dart';
import 'links.dart';
import 'plan.dart';
import 'plan_phone.dart';
import 'tech.dart';
import 'marketing.dart';
import 'ops.dart';
import 'ops_phone.dart';
import 'reports.dart';
import 'supply.dart';
import 'ties.dart';
import 'ties_phone.dart';
import 'tower.dart';
import 'treasury.dart';
import 'treasury_phone.dart';
import 'trust.dart';
import 'whatif.dart';

const Map<String, String> enterpriseEn = {
  ...actsEn,
  ...assureEn,
  ...assurePhoneEn,
  ...baseEn,
  ...builderEn,
  ...builderPhoneEn,
  ...centerEn,
  ...centerPhoneEn,
  ...commerceEn,
  ...termsEn,
  ...termsPhoneEn,
  ...filesEn,
  ...filesPhoneEn,
  ...groundEn,
  ...groundPhoneEn,
  ...hubEn,
  ...hubPhoneEn,
  ...keepEn,
  ...keepPhoneEn,
  ...linksEn,
  ...techEn,
  ...supplyPhoneEn,
  ...techPhoneEn,
  ...planEn,
  ...planPhoneEn,
  ...marketingEn,
  ...opsEn,
  ...opsPhoneEn,
  ...reportsEn,
  ...supplyEn,
  ...tiesEn,
  ...tiesPhoneEn,
  ...towerEn,
  ...treasuryEn,
  ...treasuryPhoneEn,
  ...trustEn,
  ...whatifEn,
};

const Map<String, String> enterpriseAr = {
  ...actsAr,
  ...assureAr,
  ...assurePhoneAr,
  ...baseAr,
  ...builderAr,
  ...builderPhoneAr,
  ...centerAr,
  ...centerPhoneAr,
  ...commerceAr,
  ...termsAr,
  ...termsPhoneAr,
  ...filesAr,
  ...filesPhoneAr,
  ...groundAr,
  ...groundPhoneAr,
  ...hubAr,
  ...hubPhoneAr,
  ...keepAr,
  ...keepPhoneAr,
  ...linksAr,
  ...techAr,
  ...supplyPhoneAr,
  ...techPhoneAr,
  ...planAr,
  ...planPhoneAr,
  ...marketingAr,
  ...opsAr,
  ...opsPhoneAr,
  ...reportsAr,
  ...supplyAr,
  ...tiesAr,
  ...tiesPhoneAr,
  ...towerAr,
  ...treasuryAr,
  ...treasuryPhoneAr,
  ...trustAr,
  ...whatifAr,
};
