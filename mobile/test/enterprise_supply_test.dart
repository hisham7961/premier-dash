import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/ui/screens/enterprise/supply/supply_rules_screen.dart';

import 'enterprise_screen.dart';

typedef _Json = Map<String, dynamic>;

const _at = '/enterprise/companies/1/supply-rules';
const _stock = '/enterprise/companies/1/stock-differences';

_Json _said(String text) => {'key': 'x', 'text': text, 'text_ar': 'ع $text'};
_Json _word(String value, String title) => {'value': value, 'title': _said(title)};

_Json _rule(int id, [_Json over = const {}]) => {
  'id': id,
  'kind': _word('dividing', 'How a bill of the way is shared out'),
  'state': _word('holds', 'Holds'),
  'version': 1,
  'why': 'The forwarder bills so',
  'store': null,
  'bill': _word('freight', 'Freight'),
  'consignment': null,
  'by': _word('weight', 'Weight'),
  'shares': <Object>[],
  'says': <Object>[],
  'proposed_by': 'First Person',
  'proposed_at': '2026-12-01T08:00:00Z',
  'decided_by': 'Second Person',
  'decided_at': '2026-12-02T08:00:00Z',
  ...over,
};

_Json _meta({bool may = true}) => {
  'may_say': may,
  'currency': 'KWD',
  'usual_weights': {'quality': 25, 'price': 25, 'fulfilment': 25, 'reliability': 25},
  'bills': [_word('freight', 'Freight')],
  'drivers': [_word('weight', 'Weight'), _word('share', 'Approved shares')],
  'parts': [_word('quality', 'Quality'), _word('price', 'Price')],
  'of_a_store': [_word('pieces', 'Pieces it holds')],
  'stores': [
    {'value': 'source:1/main', 'title': 'Main store'},
  ],
};

const _reading = ['enterprise.view', 'enterprise.view_supply', 'inventory.view'];
const _agrees = {
  'data': <Object>[],
  'meta': {'may_look': false, 'compared': 3, 'found': <Object>[]},
};

void main() {
  testWidgets('what waits stands before what holds, and one that holds is ended', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => SupplyRulesScreen(auth: auth, filters: filters),
      permissions: [..._reading, 'enterprise.keep_terms'],
      answers: {
        _at: {
          'data': [
            _rule(1, {
              'state': _word('proposed', 'Waits for a yes'),
              'consignment': 'SEA-1',
              'by': _word('share', 'Approved shares'),
              'shares': [
                {'article': 'LIGHT', 'part': '25'},
              ],
              'decided_by': null,
            }),
            _rule(2),
          ],
          'meta': _meta(),
        },
        _stock: _agrees,
        'POST $_at/2/end': {'data': <String, Object>{}},
      },
    );
    expect(find.textContaining('3 in all, none differs'), findsWidgets);

    // The rule that holds for every consignment is read on its thread.
    await tester.tap(find.bySemanticsLabel(RegExp('^Freight. Weight')));
    await tester.pumpAndSettle();
    for (final words in ['Waits for a yes', 'SEA-1', 'LIGHT', 'Every consignment']) {
      expect(screen.says(words), isTrue, reason: words);
    }
    await screen.tap('End it');
    await screen.send('End it');
    expect(screen.asked.where((one) => one.method == 'POST'), hasLength(1));
  });

  testWidgets('a way to share out a bill is proposed with its reason', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => SupplyRulesScreen(auth: auth, filters: filters),
      permissions: [..._reading, 'enterprise.keep_terms'],
      answers: {
        _at: {
          'data': <Object>[],
          'meta': {..._meta(), 'stores': <Object>[]},
        },
        _stock: _agrees,
        'POST $_at': {'data': <String, Object>{}},
      },
    );

    await screen.tap('Share out a bill');
    await screen.tap('Kind of bill');
    await screen.tap('Freight');
    await screen.tap('Shared out by');
    expect(screen.says('Approved shares'), isFalse, reason: 'shares belong to one consignment');
    await screen.tap('Weight');
    await screen.enter('Why', 'The forwarder bills by weight');
    await screen.send('Propose');
    expect(screen.asked.lastWhere((one) => one.method == 'POST').body, {
      'kind': 'dividing',
      'bill': 'freight',
      'by': 'weight',
      'why': 'The forwarder bills by weight',
    });
  });

  testWidgets('the weights say what they come to while they are typed', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => SupplyRulesScreen(auth: auth, filters: filters),
      permissions: [..._reading, 'enterprise.keep_terms'],
      answers: {
        _at: {
          'data': <Object>[],
          'meta': {..._meta(), 'stores': <Object>[]},
        },
        _stock: _agrees,
        'POST $_at': {'data': <String, Object>{}},
      },
    );

    await screen.tap('Weigh the score');
    expect(screen.says('Together 50% of 100%'), isTrue);
    await screen.enter('Quality', '62.5');
    expect(screen.says('Together 87.5% of 100%'), isTrue);
    await screen.enter('Price', '37.5');
    expect(screen.says('Together 100% of 100%'), isTrue);
    await screen.enter('Why', 'What arrives whole matters most');
    await screen.send('Propose');
    expect(screen.asked.lastWhere((one) => one.method == 'POST').body, {
      'kind': 'score',
      'weights': {'quality': '62.5', 'price': '37.5'},
      'why': 'What arrives whole matters most',
    });
  });

  testWidgets('a count that differs is looked at with both numbers as they were read', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => SupplyRulesScreen(auth: auth, filters: filters),
      permissions: _reading,
      answers: {
        _at: {'data': <Object>[], 'meta': _meta(may: false)},
        _stock: {
          'data': [
            {
              'article': 5,
              'name': 'Rose soap',
              'counted': '100',
              'in_books': '120',
              'more': '-20',
              'counted_on': '2026-12-20',
              'look': null,
            },
          ],
          'meta': {
            'may_look': true,
            'found': [_word('broken', 'Broken')],
          },
        },
        'POST $_stock/looks': {'data': <String, Object>{}},
      },
    );

    expect(screen.says('Share out a bill'), isFalse);
    expect(screen.says('Nobody looked yet'), isTrue);
    await screen.tap('Write down what it was');
    await screen.tap('It was');
    await screen.tap('Broken');
    await screen.enter('What you found', 'A box fell down');
    await screen.send('Keep it');
    expect(screen.asked.lastWhere((one) => one.method == 'POST').body, {
      'article': 5,
      'counted': '100',
      'in_books': '120',
      'found': 'broken',
      'note': 'A box fell down',
    });
  });
}
