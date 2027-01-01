/// What a person says of the money at the banks of a company. Each form says what follows from it and what not.
library;

import '../../../../data/enterprise/accounts_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../ui/widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart';
import '../../strategy/parts/asked_acts.dart';
import '../ties/money_parts.dart' show amountSaid, titleIn;

String accountSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('enterprise.treasury.$key', args);

const _ownTransfer = 'own_transfer';

class AccountActs {
  const AccountActs(this.strings, this.desk, {required this.day});

  final Strings strings;
  final AccountsRepository desk;

  /// A day as the reader writes it.
  final String Function(String day) day;

  String _t(String key, [Map<String, Object?>? args]) => accountSay(strings, key, args);
  static String _typed(Json answers, String key) => '${answers[key] ?? ''}'.trim();

  List<(String, String, String?)> _words(Object? list) => [
    for (final one in rowsOf(list)) ('${one['key']}', titleIn(strings, one), null),
  ];

  /// [told] is what the page of the accounts was answered: its reasons, its kinds, its journals and today.
  PageAct restrict(Json account, Json told) {
    final currency =
        '${rowsOf(account['holds']).firstOrNull?['currency'] ?? account['currency'] ?? 'KWD'}';

    return askAct(
      _t('restrict.act'),
      title: _t('restrict.title', {'account': isolated('${account['name']}')}),
      body: _t('restrict.means'),
      about: account['id'],
      held: {'from_day': told['today']},
      asks: () async =>
          (_) => [
            amountAsk(strings, 'amount', _t('restrict.amount'), required: true, currency: currency),
            FormAsk.choice(
              'reason',
              _t('restrict.reason'),
              _words(told['reasons']),
              required: true,
            ),
            noteAsk('about', _t('restrict.about')),
            FormAsk.words('paper', _t('restrict.paper'), hint: _t('restrict.paperHint')),
            FormAsk.day('from_day', _t('restrict.from'), required: true),
            FormAsk.day('until_day', _t('restrict.until'), hint: _t('restrict.untilHint')),
            FormAsk.yes(
              'is_left_out',
              _t('restrict.isLeftOut'),
              hint: _t('restrict.isLeftOutHint'),
            ),
          ],
      send: (answers) => desk.restrict(account, {
        'currency': currency,
        for (final MapEntry(:key, :value) in mapOf(answers['amount']).entries) key: ?value,
        for (final key in ['reason', 'about', 'paper', 'from_day', 'until_day'])
          if (_typed(answers, key).isNotEmpty) key: _typed(answers, key),
        if (answers['is_left_out'] == true) 'is_left_out': true,
      }),
      done: _t('kept'),
    );
  }

  PageAct release(Json restriction) => askAct(
    _t('release.act'),
    title: _t('release.title'),
    record: together(strings, [
      isolated('${restriction['about']}'),
      amountSaid(strings, restriction['amount']),
    ]),
    body: _t('release.means'),
    about: restriction['id'],
    asks: () async =>
        (_) => [noteAsk('why', _t('why'), hint: _t('whyHint'))],
    send: (answers) => desk.release(restriction, _typed(answers, 'why')),
    done: _t('kept'),
  );

  PageAct connect(Json account, Json told) => askAct(
    _t(account['journal'] == null ? 'journal.act' : 'journal.change'),
    title: _t('journal.title', {'account': isolated('${account['name']}')}),
    body: _t('journal.means'),
    about: account['id'],
    held: {'journal': mapOf(account['journal'])['key'] ?? _none},
    asks: () async =>
        (_) => [
          FormAsk.choice('journal', _t('journal.field'), [
            (_none, _t('journal.noneOfThem'), null),
            for (final one in rowsOf(told['journals'])) ('${one['key']}', '${one['name']}', null),
          ], required: true),
        ],
    send: (answers) =>
        desk.connect(account, answers['journal'] == _none ? null : _typed(answers, 'journal')),
    done: _t('kept'),
  );

  PageAct say(Json movement, Json told) {
    final sides = rowsOf(movement['other_sides']);

    return askAct(
      _t('say.act'),
      title: _t('say.title'),
      record: together(strings, [
        if (movement['words'] != null) isolated('${movement['words']}'),
        isolated(day('${movement['day']}')),
        amountSaid(strings, movement['amount']),
      ]),
      body: _t('say.means'),
      about: movement['id'],
      held: {
        'is_a': ?mapOf(movement['is_a'])['key'] ?? (sides.isEmpty ? null : _ownTransfer),
        'other_side': sides.length == 1 ? '${sides.single['id']}' : _none,
        'about': ?movement['said'],
      },
      asks: () async =>
          (answers) => [
            FormAsk.choice('is_a', _t('say.field'), _words(told['kinds']), required: true),
            if (answers['is_a'] == _ownTransfer && sides.isNotEmpty)
              FormAsk.choice('other_side', _t('say.side'), [
                (_none, _t('say.notSeen'), null),
                for (final side in sides)
                  (
                    '${side['id']}',
                    _t('at', {
                      'account': isolated('${side['account']}'),
                      'day': isolated(day('${side['day']}')),
                    }),
                    null,
                  ),
              ], hint: _t('say.sideHint')),
            FormAsk.words('about', _t('say.about')),
          ],
      send: (answers) => desk.say(movement, {
        'is_a': answers['is_a'],
        if (_typed(answers, 'about').isNotEmpty) 'about': _typed(answers, 'about'),
        // Nothing where it was chosen that there is none, which takes away one that was said.
        if (answers['is_a'] == _ownTransfer && sides.isNotEmpty)
          'other_side': int.tryParse(_typed(answers, 'other_side')),
      }),
      done: _t('kept'),
    );
  }

  PageAct takeBack(Json movement) => askAct(
    _t('undo.act'),
    title: _t('undo.title'),
    record: together(strings, [
      titleIn(strings, movement['is_a']),
      isolated(day('${movement['day']}')),
      amountSaid(strings, movement['amount']),
    ]),
    body: _t('undo.means'),
    about: movement['id'],
    asks: () async =>
        (_) => const <FormAsk>[],
    send: (_) => desk.takeBack(movement),
    done: _t('kept'),
  );

  /// Chosen on purpose, and told apart from a question nobody answered.
  static const _none = 'none';
}
