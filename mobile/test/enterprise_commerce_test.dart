import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/ui/screens/enterprise/commerce/price_rules_screen.dart';

import 'enterprise_screen.dart';

typedef _Json = Map<String, dynamic>;

const _at = '/enterprise/companies/1/price-rules';

_Json _said(String text) => {'key': 'x', 'text': text, 'text_ar': 'ع $text'};
_Json _word(String value, String title) => {'value': value, 'title': _said(title)};

_Json _rule(int id, [_Json over = const {}]) => {
  'id': id,
  'kind': _word('floor', 'Least price'),
  'state': _word('holds', 'Holds'),
  'version': 1,
  'article': {'id': 4, 'name': 'Rose soap'},
  'store': null,
  'amount': {'state': 'ok', 'value': '4.500', 'currency': 'KWD', 'decimals': 3},
  'percent': null,
  'reason': _word('cost', 'Cost'),
  'why': 'Below it nothing is left',
  'until': null,
  'proposed_by': 'First Person',
  'proposed_at': '2026-12-01T08:00:00Z',
  'decided_by': 'Second Person',
  'decided_at': '2026-12-02T08:00:00Z',
  ...over,
};

_Json _meta({bool may = true}) => {
  'may_propose': may,
  'currency': 'KWD',
  'reasons': [_word('cost', 'Cost')],
  'stores': [
    {'value': 9, 'title': 'Second store'},
  ],
};

const _reading = ['enterprise.view', 'enterprise.view_commerce'];

void main() {
  testWidgets('what waits stands before what holds, and one that holds is ended', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => PriceRulesScreen(auth: auth, filters: filters),
      permissions: [..._reading, 'enterprise.keep_terms'],
      answers: {
        _at: {
          'data': [
            _rule(1, {
              'state': _word('proposed', 'Waits for a second person'),
              'article': null,
              'amount': null,
              'percent': '12.5',
              'store': {'id': 9, 'name': 'Second store'},
              'decided_by': null,
            }),
            _rule(2),
          ],
          'meta': _meta(),
        },
        'POST $_at/2/end': {'data': <String, Object>{}},
      },
    );

    for (final words in ['Waits for a second person', 'Every article', 'Rose soap']) {
      expect(screen.says(words), isTrue, reason: words);
    }
    await screen.tap('Rose soap');
    await screen.tap('End it');
    await screen.send('End it');
    expect(screen.asked.where((one) => one.method == 'POST'), hasLength(1));
  });

  testWidgets('a difference that is meant is proposed with its reason', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => PriceRulesScreen(auth: auth, filters: filters),
      permissions: [..._reading, 'enterprise.keep_terms'],
      answers: {
        _at: {'data': <Object>[], 'meta': _meta()},
        'POST $_at': {'data': <String, Object>{}},
      },
    );

    await screen.tap('Say why a price differs');
    await screen.enter('Up to this much of the price', '10');
    await screen.tap('Reason');
    await screen.tap('Cost');
    await screen.enter('Why', 'Delivery costs more there');
    await screen.send('Propose');
    expect(screen.asked.lastWhere((one) => one.method == 'POST').body, {
      'kind': 'differs',
      'percent': '10',
      'reason': 'cost',
      'why': 'Delivery costs more there',
    });
  });

  testWidgets('with every rule over, what that means leads', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => PriceRulesScreen(auth: auth, filters: filters),
      permissions: _reading,
      answers: {
        _at: {
          'data': [
            _rule(2, {'state': _word('ended', 'Ended')}),
          ],
          'meta': _meta(may: false),
        },
      },
    );
    expect(screen.says('In force'), isTrue);
    expect(screen.says('Without a least price the audit still finds'), isTrue);
    expect(screen.says('No longer in force'), isTrue);
  });

  testWidgets('whoever only reads is offered nothing to press', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => PriceRulesScreen(auth: auth, filters: filters),
      permissions: _reading,
      answers: {
        _at: {
          'data': [_rule(2)],
          'meta': _meta(may: false),
        },
      },
    );

    expect(screen.says('Rose soap'), isTrue);
    expect(screen.says('End it'), isFalse);
    expect(screen.says('Say why a price differs'), isFalse);
  });
}
