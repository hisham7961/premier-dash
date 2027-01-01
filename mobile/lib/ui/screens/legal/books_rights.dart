/// Who writes in the books of this one company, who reviews, who approves and who reads what they come
/// to. What is given here holds for this company and for no other. The web's `BookRights.vue`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'books_in_hand.dart' show accountName;
import 'choosing.dart';
import 'company_pieces.dart';
import 'company_words.dart' hide Holder;
import 'paper_pieces.dart';

class BooksRightsPart extends StatelessWidget {
  const BooksRightsPart(this.desk, {super.key, required this.onWritten});

  final CompanyDesk desk;
  final Future<void> Function() onWritten;

  /// The three steps an entry goes, in their order: a place each at the end of a person's row.
  static const _steps = ['books.prepare', 'books.review', 'books.approve'];

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    title: Strings.of(context)('legal.books.rights.title'),
    load: desk.record.booksRights,
    builder: (context, read) {
      final strings = Strings.of(context);
      final (it, meta) = (mapOf(read['data']), mapOf(read['meta']));
      final rule = mapOf(it['rule']);
      final marked = it['closed_accounts'] == null ? null : rowsOf(it['closed_accounts']);
      final people = rowsOf(it['people']);
      String said(String key, [Json? words]) => strings('legal.books.rights.$key', words);
      Future<void> done(Object _) => onWritten();

      return Tile(
        padding: EdgeInsets.zero,
        child: FoldedPart(
          title: said('title'),
          said: '${said('answers')}: ${said(_isOne(rule) ? 'one' : 'two')}',
          isSaidKept: false,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.five,
              children: [
                _Steps(people, isClosedTold: marked?.isNotEmpty ?? false),
                _given(context, it, meta),
                _Section(
                  said('rule'),
                  children: [
                    Text(said(_isOne(rule) ? 'one' : 'two'), style: context.type.titleLarge),
                    if (rule['because'] case final why?)
                      ProseText(isolated('$why'), style: context.type.bodyMedium),
                    if (rule['said_by'] case final who?)
                      ProseText(
                        '${said('saidBy')} ${_byOn(strings, who, rule['said_at'])}',
                        style: context.type.bodySmall,
                      ),
                    if (meta['may_say_who_answers'] == true)
                      ActRow([_sayRule(strings, rule)], done: done),
                  ],
                ),
                if (marked != null)
                  _Section(
                    said('closed'),
                    about: marked.isEmpty
                        ? null
                        : '${said('does.view_sensitive')}: '
                              '${_namesOf(context, people, 'books.view_sensitive')}',
                    children: closedAccountRows(
                      context,
                      closed: marked,
                      accounts: rowsOf(meta['accounts']),
                      close: desk.record.closeAccount,
                      done: onWritten,
                    ),
                  ),
              ],
            ),
          ],
        ),
      );
    },
  );

  static bool _isOne(Json rule) => rule['one_person_reviews_and_approves'] == true;

  /// What was given here beside what somebody holds everywhere: what holds now, and behind one line what does no longer.
  Widget _given(BuildContext context, Json it, Json meta) {
    final strings = Strings.of(context);
    final grants = rowsOf(it['grants']);
    final over = [
      for (final one in grants)
        if (one['stands'] != true) one,
    ];
    final rights = rowsOf(meta['permissions']);
    Widget row(Json one) => _Given(
      one,
      right: nameOf(
        strings,
        rights.where((right) => right['key'] == one['permission']).firstOrNull,
      ),
      takeBack: one['stands'] == true ? _takeBack(strings, one) : null,
      done: (_) => onWritten(),
    );

    return _Section(
      strings('legal.books.rights.grants'),
      about: strings('legal.books.rights.body'),
      children: [
        for (final one in grants)
          if (one['stands'] == true) row(one),
        if (over.isNotEmpty)
          FoldRow(
            name: strings.plural('legal.closing.people.over', over.length),
            within: (_) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [for (final one in over) row(one)],
            ),
          ),
        ActRow([_give(strings, it, meta)], done: (_) => onWritten()),
      ],
    );
  }

  RecordAct _takeBack(Strings strings, Json grant) => _asking(
    strings,
    'takeBack',
    about: _calledGrant(strings, grant),
    asks: [_why(strings, 'reason')],
    danger: true,
    quiet: true,
    (said) => desk.record.takeBooksRight(idOf(grant['id']), {'reason': said['reason']}),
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
          if (mayGive.contains(one['key']))
            (
              '${one['key']}',
              nameOf(strings, one) ?? '',
              inLanguage(strings, one['description'], one['description_ar']),
            ),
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

/// Whether somebody holds a right here. An owner holds all of them.
bool _holds(Json person, String right) =>
    person['is_owner'] == true || listOf(person['holds']).contains(right);

String _namesOf(BuildContext context, List<Json> people, String right) => formatsOf(context).list([
  for (final one in people)
    if (_holds(one, right)) isolated('${one['name']}'),
]);

String _does(Strings strings, Object? right) =>
    strings('legal.books.rights.does.${'$right'.replaceFirst('books.', '')}');

String _byOn(Strings strings, Object? who, Object? at) =>
    strings('legal.record.byOn', {'who': named(who), 'on': dayIn(strings, at)});

/// What was given, and to whom.
String _calledGrant(Strings strings, Json grant) => strings('legal.books.rights.given', {
  'who': named(mapOf(grant['user'])['name']),
  'what': _does(strings, grant['permission']),
});

/// A matter of these rights by its name, with what it holds.
class _Section extends StatelessWidget {
  const _Section(this.name, {this.about, required this.children});

  final String name;
  final String? about;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      Headline(name, about: about, style: context.type.titleSmall),
      ...children,
    ],
  );
}

