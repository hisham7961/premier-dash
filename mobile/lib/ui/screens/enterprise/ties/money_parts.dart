/// What the screens of the cases and of the way of the money share: a record on the way, a case in the list, a
/// tie with its reasons, and what a person decides.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/money_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../core/money.dart' show MoneyFormat;
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../widgets/figure_text.dart' show figureRun;
import '../../../kit/kit.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../../strategy/parts/asked_acts.dart';
import '../../strategy/parts/lights.dart';
import '../links/match_parts.dart' show Reasons, saidBy;

/// A case in a register, which lets its rows run from edge to edge.
Widget _inRoom(Widget row) => Padding(
  padding: const EdgeInsets.symmetric(horizontal: Space.four),
  child: row,
);

String moneySay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('enterprise.ties.$key', args);

/// The title of a kind, a state or a reason.
String titleIn(Strings strings, Object? word) => saidBy(strings, mapOf(word)['title']) ?? '';

const _stands = {
  'open': Signal.warning,
  'reopened': Signal.danger,
  'explained': Signal.info,
  'settled': Signal.positive,
};

Widget caseChip(Strings strings, Object? state) =>
    StateChip(titleIn(strings, state), _stands[mapOf(state)['key']] ?? Signal.none);

/// The state of a case where its state is news, and nothing where it is the usual one.
///
/// A register of cases is a register of money that does not agree, so a case that is open is the usual
/// one and says nothing: it is why the row is there. One that was settled and came back is bad news and
/// keeps its colour and its sign; one that is explained or settled is a fact of this register and is
/// marked quietly, because what is going to plan is said in words (`docs/design/SYSTEM.md`).
NewsMark? caseMark(Strings strings, Object? state) => switch (mapOf(state)['key']) {
  'open' => null,
  'reopened' => NewsMark(titleIn(strings, state), news: News.critical),
  _ => NewsMark(titleIn(strings, state), isQuiet: true),
};

/// An amount as it is, or that there is nothing yet.
Widget amountOr(Strings strings, Object? amount) =>
    amount == null ? Text(moneySay(strings, 'none')) : MetricText(Metric.from(amount));

/// The same in words, for a quiet line that says several things at once.
String amountSaid(Strings strings, Object? amount) {
  if (amount == null) return moneySay(strings, 'none');
  final metric = Metric.from(amount);
  final value = metric.decimal;
  if (value == null) return moneySay(strings, 'none');

  return figureRun(
    const MoneyFormat().format(value, decimals: metric.displayDecimals),
    currency: metric.currency,
  );
}

/// What a record is and what it goes by there, with a number that has strokes in it never parted at one of them. One that is
/// not shown has no name.
String sideName(Strings strings, Json side) => [
  titleIn(strings, side['kind']),
  if (side['name'] != null) isolated('${side['name']}'.replaceAll('/', '/\u2060')),
].join(' ');

/// What a case is about: one record, or all of a day.
String caseName(BuildContext context, Json about) {
  final strings = Strings.of(context);

  return about['key'] != null
      ? sideName(strings, about)
      : strings.plural('enterprise.ties.ofADay', idOf(about['number']), {
          'day': isolated(formatsOf(context).date('${about['day']}')),
        });
}

/// The address of the way of a record. One its reader may not see, or that is a whole day, has none.
String? wayOf(Json side, Object? entity) =>
    side['hidden'] == true || side['gone'] == true || side['key'] == null
    ? null
    : '/enterprise/money/${mapOf(side['kind'])['key']}/${Uri.encodeComponent('${side['origin']}')}'
          '/${Uri.encodeComponent('${side['key']}')}?entity=$entity';

/// The matter a record belongs to: what was sold violet, money that came or is on its way to the bank azure, money that
/// went back coral, goods and what carries them amber. One its reader may not see, or that is gone, is an outline.
HueStep? hueOfRecord(Json side, Spectrum hues) => side['hidden'] == true || side['gone'] == true
    ? null
    : switch (mapOf(side['kind'])['key']) {
        'order' || 'invoice' => hues.violet,
        'charge' || 'payment' || 'payout' || 'movement' => hues.azure,
        'refund' || 'return' || 'dispute' => hues.coral,
        'parcel' || 'supply' || 'freight' => hues.amber,
        _ => null,
      };

/// What holds a record back from being read: it is not for this reader, or it is there no more.
List<String> heldBackOf(Strings strings, Json side) => [
  if (side['hidden'] == true) moneySay(strings, 'hidden'),
  if (side['gone'] == true) moneySay(strings, 'gone'),
];

