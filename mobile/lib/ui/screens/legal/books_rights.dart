/// Who writes in the books of this one company, who reviews, who approves and who reads what they come
/// to. What is given here holds for this company and for no other. The web's `BookRights.vue`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'books_in_hand.dart' show accountName;
import 'choosing.dart';
import 'company_pieces.dart';
import 'company_words.dart';
import 'paper_pieces.dart';

class BooksRightsPart extends StatelessWidget {
  const BooksRightsPart(this.desk, {super.key, required this.onWritten});

  final CompanyDesk desk;
  final Future<void> Function() onWritten;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    title: Strings.of(context)('legal.books.rights.title'),
    load: desk.record.booksRights,
    builder: (context, read) {
      final strings = Strings.of(context);
      final theme = Theme.of(context);
      final (it, meta) = (mapOf(read['data']), mapOf(read['meta']));
      final rule = mapOf(it['rule']);
      final accounts = rowsOf(meta['accounts']);
      String said(String key, [Json? words]) => strings('legal.books.rights.$key', words);
      String byOn(Object? who, Object? at) =>
          strings('legal.record.byOn', {'who': named(who), 'on': dayIn(strings, at)});
      String right(Object? key) =>
          nameOf(
            strings,
            rowsOf(meta['permissions']).where((one) => one['key'] == key).firstOrNull,
          ) ??
          '$key';
      Future<void> done(Object _) => onWritten();
      Widget line(String text) => ProseText(text, style: theme.textTheme.bodySmall);
      Widget heading(String key) =>
          PanelRow(children: [Text(said(key), style: theme.textTheme.labelLarge)]);

      return Card(
        child: FoldedPart(
          title: said('title'),
          said: said('body'),
          rows: true,
          children: [
            for (final one in rowsOf(it['people']))
              PanelRow(
                children: [
                  Text(isolated('${one['name']}'), style: theme.textTheme.titleSmall),
                  line(
                    one['is_owner'] == true
                        ? said('owner')
                        : listOf(one['holds']).isEmpty
                        ? said('none')
                        : formatsOf(context).list([
                            for (final key in listOf(one['holds']))
                              said('does.${'$key'.replaceFirst('books.', '')}'),
                          ]),
                  ),
                ],
              ),
            PanelRow(
              children: [
                ActRow([_give(strings, it, meta)], done: done),
              ],
            ),
            if (rowsOf(it['grants']) case final grants when grants.isNotEmpty) ...[
              heading('grants'),
              for (final one in grants)
                PanelRow(
                  children: [
                    FigureRow(
                      start: Text(
                        said('given', {
                          'who': named(mapOf(one['user'])['name']),
                          'what': right(one['permission']),
                        }),
                        style: theme.textTheme.titleSmall,
                      ),
                      end: StandingChip((
                        label: said(one['stands'] == true ? 'stands' : 'over'),
                        mark: one['stands'] == true ? Mark.good : Mark.none,
                      )),
                    ),
                    if (one['purpose'] case final what?) line(isolated('$what')),
                    line(byOn(one['given_by'], one['given_at'])),
                    if (one['until'] case final day?)
                      line(said('until', {'on': formatsOf(context).date('$day')})),
                    if (one['ended_at'] case final at?)
                      line(
                        said('ended', {
                          'who': named(one['ended_by']),
                          'on': dayIn(strings, at),
                          'why': named(one['ended_because']),
                        }),
                      ),
                    if (one['stands'] == true)
                      ActRow([
                        _asking(
                          strings,
                          'takeBack',
                          asks: [_why(strings, 'reason')],
                          danger: true,
                          quiet: true,
                          (said) => desk.record.takeBooksRight(idOf(one['id']), {
                            'reason': said['reason'],
                          }),
                        ),
                      ], done: done),
                  ],
                ),
            ],
            PanelRow(
              children: [
                Text(said('answers'), style: theme.textTheme.labelLarge),
                Fact(
                  said('rule'),
                  said(rule['one_person_reviews_and_approves'] == true ? 'one' : 'two'),
                ),
                if (rule['because'] case final why?)
                  Fact(strings('legal.shared.why'), isolated('$why')),
                if (rule['said_by'] case final who?)
                  Fact(said('saidBy'), byOn(who, rule['said_at'])),
                if (meta['may_say_who_answers'] == true)
                  ActRow([_sayRule(strings, rule)], done: done),
              ],
            ),
            if (it['closed_accounts'] != null) ...[
              heading('closed'),
              ...closedAccountRows(
                context,
                closed: rowsOf(it['closed_accounts']),
                accounts: accounts,
                close: desk.record.closeAccount,
                done: onWritten,
              ),
            ],
          ],
        ),
      );
    },
  );

  static FormAsk _why(Strings strings, String name) =>
      FormAsk.words(name, strings('legal.shared.why'), required: true);

  /// Offers what the giver holds here, by the server's word, and never a right to themselves.
  RecordAct _give(Strings strings, Json it, Json meta) {
    String said(String key) => strings('legal.books.rights.$key');
    final mayGive = {...listOf(meta['may_give'])};
    final asks = [
      pickAsk(
        'user_id',
        said('who'),
        required: true,
        choices: [
          for (final one in rowsOf(it['people']))
            if (one['is_owner'] != true) ('${one['id']}', isolated('${one['name']}'), null),
        ],
      ),
      FormAsk.choice('permission', said('what'), [
        for (final one in rowsOf(meta['permissions']))
          if (mayGive.contains(one['key'])) ('${one['key']}', nameOf(strings, one) ?? '', null),
      ], required: true),
      FormAsk.words('purpose', said('purpose'), required: true),
      FormAsk.day(
        'until',
        said('untilWhen'),
        hint: said('untilHint'),
        from: Formats.toBusiness(DateTime.now()),
      ),
    ];

    return _asking(
      strings,
      'give',
      asks: asks,
      (answers) => desk.record.giveBooksRight({
        ...sendable(asks, answers),
        'user_id': int.parse((answers['user_id'] as Choice).$1),
      }),
    );
  }

  RecordAct _sayRule(Strings strings, Json rule) {
    String said(String key) => strings('legal.books.rights.$key');

    return RecordAct.asking(
      said('change'),
      () => FormSheet(
        title: said('rule'),
        body: said('ruleBody'),
        action: said('saySo'),
        held: {'who': rule['one_person_reviews_and_approves'] == true ? 'one' : 'two'},
        asks: (_) => [
          FormAsk.choice('who', said('rule'), [
            for (final one in const ['two', 'one']) (one, said(one), null),
          ], required: true),
          _why(strings, 'because'),
        ],
        send: (answers) => desk.record.sayBooksRule({
          'one_person_reviews_and_approves': answers['who'] == 'one',
          'because': answers['because'],
        }),
      ),
    );
  }
}

