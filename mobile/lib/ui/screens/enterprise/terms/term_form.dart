/// What is done with a term: its draft is changed, somebody else is asked to look, it is dropped, taken up again
/// or ended, and what the other side credited is entered. What a kind asks for is told by the server.
library;

import '../../../../data/enterprise/terms_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/compliance_forms.dart' show figureTyped;
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/choosing.dart';
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show amountAsk;
import '../../legal/rule_asks.dart' show everyCountry;
import '../../strategy/parts/asked_acts.dart';
import 'term_words.dart';

const _inBody = 'body.';
const _articles = {'articles', 'not_articles'};

class TermForm {
  const TermForm(this.strings, this.terms);

  final Strings strings;
  final TermsRepository terms;

  String _t(String key, [Map<String, Object?>? args]) => termSay(strings, key, args);

  List<Choice> _choices(Object? several) => [
    for (final one in rowsOf(several)) ('${one['value']}', wordOf(strings, one), null),
  ];

  Choice? _one(Object? held) =>
      held == null ? null : ('${mapOf(held)['value']}', wordOf(strings, held), null);

  Future<List<Choice>> _found(Future<List<Json>> asked) async => _choices(await asked);

  FormAsk _number(String name, String label, {String? hint, bool required = false}) =>
      FormAsk.words(name, _t(label), hint: hint, number: true, required: required);

  /// The boxes of one line of a list, and how the line reads once it is filled in.
  FormAsk _lines(String name, String label, String type) => linesAsk(
    name,
    label,
    add: _t(type == 'windows' ? 'oneMoreWindow' : 'oneMoreStep'),
    asks: (_) => switch (type) {
      'steps' => [
        _number('from', 'stepFrom', required: true),
        _number('percent', 'stepPercent', hint: _t('stepsHint')),
        _number('sum', 'stepSum'),
        _number('each', 'stepEach'),
        yesNoAsk(strings, 'is_over', _t('stepOver')),
      ],
      'levels' => [
        _number('below', 'levelBelow', required: true),
        _number('percent', 'levelPercent', required: true),
      ],
      _ => [
        FormAsk.choice('day', _t('windowDay'), [
          for (var day = 0; day < 7; day++) ('$day', weekdayOf(strings, day), null),
        ], required: true),
        FormAsk.words('from', _t('windowFrom'), hint: '02:00', required: true),
        FormAsk.words('to', _t('windowTo'), hint: '04:00', required: true),
      ],
    },
    said: (line) => switch (type) {
      'steps' => (
        '${_t('stepFrom')} ${isolated('${line['from'] ?? ''}')}',
        isolated(
          line['percent'] != null ? '${line['percent']}%' : '${line['sum'] ?? line['each'] ?? ''}',
        ),
      ),
      'levels' => (
        _t('level', {'below': '${line['below'] ?? ''}', 'percent': '${line['percent'] ?? ''}'}),
        null,
      ),
      _ => (
        weekdayOf(strings, int.tryParse('${line['day']}') ?? 0),
        isolated('${line['from'] ?? ''}-${line['to'] ?? ''}'),
      ),
    },
  );

  FormAsk _field(Json field) {
    final (name, label) = ('$_inBody${field['key']}', wordOf(strings, field));
    final hint = field['is_needed'] == true ? null : _t('mayStayOpen');

    return switch ('${field['type']}') {
      final type && ('steps' || 'levels' || 'windows') => _lines(name, label, type),
      'countries' => severalAsk(name, label, everyCountry(strings), hint: hint),
      'articles' => severalAsk(
        name,
        label,
        const [],
        hint: hint,
        search: (words) => _found(terms.articles(words: words)),
      ),
      'choice' => FormAsk.choice(name, label, _choices(field['choices']), hint: hint),
      'flag' => yesNoAsk(strings, name, label, hint: hint),
      final type => FormAsk.words(name, label, hint: hint, number: type != 'currency'),
    };
  }