/// Where a record stands and its day.
String placeAndDay(BuildContext context, Json side) => together(Strings.of(context), [
  if (side['place'] != null) isolated('${side['place']}'),
  // A day is not parted at the end of a line.
  if (side['day'] != null)
    isolated(formatsOf(context).dayInList('${side['day']}').replaceAll(' ', '\u00A0')),
]);

/// The side of a tie that is not [about].
Json otherOf(Json tie, Json? about) {
  final (from, to) = (mapOf(tie['from']), mapOf(tie['to']));

  return isSameRecord(to, about) ? from : to;
}

bool isSameRecord(Json side, Json? about) =>
    about != null &&
    side['key'] == about['key'] &&
    side['origin'] == about['origin'] &&
    mapOf(side['kind'])['key'] == mapOf(about['kind'])['key'];

/// Evidence as the list of reasons reads it: a word both sides share stands once.
List<Json> evidenceOf(Object? evidence) => [
  for (final one in rowsOf(evidence))
    {'title': one['title'], 'ours': one['said'], 'theirs': one['said']},
];

/// The rate two currencies were tied at, or null.
String? rateSaid(BuildContext context, Json tie) {
  final strings = Strings.of(context);

  return switch (mapOrNull(tie['rate'])) {
    final rate? => moneySay(strings, 'atRate', {
      'rate': isolated('${rate['value']}'),
      'day': rate['on'] == null
          ? moneySay(strings, 'noDay')
          : isolated(formatsOf(context).date('${rate['on']}')),
    }),
    null => null,
  };
}

/// One record on the way of the money: a light for its matter, what it is and goes by, its place and day, and its amount.
/// It leads to its own way. Where something is known of it here, or may be done with it, it opens in its place and the
/// way to it is the first thing under it.
class SideTile extends StatelessWidget {
  const SideTile(
    this.side, {
    super.key,
    this.onTap,
    this.amount,
    this.name,
    this.about,
    this.state,
    this.lines = const [],
    this.children = const [],
    this.acts = const [],
    this.isOpen = false,
  });

  final Json side;
  final VoidCallback? onTap;

  /// The amount that counts here, where it is another than that of the whole record.
  final Object? amount;

  /// What the row is called and says where that is not the record with its place and day.
  final String? name;
  final String? about;

  /// Only what is news. That two records are tied is why the row is there.
  final NewsMark? state;
  final List<String?> lines;
  final List<Widget> children;
  final List<PageAct> acts;

  /// It stands open from the start, because somebody has to say something about it.
  final bool isOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final shown = amount ?? side['amount'];
    final said = [
      for (final line in lines)
        if (line != null && line.isNotEmpty) line,
    ];
    final about = together(strings, [
      if (side['hidden'] == true) moneySay(strings, 'hidden'),
      if (side['gone'] == true) moneySay(strings, 'gone'),
      this.about ?? placeAndDay(context, side),
    ]);
    final figure = shown == null ? null : MetricText(Metric.from(shown));
    final light = PointLight(hueOfRecord(side, context.hues));

    if (said.isEmpty && children.isEmpty && acts.isEmpty) {
      return EntryRow(
        name: name ?? sideName(strings, side),
        about: about.isEmpty ? null : about,
        lead: light,
        state: state,
        figure: figure,
        onTap: onTap,
        goesOn: onTap != null,
      );
    }

    return FoldRow(
      name: name ?? sideName(strings, side),
      about: about.isEmpty ? null : about,
      lead: light,
      state: state,
      figure: figure,
      isOpen: isOpen,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (said.isNotEmpty) quietly(context, said),
          ...children,
          if (onTap != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(moneySay(strings, 'pages.way'), onPressed: onTap),
            ),
          if (acts.isNotEmpty) ActBar(first: acts.first, others: acts.sublist(1), firm: isOpen),
        ],
      ),
    );
  }
}

/// One case of the list.
class CaseTile extends StatelessWidget {
  const CaseTile(
    this.one, {
    super.key,
    this.onTap,
    this.usual,
    this.chosen,
    this.isInPanel = false,
  });

  final Json one;

  /// The reason that is said once over all of them, and by a row only where its own is another.
  final Object? usual;

  /// The state the list is narrowed to, which stands over it.
  final String? chosen;
  final VoidCallback? onTap;

  /// It stands in a piece that has its own room at the sides; a register lets its rows run from edge to edge.
  final bool isInPanel;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final about = mapOf(one['about']);

