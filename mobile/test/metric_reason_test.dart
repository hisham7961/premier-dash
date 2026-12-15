/// Why a figure is missing, as a reader of either language actually sees it.
///
/// The server sends two things about a refusal: `reason`, a machine code, and `detail` /
/// `detail_ar`, the same refusal written out. The handset read only the code and printed it —
/// so a business owner saw `never_synced` under a blank tile, in Arabic as well as English,
/// while the web has shown a translated sentence since cycle 1.
///
/// This holds the rule that replaced it, and the order inside it, which is the part a
/// careless fix gets wrong in either direction: a dictionary that is never consulted prints
/// English on an Arabic screen, and a server sentence that is never consulted means a reason
/// this build has no entry for degrades to nothing at all.
library;

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/metric.dart';

Metric refusal(String reason, {String? detail, String? detailAr}) => Metric.from({
  'state': 'unavailable',
  'value': null,
  'reason': reason,
  'detail': ?detail,
  'detail_ar': ?detailAr,
});

void main() {
  const en = Strings(Locale('en'));
  const ar = Strings(Locale('ar'));

  group('reasonText', () {
    test('a code the dictionary names is answered in the reader\'s language', () {
      final metric = refusal(
        'never_synced',
        detail: 'This data has not been synchronised from Odoo yet.',
        detailAr: 'لم تتم مزامنة هذه البيانات من أودو بعد.',
      );

      expect(metric.reasonText(false, en.or, ''), 'Nothing has been synchronised yet');
      expect(metric.reasonText(true, ar.or, ''), 'لم تتم أي مزامنة بعد');
    });

    test('the new coverage refusal is named in both languages', () {
      final metric = refusal('before_coverage');

      expect(metric.reasonText(false, en.or, ''), 'Older than the imported history reaches');
      expect(metric.reasonText(true, ar.or, ''), 'أقدم من امتداد التاريخ المستورد');
    });

    /// The failure this replaced: the code itself, on screen.
    test('the machine code is never what comes back', () {
      for (final code in ['never_synced', 'before_coverage', 'missing_exchange_rate']) {
        expect(refusal(code).reasonText(false, en.or, ''), isNot(code));
        expect(refusal(code).reasonText(true, ar.or, ''), isNot(code));
      }
    });

    test('a code this build has no entry for falls back to the server\'s own sentence', () {
      final metric = refusal(
        'some_reason_from_a_newer_backend',
        detail: 'The backend explained itself.',
        detailAr: 'شرح النظام السبب.',
      );

      expect(metric.reasonText(false, en.or, ''), 'The backend explained itself.');
      expect(metric.reasonText(true, ar.or, ''), 'شرح النظام السبب.');
    });

    test('a code with neither an entry nor a sentence returns nothing to print', () {
      expect(refusal('some_reason_from_a_newer_backend').reasonText(false, en.or, ''), isNull);
    });

    test('a figure that is not refused has no reason at all', () {
      final ok = Metric.from({'state': 'ok', 'value': '100.000', 'currency': 'KWD'});

      expect(ok.reasonText(false, en.or, ''), isNull);
    });
  });
}
