/// The credits against one tax as the server answers them: one for tax paid in an invented country,
/// with the limit a rule sets for it, one nobody has settled and one that belongs elsewhere. Every
/// name, rule and amount is invented.
library;

import 'legal_screen.dart';

const exampleland = {'id': 20, 'name': 'Exampleland', 'name_ar': 'بلد المثال'};

Map<String, dynamic> _credit(int id, String amount, [Map<String, dynamic> over = const {}]) => {
  'credit_id': id,
  'period': {'from': '2026-07-01', 'to': '2026-09-30'},
  'amount': estimate(amount),
  'eligibility': 'eligible',
  'evidence_kind': null,
  'evidence_is_referenced': true,
  'taxed_in': null,
  'reasons': <dynamic>[],
  'remark': null,
  'remark_ar': null,
  ...over,
};

Map<String, dynamic> _because(String en, String ar) => {
  'reasons': [
    {'code': 'example', 'reason': en, 'reason_ar': ar},
  ],
};

/// [country] is the one a limit holds for. Without it the limit is for every other country together.
Map<String, dynamic> creditsOfATax({Map<String, dynamic>? country = exampleland}) => {
  'counted': [
    _credit(71, '500.000', {
      'taxed_in': exampleland,
      'remark': 'Only a part of it is counted, up to the limit.',
      'remark_ar': 'لا يُحسب منه إلا ما يبلغ الحد.',
    }),
  ],
  'review_required': [
    _credit(
      72,
      '90.000',
      _because('Nobody has settled whether it may be taken.', 'لم يُحسم هل يجوز أخذه.'),
    ),
  ],
  'excluded': [_credit(73, '40.000', _because('It belongs to other days.', 'يخص أياماً أخرى.'))],
  'credits_applied': estimate('300.000'),
  'liability_after_credits': estimate('900.000'),
  'credit_unused': estimate('200.000'),
  'limits': [
    {
      'key': country == null ? 'credit_limit' : 'credit_limit:YY',
      'country': country,
      'income': money('3000.000'),
      'claimed': money('500.000'),
      'limit': money('300.000'),
      'counted': money('300.000'),
      'how': 'The tax here on what was earned there: 3,000.000 KWD at 10%.',
      'how_ar': 'الضريبة هنا على ما كُسب هناك: 3,000.000 KWD بنسبة 10%.',
      'rule_key': 'corporate_tax.credit',
      'rule_version_id': 91,
    },
  ],
};