    // What the reader came for is the difference, so it is the figure of the row; the two sides it is the
    // difference between read on the quiet line, where they were two label-and-value rows under it.
    final row = EntryRow(
      name: caseName(context, about),
      figure: MetricText(Metric.from(one['difference'])),
      state: chosen != null && mapOf(one['state'])['key'] == chosen
          ? null
          : caseMark(strings, one['state']),
      about: [
        if (usual == null || mapOf(one['reason'])['key'] != usual) titleIn(strings, one['reason']),
        together(strings, [
          titleIn(strings, one['kind']),
          if (about['place'] != null) isolated('${about['place']}'),
          strings.plural('enterprise.ties.days', idOf(one['days'])),
        ]),
        ...sidesSaid(strings, one),
        if (one['waits_for_a_second'] == true) moneySay(strings, 'waitsForOther'),
      ].where((line) => line.isNotEmpty).join('\n'),
      onTap: onTap,
      goesOn: onTap != null,
    );

    return isInPanel ? row : _inRoom(row);
  }
}

/// The two sides of a case beside its difference. Of a case with one side only, the one that is not there says which way the difference
/// goes, and the other is the difference itself. Two sides of one amount are said in one line.
List<String> sidesSaid(Strings strings, Json one) {
  final (expected, observed) = (one['expected'], one['observed']);
  final (ours, theirs) = (moneySay(strings, 'expected'), moneySay(strings, 'observed'));
  if (expected != null &&
      observed != null &&
      amountSaid(strings, expected) == amountSaid(strings, observed)) {
    return [
      '${together(strings, [ours, amidLine(theirs)])}: ${amountSaid(strings, expected)}',
    ];
  }

  return [
    if (expected == null || observed != null) '$ours: ${amountSaid(strings, expected)}',
    if (observed == null || expected != null) '$theirs: ${amountSaid(strings, observed)}',
  ];
}

/// A tie: the other side of it, why it stands, and what may be said about it.
class TieTile extends StatelessWidget {
  const TieTile(
    this.tie, {
    super.key,
    this.about,
    this.opens,
    this.acts,
    this.isOnTheWay = false,
    this.usual,
  });

  final Json tie;

  /// The record the page is about: only the other side is drawn.
  final Json? about;
  final VoidCallback? Function(Json side)? opens;
  final MoneyActs? acts;

  /// Its records stand over it with their place and day: the row says by what they are tied.
  final bool isOnTheWay;

  /// How the records are tied where that is said once over all of the rows.
  final Object? usual;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (from, to) = (mapOf(tie['from']), mapOf(tie['to']));
    final shown = otherOf(tie, about);
    final isBoth = !isSameRecord(from, about) && !isSameRecord(to, about);
    final state = mapOf(tie['state']);
    final isProposed = state['key'] == 'proposed';
    final mayAct = acts != null && from['hidden'] != true && to['hidden'] != true;

    return SideTile(
      shown,
      amount: tie['amount'],
      name: isOnTheWay && isBoth ? '${sideName(strings, from)}\n${sideName(strings, to)}' : null,
      about: isOnTheWay && tie['how'] != null && mapOf(tie['how'])['key'] != usual
          ? titleIn(strings, tie['how'])
          : null,
      onTap: opens?.call(shown),
      state: isProposed ? NewsMark(titleIn(strings, state), news: News.watch) : null,
      isOpen: isProposed && mayAct,
      lines: [
        // That it is tied is why the row is there.
        if (!isProposed && state['key'] != 'tied') titleIn(strings, state),
        if (isBoth && !isOnTheWay) sideName(strings, from),
        if (tie['decided_by'] != null)
          '${moneySay(strings, 'saidBy', {'name': isolated('${tie['decided_by']}')})} ${isolated('${tie['why'] ?? ''}')}',
        rateSaid(context, tie),
      ],
      acts: [if (mayAct && isProposed) acts!.confirm(tie), if (mayAct) acts!.undo(tie)],
      children: [
        Reasons(evidenceOf(tie['for'])),
        if (rowsOf(tie['against']).isNotEmpty) Reasons(evidenceOf(tie['against']), against: true),
      ],
    );
  }
}

/// What waits for a second person: what is asked, how much it is about and why, with the yes and the no of one size under
/// it. On lime while it is this reader's to answer; whoever asked, and whoever may not answer, reads the same on a quiet
/// ground with the reason why no button stands there.
class WaitingCard extends StatelessWidget {
  const WaitingCard(
    this.request, {
    super.key,
    required this.acts,
    this.children = const [],
    this.isForemost = true,
    this.grip,
  });

  final Json request;
  final MoneyActs acts;
  final List<Widget> children;

  /// It is the one of several that comes first. Only one block of a page is lime.
  final bool isForemost;

  /// What a piece above it takes out of its head.
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final about = titleIn(strings, request['about']);
    final mayAnswer = request['may_answer'] == true;