  /// What a draft says, box by box. A box left empty says that the contract leaves it open.
  PageAct change(Json one) {
    final kind = '${mapOf(one['kind'])['value']}';
    final body = mapOf(one['body']);

    return PageAct.asking(_t('change'), (page) async {
      final ids = [for (final key in _articles) ...?(body[key] as List?)];
      final (offered, known) = await (
        terms.choices(),
        ids.isEmpty ? Future.value(<Json>[]) : terms.articles(ids: ids),
      ).wait;
      if (!page.mounted) return;
      final asked = [
        for (final field in rowsOf(mapOf(offered['forms'])[kind])) _field(field),
        if (kind == 'price_list')
          FormAsk.choice(
            'table',
            _t('table'),
            _choices(offered['tables']),
            hint: rowsOf(offered['tables']).isEmpty
                ? _t('noTable')
                : idOf(one['prices'] ?? 0) > 0
                ? _t('tableHeld', {'n': '${one['prices']}'})
                : _t('tableHint'),
          ),
        for (final (name, which) in const [('supplier', 'suppliers'), ('source', 'sources')])
          pickAsk(
            name,
            _t(name),
            hint: _t('partHint'),
            search: (words) => _found(terms.partners(which, words)),
          ),
        if (kind == 'service_level')
          FormAsk.words('service', _t('service'), hint: _t('serviceHint')),
        FormAsk.words('partner', _t('partner'), hint: _t('partnerHint')),
        FormAsk.choice('owes', _t('owes'), _choices(offered['owes'])),
        FormAsk.day('from', _t('from')),
        FormAsk.day('to', _t('to'), hint: _t('toHint')),
        _number('notice_days', 'noticeDays'),
        _number('claim_days', 'claimDays', hint: _t('claimHint')),
        if (rowsOf(one['could_replace']) case final older when older.isNotEmpty)
          FormAsk.choice('replaces', _t('replaces'), _choices(older), hint: _t('replacesHint')),
      ];
      final done = await askedIn<bool>(
        page,
        'change',
        title: _t('changeTitle'),
        body: _t('changeMeans'),
        action: _t('keep'),
        held: {
          for (final MapEntry(:key, :value) in body.entries)
            '$_inBody$key': _articles.contains(key)
                ? [
                    for (final id in value as List)
                      _one(known.where((its) => its['value'] == id).firstOrNull) ??
                          ('$id', '$id', null),
                  ]
                : value is num
                ? '$value'
                : value,
          'supplier': _one(one['supplier']),
          'source': _one(one['source']),
          'service': one['service'],
          'partner': one['partner_name'],
          'owes': one['owes'] == null ? null : '${mapOf(one['owes'])['value']}',
          'from': one['from'],
          'to': one['to'],
          for (final key in ['notice_days', 'claim_days', 'replaces'])
            key: one[key] == null ? null : '${one[key]}',
        },
        asks: (_) => asked,
        send: (answers) async {
          await terms.change(one, _said(sendable(asked, answers)));

          return true;
        },
      );
      if (done == true && page.mounted) await settledOn(page, _t('kept'));
    });
  }

  /// The body lies flat among the other boxes while it is asked, and travels as one.
  static Json _said(Json flat) {
    Object? typed(String key, Object? value) => switch (key) {
      'windows' => [
        for (final line in rowsOf(value)) {...line, 'day': int.tryParse('${line['day']}')},
      ],
      'steps' || 'levels' => [
        for (final line in rowsOf(value))
          {
            for (final MapEntry(key: name, :value) in line.entries)
              name: value is bool ? value : figureTyped(value),
          },
      ],
      _ => value,
    };

    return {
      'body': {
        for (final MapEntry(:key, :value) in flat.entries)
          if (key.startsWith(_inBody) && value != null)
            key.substring(_inBody.length): typed(key.substring(_inBody.length), value),
      },
      for (final MapEntry(:key, :value) in flat.entries)
        if (!key.startsWith(_inBody)) key: value,
    };
  }

  PageAct _sure(
    String label, {
    required String title,
    required String body,
    required Future<void> Function() send,
    required String done,
    Object? about,
  }) => askAct(
    label,
    title: title,
    body: body,
    about: about,
    asks: () async =>
        (_) => const <FormAsk>[],
    send: (_) => send(),
    done: done,
  );