RecordAct _asking(
  Strings strings,
  String name,
  Future<Object> Function(Json said) send, {
  List<FormAsk> asks = const [],
  bool danger = false,
  bool quiet = false,
}) {
  final words = strings('legal.books.rights.$name');

  return RecordAct.asking(
    words,
    () => FormSheet(
      title: words,
      body: strings('legal.books.rights.${name}Body'),
      action: words,
      danger: danger,
      asks: (_) => asks,
      send: send,
    ),
    quiet: quiet,
  );
}

Json _marked(Json account, {required bool isSensitive}) => {
  'code': account['code'],
  'name': account['name'],
  'sensitive': isSensitive,
};

/// The accounts of books kept here that only some people may see, and the two acts on them. They stand
/// with the rights of one company, and on the page that gives the accounts of Odoo their roles.
List<Widget> closedAccountRows(
  BuildContext context, {
  required List<Json> closed,
  required List<Json> accounts,
  required Future<Object> Function(Json said) close,
  required Future<void> Function() done,
}) {
  final strings = Strings.of(context);
  final theme = Theme.of(context).textTheme;

  return [
    if (closed.isEmpty) SaidInstead(strings('legal.books.rights.noneClosed')),
    for (final one in closed)
      PanelRow(
        children: [
          Text(accountName(one), style: theme.titleSmall),
          ProseText(
            strings('legal.record.byOn', {
              'who': named(one['marked_by']),
              'on': dayIn(strings, one['marked_at']),
            }),
            style: theme.bodySmall,
          ),
          ActRow([
            _asking(strings, 'open', quiet: true, (_) => close(_marked(one, isSensitive: false))),
          ], done: (_) => done()),
        ],
      ),
    if (accounts.isNotEmpty)
      PanelRow(
        children: [
          ActRow([
            _asking(
              strings,
              'close',
              asks: [
                pickAsk(
                  'account',
                  strings('legal.books.account'),
                  required: true,
                  choices: [
                    for (final (at, one) in accounts.indexed) ('$at', accountName(one), null),
                  ],
                ),
              ],
              (said) => close(
                _marked(accounts[int.parse((said['account'] as Choice).$1)], isSensitive: true),
              ),
            ),
          ], done: (_) => done()),
        ],
      ),
  ];
}