    return Tile(
      rank: mayAnswer && isForemost ? Rank.signal : Rank.usual,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(
              grip,
              child: Row(
                spacing: Space.two,
                children: [
                  Icon(mayAnswer ? Signs.bell : Signs.clock, size: 20),
                  Expanded(
                    child: Text(titleIn(strings, request['what']), style: context.type.labelLarge),
                  ),
                ],
              ),
            ),
            const SizedBox(height: Space.three),
            if (about.isNotEmpty) LargeSentence(about, style: context.type.headlineSmall),
            quietly(context, [
              moneySay(strings, 'askedBy', {
                'name': isolated('${request['by'] ?? moneySay(strings, 'somebody')}'),
                'day': isolated(formatsOf(context).date('${request['at']}')),
              }),
            ]),
            if (request['why'] != null) ...[
              const SizedBox(height: Space.three),
              QuoteText('${request['why']}'),
            ],
            if (children.isNotEmpty) ...[const SizedBox(height: Space.two), ...children],
            const SizedBox(height: Space.four),
            if (mayAnswer)
              ActBar(
                first: isForemost ? acts.approve(request) : null,
                others: [if (!isForemost) acts.approve(request), acts.refuse(request)],
                isEven: true,
              )
            else
              ProseText(
                moneySay(strings, request['is_mine'] == true ? 'waitsForOther' : 'notYours'),
              ),
          ],
        ),
      ),
    );
  }
}

/// What a person decides about money that does not agree. Each asks for a reason and says what it does.
class MoneyActs {
  const MoneyActs(this.strings, this.money);

  final Strings strings;
  final MoneyRepository money;

  String _t(String key) => moneySay(strings, key);
  static String _typed(Json answers, String key) => '${answers[key] ?? ''}'.trim();

  PageAct _asks(
    String key,
    Future<void> Function(String why) send, {
    String? record,
    bool note = false,
    bool required = true,
  }) => askAct(
    _t('$key.act'),
    title: _t('$key.title'),
    record: record,
    body: _t('$key.means'),
    asks: () async =>
        (_) => [
          noteAsk(
            'why',
            _t(note ? 'note' : 'why'),
            required: required,
            hint: note ? null : _t('whyHint'),
          ),
        ],
    send: (answers) => send(_typed(answers, 'why')),
    done: _t('kept'),
  );

  /// [name] is what the case is about ([caseName]); how much does not agree stands beside it.
  PageAct accept(Json one, String name) => _asks(
    'accept',
    (why) => money.accept(one, why),
    record: together(strings, [name, amountSaid(strings, one['difference'])]),
  );

  /// The two records a tie holds together, and the money it is about.
  String _tied(Json from, Json to, Object? amount) => together(strings, [
    sideName(strings, from),
    sideName(strings, to),
    if (amount != null) amountSaid(strings, amount),
  ]);

  PageAct confirm(Json tie) => _asks(
    'confirm',
    (why) => money.confirm(tie, why),
    record: _tied(mapOf(tie['from']), mapOf(tie['to']), tie['amount']),
  );

  PageAct undo(Json tie) => _asks(
    'undo',
    (why) => money.undo(tie, why),
    record: _tied(mapOf(tie['from']), mapOf(tie['to']), tie['amount']),
  );

  PageAct tie(Json side, Json choice) => _asks(
    'tie',
    (why) => money.tie(side, choice, why),
    record: _tied(side, choice, choice['amount']),
  );

  PageAct approve(Json request) => _asks(
    'approve',
    (note) => money.answer(request, note, yes: true),
    record: titleIn(strings, request['about']),
    note: true,
    required: false,
  );

  PageAct refuse(Json request) => _asks(
    'refuse',
    (note) => money.answer(request, note, yes: false),
    record: titleIn(strings, request['about']),
    note: true,
  );

  PageAct propose(Json rule) {
    final now = mapOf(mapOf(rule['now'])['amount']);
    final alone = rule['key'] == 'by_hand';

    return askAct(
      _t('propose.act'),
      title: titleIn(strings, rule),
      body: _t(alone ? 'propose.alone' : 'propose.means'),
      asks: () async =>
          (_) => [
            amountAsk(
              strings,
              'amount',
              _t('upTo'),
              required: true,
              currency: '${now['currency'] ?? 'KWD'}',
            ),
            if (!alone) FormAsk.words('percent', _t('orShare'), number: true),
            noteAsk('why', _t('why'), hint: _t('whyHint')),
          ],
      send: (answers) => money.propose(
        rule,
        {
          'currency': '${now['currency'] ?? 'KWD'}',
          for (final MapEntry(:key, :value) in mapOf(answers['amount']).entries) key: ?value,
        },
        _typed(answers, 'percent'),
        _typed(answers, 'why'),
      ),
      done: _t('asked'),
    );
  }
}