  PageAct ask(Json one) {
    final unsaid = [for (final number in one['not_in_passage'] as List? ?? const []) '$number'];

    return _sure(
      _t('askDo'),
      title: _t('askTitle'),
      body: unsaid.isEmpty
          ? _t('askMeans')
          : _t('askMeansUnsaid', {'numbers': isolated(unsaid.join(', '))}),
      send: () => terms.move(one, 'ask'),
      done: _t('asked'),
    );
  }

  PageAct drop(Json one) => _sure(
    _t('drop'),
    title: _t('dropTitle'),
    body: _t('dropMeans'),
    send: () => terms.move(one, 'drop'),
    done: _t('kept'),
  );

  PageAct takeUp(Json one) => _sure(
    _t('takeUp'),
    title: _t('takeUp'),
    body: _t('takeUpMeans'),
    send: () => terms.takeUp(one),
    done: _t('kept'),
  );

  PageAct end(Json one) => askAct(
    _t('end'),
    title: _t('endTitle'),
    record: nameOfTerm(strings, one),
    body: _t('endMeans'),
    danger: true,
    held: {'last_day': one['last_day']},
    asks: () async =>
        (_) => [FormAsk.day('last_day', _t('to'), required: true)],
    send: (answers) => terms.end(one, {'last_day': answers['last_day']}),
    done: _t('done'),
  );

  /// The last day of the latest days that are over, which a credit is most often for.
  static Object? _lastEnd(Json one) {
    final today = '${mapOf(one['days'])['to']}';

    return [
          for (final its in rowsOf(mapOf(one['reckoning'])['periods']))
            if ('${its['to']}'.compareTo(today) <= 0) its['to'],
        ].firstOrNull ??
        today;
  }

  PageAct credit(Json one) {
    final currency = '${mapOf(one['body'])['currency'] ?? 'KWD'}';
    final tax = mapOf(one['credit_tax']);

    return askAct(
      _t('creditDo'),
      title: _t('creditTitle'),
      body: _t('creditMeans'),
      held: {'for': _lastEnd(one)},
      asks: () async =>
          (_) => [
            FormAsk.day('for', _t('creditFor'), required: true),
            FormAsk.words('number', _t('creditNumber'), required: true),
            FormAsk.day('on', _t('creditOn'), required: true),
            amountAsk(
              strings,
              'amount',
              _t('amountIn', {'tax': wordOf(strings, tax)}),
              required: true,
              currency: currency,
            ),
          ],
      send: (answers) => terms.credit(one, {
        'for': answers['for'],
        'number': '${answers['number']}'.trim(),
        'on': answers['on'],
        'currency': currency,
        'tax': tax['value'],
        for (final MapEntry(:key, :value) in mapOf(answers['amount']).entries) key: ?value,
      }),
      done: _t('done'),
    );
  }

  PageAct creditNote(Json one) => askAct(
    _t('fromBooks'),
    title: _t('creditTitle'),
    body: _t('creditMeans'),
    action: _t('creditDo'),
    held: {'for': _lastEnd(one)},
    asks: () async =>
        (_) => [
          FormAsk.choice('note', _t('creditNote'), [
            for (final its in rowsOf(one['credit_notes']))
              (
                '${its['origin']}|${its['key']}',
                isolated('${its['number']}'),
                '${dayIn(strings, its['on'])}, ${isolated('${its['amount']} ${its['currency']}')}',
              ),
          ], required: true),
          FormAsk.day('for', _t('creditFor'), required: true),
        ],
    send: (answers) {
      final [origin, key] = '${answers['note']}'.split('|');

      return terms.credit(one, {'for': answers['for'], 'origin': origin, 'key': key});
    },
    done: _t('done'),
  );

  PageAct takeBack(Json one, Json credit) => _sure(
    _t('takeBack'),
    title: _t('takeBackTitle'),
    body: _t('takeBackMeans'),
    about: credit['id'],
    send: () => terms.takeBack(one, credit),
    done: _t('done'),
  );
}