/// Who prepares, who reviews and who approves, a person a line and a place for each step; then who holds nothing here, and
/// behind one line who may do the rest.
class _Steps extends StatelessWidget {
  const _Steps(this.people, {required this.isClosedTold});

  final List<Json> people;

  /// Who reads the sensitive accounts stands with these accounts.
  final bool isClosedTold;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.books.rights.$key');
    Set<int> of(Json one) => {
      for (final (at, step) in BooksRightsPart._steps.indexed)
        if (_holds(one, step)) at,
    };
    bool isIn(Json one) => one['is_owner'] == true || listOf(one['holds']).isNotEmpty;
    // Whoever holds one step stands at the top, in the order of the steps, and whoever may do everything at the end.
    int place(Json one) {
      final held = of(one);

      return one['is_owner'] == true ? 99 : held.length * 10 + (held.isEmpty ? 50 : held.first);
    }

    final holders = [
      for (final (at, one) in people.indexed)
        if (isIn(one)) (one, place(one) * 1000 + at),
    ]..sort((one, other) => one.$2.compareTo(other.$2));
    final without = [
      for (final one in people)
        if (!isIn(one)) isolated('${one['name']}'),
    ];
    String all(Json one) =>
        formatsOf(context).list([for (final right in listOf(one['holds'])) _does(strings, right)]);
    final rest = [
      'books.record',
      'books.view_statements',
      if (!isClosedTold) 'books.view_sensitive',
      'books.export',
    ];

    return InHue(
      (hues) => hues.orchid,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          PartsHeld(
            [
              for (final (one, _) in holders)
                Holder(
                  isolated('${one['name']}'),
                  of(one),
                  about: one['is_owner'] == true
                      ? said('owner')
                      : of(one).isEmpty
                      ? all(one)
                      : null,
                  says: one['is_owner'] == true ? said('owner') : all(one),
                ),
            ],
            parts: [for (final step in BooksRightsPart._steps) _does(strings, step)],
            nobody: strings('legal.closing.people.nobody'),
          ),
          if (without.isNotEmpty)
            ProseText(
              '${said('none')}: ${formatsOf(context).list(without)}',
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
          FoldRow(
            name: said('also'),
            within: (context) => Pairs([
              for (final right in rest)
                if (_namesOf(context, people, right) case final names when names.isNotEmpty)
                  (_does(strings, right), names),
            ]),
          ),
        ],
      ),
    );
  }
}

/// A right given here: to whom, which and until when, and opened what for, by whom and how it is taken back.
class _Given extends StatelessWidget {
  const _Given(this.grant, {required this.right, required this.takeBack, required this.done});

  final Json grant;

  /// The right by its whole name.
  final String? right;
  final RecordAct? takeBack;
  final Future<void> Function(Object answer) done;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key, [Json? words]) => strings('legal.books.rights.$key', words);
    final until = grant['until'];

    return FoldRow(
      name: named(mapOf(grant['user'])['name']),
      about: _does(strings, grant['permission']),
      figureText: until == null || grant['stands'] != true
          ? null
          : said('until', {'on': formatsOf(context).dayInList('$until')}),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Pairs([
            (said('what'), right ?? _does(strings, grant['permission'])),
            if (grant['purpose'] case final what?) (said('purpose'), isolated('$what')),
            (said('givenBy'), _byOn(strings, grant['given_by'], grant['given_at'])),
            if (until != null) (said('untilWhen'), formatsOf(context).date('$until')),
          ]),
          if (grant['ended_at'] case final at?)
            ProseText(
              said('ended', {
                'who': named(grant['ended_by']),
                'on': dayIn(strings, at),
                'why': named(grant['ended_because']),
              }),
              style: context.type.bodySmall,
            ),
          if (takeBack case final act?) ActRow([act], done: done),
        ],
      ),
    );
  }
}

RecordAct _asking(
  Strings strings,
  String name,
  Future<Object> Function(Json said) send, {
  String? about,
  List<FormAsk> asks = const [],
  bool danger = false,
  bool quiet = false,
}) {
  final words = strings('legal.books.rights.$name');

  return RecordAct.asking(
    words,
    () => FormSheet(
      title: words,
      about: about,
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

  final small = Theme.of(context).textTheme.bodySmall;

  return [
    if (closed.isEmpty) ProseText(strings('legal.books.rights.noneClosed'), style: small),
    for (final one in closed)
      EntryRow(
        name: accountName(one),
        about: _byOn(strings, one['marked_by'], one['marked_at']),
        beneath: ActRow([
          _asking(
            strings,
            'open',
            about: accountName(one),
            quiet: true,
            (_) => close(_marked(one, isSensitive: false)),
          ),
        ], done: (_) => done()),
      ),
    if (accounts.isNotEmpty)
      ActRow([
        _asking(
          strings,
          'close',
          asks: [
            pickAsk(
              'account',
              strings('legal.books.account'),
              required: true,
              choices: [for (final (at, one) in accounts.indexed) ('$at', accountName(one), null)],
            ),
          ],
          (said) => close(
            _marked(accounts[int.parse((said['account'] as Choice).$1)], isSensitive: true),
          ),
        ),
      ], done: (_) => done()),
  ];
}
