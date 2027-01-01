/// One finding: the record it is about and what it comes to, what settles it and who has it, what the books say of it, and
/// how it was found.
///
/// Nothing here says the record is wrong. Somebody who knows it can say why it is right, or ask for
/// it to be put right where it was written.
library;

import 'dart:math' show max;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/audit.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart' show amidLine, calledApart, together;
import '../../kit/kit.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import 'audit_pieces.dart';

class AuditFindingScreen extends StatelessWidget {
  const AuditFindingScreen({super.key, required this.books, required this.id, this.onChanged});

  final AuditBooks books;
  final int id;

  /// What the page before this one says about the finding is no longer so.
  final VoidCallback? onChanged;

  @override
  Widget build(BuildContext context) => AuditRecordPage(
    title: Strings.of(context)('legal.audit.finding.one'),
    kind: 'finding',
    rows: 8,
    panel: true,
    hasSides: true,
    load: () => books.calls.finding(id),
    builder: (context, answer) => _Finding(
      books: books,
      finding: mapOf(answer['data']),
      meta: mapOf(answer['meta']),
      onChanged: onChanged,
    ),
  );
}

class _Finding extends StatefulWidget {
  const _Finding({
    required this.books,
    required this.finding,
    required this.meta,
    required this.onChanged,
  });

  final AuditBooks books;
  final AuditRow finding;
  final Map<String, dynamic> meta;
  final VoidCallback? onChanged;

  @override
  State<_Finding> createState() => _FindingState();
}

class _FindingState extends State<_Finding> with Acts {
  AuditRow get _finding => widget.finding;
  int get _id => countOf(_finding['id']);

  void _done(String words) {
    if (!mounted) return;
    sayDone(context, Strings.of(context)('legal.audit.finding.$words'));
    askAgain(context);
    widget.onChanged?.call();
  }

  /// What is asked about or explained, by name: its page lies under the sheet.
  String get _about => together(Strings.of(context), [
    if (recordName(formatsOf(context), _finding) case final name?) isolated(name),
    wordsOf(Strings.of(context), _finding, 'title'),
  ]);

  Future<void> _ask() async {
    final asked = await showAct(
      context,
      CorrectionSheet(
        about: _about,
        people: _finding['may_be_asked'] is List ? rowsOf(_finding['may_be_asked']) : null,
        ask: (payload) => widget.books.calls.askToPutRight(_id, payload),
      ),
    );
    if (asked) _done('asked');
  }

  Future<void> _explain() async {
    final said = await showAct(
      context,
      _ExplainSheet(about: _about, explain: (words) => widget.books.calls.explain(_id, words)),
    );
    if (said) _done('explained');
  }

  Future<void> _takeBack() async {
    if (await act(() => widget.books.calls.takeBackExplanation(_id))) _done('takenBack');
  }

  @override
  Widget build(BuildContext context) {
    final apart = _Apart(_finding);
    final state = '${_finding['state']}';
    final requests = rowsOf(_finding['requests']);
    final explanation = mapOrNull(_finding['explanation']);
    final mayAct = mapOf(widget.meta['may'])['act'] == true && state != 'gone';
    final mayTakeBack = mayAct && state != 'open';
    final isExplained = explanation != null && explanation['stands'] == true;
    final isMine = requests.any((one) => mapOrNull(one['task'])?['may_finish'] == true);

    Widget inHand(Cuts? grip) => RequestList(
      requests,
      books: widget.books,
      onFinished: () => _done('finished'),
      grip: grip,
      rank: isMine ? Rank.signal : Rank.usual,
    );
    Widget explained(Cuts? grip) =>
        _explanation(context, explanation!, mayTakeBack: mayTakeBack, grip: grip);
    Widget toDo(Cuts? grip) => _toDo(
      context,
      mayAsk: mayAct,
      mayExplain: mayAct && state == 'open',
      // Without words of an explanation to stand under, taking it back stands here.
      mayTakeBack: mayTakeBack && explanation == null,
      // In somebody's hands already, asking once more is not what the page waits for.
      waits: mayAct && state == 'open' && requests.isEmpty,
      grip: grip,
    );
    // What the page has come to grips into the lead, and the others follow.
    final pieces = [
      if (requests.isNotEmpty) inHand,
      if (isExplained) explained,
      toDo,
      if (explanation != null && !isExplained) explained,
    ];

    return Gripping(
      above: (grip) => _Lead(books: widget.books, finding: _finding, apart: apart, grip: grip),
      below: pieces.first,
      beneath: [
        for (final piece in pieces.skip(1)) piece(null),
        if (apart.rest.isNotEmpty) _Said(apart.rest),
        _HowFound(_finding, widget.meta),
      ],
    );
  }

  /// What puts it right, and the two answers to it: asking for that, or saying that nothing is to be put right.
  Widget _toDo(
    BuildContext context, {
    required bool mayAsk,
    required bool mayExplain,
    required bool mayTakeBack,
    required bool waits,
    Cuts? grip,
  }) {
    final strings = Strings.of(context);

    return Tile(
      rank: waits ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.audit.finding.toDo'))),
            ProseText(
              wordsOf(strings, _finding, 'remediation') ?? '',
              style: context.type.bodyLarge,
            ),
            if (mayTakeBack && refusals.isNotEmpty) RefusalNote(refusals),
            if (mayAsk || mayExplain || mayTakeBack)
              Wrap(
                spacing: Space.two,
                runSpacing: Space.two,
                children: [
                  if (mayAsk)
                    AuditButton(
                      strings('legal.audit.finding.ask'),
                      primary: waits,
                      onPressed: busy ? null : _ask,
                    ),
                  if (mayExplain)
                    AuditButton(
                      strings('legal.audit.finding.explain'),
                      onPressed: busy ? null : _explain,
                    ),
                  if (mayTakeBack) _back(strings),
                ],
              ),
          ],
        ),
      ),
    );
  }

  Widget _back(Strings strings) =>
      AuditButton(strings('legal.audit.finding.takeBack'), onPressed: busy ? null : _takeBack);

  /// Why somebody says that it is right: on a block of its own for as long as that stands.
  Widget _explanation(
    BuildContext context,
    AuditRow said, {
    required bool mayTakeBack,
    Cuts? grip,
  }) {
    final strings = Strings.of(context);
    final stands = said['stands'] == true;
    final isWithheld = said['withheld'] == true;

    return Tile(
      grip: grip,
      block: stands ? (hues) => hues.sky : null,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.audit.finding.explanation'))),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                if (isWithheld)
                  ProseText(
                    strings('legal.audit.finding.wordsWithheld'),
                    style: context.type.bodyMedium,
                  )
                else
                  NameText('${said['words'] ?? ''}', style: context.type.titleMedium),
                SaidBy(said['by'], said['at']),
              ],
            ),
            if (!stands)
              ProseText(
                strings('legal.audit.finding.standsNoMore'),
                style: context.type.bodyMedium,
              ),
            if (mayTakeBack) ...[
              if (refusals.isNotEmpty) RefusalNote(refusals),
              Align(alignment: AlignmentDirectional.centerStart, child: _back(strings)),
            ],
          ],
        ),
      ),
    );
  }
}

Decimal? _numberOf(AuditRow value) =>
    value['withheld'] == true ? null : Decimal.tryParse('${value['value'] ?? ''}');

/// An amount in the smallest step the books keep, whole, so that two of them can be held against each other to the last place.
BigInt _whole(Decimal amount) {
  final kept = amount.roundTo(8);

  return BigInt.parse('${kept.negative ? '-' : ''}${kept.digits}');
}

/// What a finding comes to, which two of its values are drawn beside each other, and which are only read.
class _Apart {
  _Apart(AuditRow finding) {
    final values = rowsOf(mapOf(finding['evidence'])['values']);
    final money = [
      for (final value in values)
        if (value['kind'] == 'money' && _numberOf(value) != null) value,
    ];
    final amount = Decimal.tryParse('${finding['amount'] ?? ''}');
    bool isIt(AuditRow value) =>
        amount != null &&
        value['currency'] == finding['currency'] &&
        _whole(_numberOf(value)!).abs() == _whole(amount).abs();

    // Two amounts are held against each other where the server says, in one figure more, what lies between them.
    AuditRow? between;
    for (final (at, one) in money.indexed) {
      for (final other in money.skip(at + 1)) {
        if (sides.isNotEmpty || one['currency'] != other['currency']) continue;
        final apart = (_whole(_numberOf(one)!) - _whole(_numberOf(other)!)).abs();
        if (apart == BigInt.zero) continue;
        between = money
            .where(
              (value) => value != one && value != other && _whole(_numberOf(value)!).abs() == apart,
            )
            .firstOrNull;
        if (between == null &&
            !(one['currency'] == finding['currency'] &&
                amount != null &&
                _whole(amount).abs() == apart)) {
          continue;
        }
        sides = [one, other];
      }
    }
    // The numbers of a series are those that are there and those that are not.
    if (finding['condition'] == 'series_often_broken') {
      final counts = values.where((value) => value['kind'] == 'count').toList();
      if (counts.length > 2) sides = [counts.first, counts[2]];
    }

    // The amount goes by the name the books have for it. Of two that may be one record the amount named is the other's.
    final named = amount == null
        ? between ?? values.where((value) => value['kind'] == 'count').firstOrNull
        : finding['check'] == 'possible_duplicates'
        ? null
        : money.where((value) => isIt(value) && !sides.contains(value)).firstOrNull;
    lead =
        named ??
        (amount == null
            ? null
            : {
                'kind': 'money',
                'value': finding['amount'],
                'currency': finding['currency'],
                'currency_decimals': finding['currency_decimals'],
              });
    rest = [
      for (final value in values)
        if (value != lead && !sides.contains(value)) value,
    ];
  }

  /// The value the page leads with. Without a label of its own it is the amount of the finding.
  late final AuditRow? lead;
  List<AuditRow> sides = const [];
  late final List<AuditRow> rest;
}

Widget _figure(BuildContext context, AuditRow value, FigureSize size) => value['withheld'] == true
    ? Text(Strings.of(context)('legal.audit.finding.withheld'), style: context.type.bodyMedium)
    : FactValue(
        value: wordsOf(Strings.of(context), value, 'value'),
        kind: '${value['kind']}',
        currency: value['currency'] as String?,
        decimals: value['currency_decimals'],
        style: size.style(context),
      );

/// The record by its name, what the finding comes to, the two values that do not meet, and what was found in one sentence.
class _Lead extends StatelessWidget {
  const _Lead({required this.books, required this.finding, required this.apart, this.grip});

  final AuditBooks books;
  final AuditRow finding;
  final _Apart apart;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final note = wordsOf(strings, finding, 'note');
    final lead = apart.lead;

    return Tile(
      title: wordsOf(strings, finding, 'title') ?? '',
      about: isolated('${mapOf(finding['company'])['name'] ?? '—'}'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            _record(context, strings),
            if (lead != null)
              Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  ProseText(
                    wordsOf(strings, lead, 'label') ?? strings('legal.audit.finding.amount'),
                    style: context.type.bodyMedium,
                  ),
                  FittedBox(fit: BoxFit.scaleDown, child: _figure(context, lead, FigureSize.lead)),
                ],
              ),
            if (apart.sides.isNotEmpty) ..._sides(context, strings),
            if (note != null)
              ProseText(
                note,
                style: lead == null ? FigureSize.head.words(context) : context.type.bodyLarge,
              ),
            AboveGrip(grip, child: _severity(strings)),
          ],
        ),
      ),
    );
  }

  /// Its name opens it where it has a page this reader may open.
  Widget _record(BuildContext context, Strings strings) {
    final formats = formatsOf(context);
    final name = recordName(formats, finding);
    final party = mapOrNull(finding['party']);
    final day = finding['date'] == null ? null : isolated(formats.date('${finding['date']}'));
    final whose = [
      if (party != null)
        party['withheld'] == true
            ? strings('legal.audit.finding.partyWithheld')
            : party['name'] == null
            ? strings('legal.audit.finding.partyUnknown')
            : '${strings('legal.audit.finding.party')} ${isolated('${party['name']}')}',
      if (mapOrNull(finding['other_company']) case final other?)
        '${strings('legal.audit.otherCompany')}: ${isolated('${other['name'] ?? '—'}')}',
    ].join('\n');
    if (name == null) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          _state(strings),
          for (final said in [?day, if (whose.isNotEmpty) whose])
            ProseText(said, style: context.type.bodyMedium),
        ],
      );
    }
    final open = RecordLink(
      auth: books.auth,
      filters: books.filters,
      reference: name,
      link: mapOrNull(finding['link']),
      companyId: countOf(mapOf(finding['company'])['id']),
    ).opening(context);

    return EntryRow(
      name: isolated(name),
      about: day,
      state: _state(strings),
      // Whose it is has a line of its own: a long name beside the day would push that away from its state.
      beneath: whose.isEmpty ? null : ProseText(whose, style: context.type.bodySmall),
      goesOn: open != null,
      onTap: open,
    );
  }

  bool get _isOpen => finding['state'] == 'open';

  /// How it stands, and that it was not there before.
  NewsMark _state(Strings strings) => NewsMark(
    together(strings, [
      strings('legal.audit.state.${finding['state']}'),
      if (finding['new'] == true) amidLine(strings('legal.audit.state.new')),
    ]),
    news: _isOpen ? News.calm : News.good,
  );

  /// How grave it is, for as long as it is open.
  NewsMark _severity(Strings strings) => NewsMark(
    strings('legal.audit.severity.${finding['severity']}'),
    news: switch (finding['severity']) {
      'urgent' when _isOpen => News.critical,
      'notable' when _isOpen => News.watch,
      _ => News.calm,
    },
  );

  List<Widget> _sides(BuildContext context, Strings strings) {
    final numbers = [for (final side in apart.sides) double.parse('${_numberOf(side)!}')];
    // One scale holds no amount below nought: those are read and not drawn.
    final isDrawn = numbers.every((one) => one >= 0);
    final most = numbers.fold<double>(0, max);
    final isCounted = apart.sides.first['kind'] == 'count';
    final whole = isCounted ? numbers.fold<double>(0, (sum, one) => sum + one) : most;

    return [
      for (final (at, side) in apart.sides.indexed)
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            // The one that leads has its name and its figure over it already.
            if (side != apart.lead)
              NameAndFigure(
                least: 0,
                way: Directionality.of(context),
                children: [
                  ProseText(wordsOf(strings, side, 'label') ?? '', style: context.type.bodyMedium),
                  _figure(context, side, FigureSize.row),
                ],
              ),
            if (isDrawn)
              InHue(
                (hues) => side == apart.lead ? hues.amber : hues.sky,
                child: ExcludeSemantics(
                  child: Bullet(
                    value: numbers[at],
                    of: whole,
                    high: 16,
                    gapTo: isCounted ? null : most,
                  ),
                ),
              ),
          ],
        ),
    ];
  }
}

/// What else the books say of it.
class _Said extends StatelessWidget {
  const _Said(this.values);

  final List<AuditRow> values;

  @override
  Widget build(BuildContext context) => RowPanel(
    title: Strings.of(context)('legal.audit.finding.compared'),
    children: [
      for (final value in values)
        EntryRow(
          name: wordsOf(Strings.of(context), value, 'label') ?? '',
          figure: _figure(context, value, FigureSize.row),
        ),
    ],
  );
}

/// Since when it is found, which months it concerns, how sure it is, and folded how the check is made.
class _HowFound extends StatelessWidget {
  const _HowFound(this.finding, this.meta);

  final AuditRow finding;
  final Map<String, dynamic> meta;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final months = listOf(finding['affected_periods']);

    Happening on(Object? day, String what) =>
        Happening(formats.date('$day'), strings('legal.audit.$what'));

    return RowPanel(
      title: strings('legal.audit.finding.how'),
      foot: const AuditStanding(),
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(vertical: Space.two),
          child: TimeLine([
            on(finding['first_seen_at'], 'finding.firstFound'),
            if (finding['reopened_at'] case final day?) on(day, 'finding.foundAgain'),
            if (finding['gone_at'] case final day?)
              on(day, 'state.gone')
            else
              on(finding['last_seen_at'], 'finding.lastFound'),
          ]),
        ),
        if (months.isNotEmpty)
          EntryRow(
            name: strings('legal.audit.finding.months'),
            figureText: monthsLabel(strings, formats, [for (final month in months) '$month']),
          ),
        EntryRow(
          name: strings('legal.audit.finding.confidence'),
          figureText: strings('legal.audit.confidence.${finding['confidence']}'),
        ),
        FoldRow(
          name: strings('legal.audit.check.how'),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: paragraphs(context, [
              wordsOf(strings, finding, 'method'),
              wordsOf(strings, meta, 'not_an_audit_opinion'),
              wordsOf(strings, meta, 'source_is_read_only'),
            ]),
          ),
        ),
      ],
    );
  }
}

/// Asking somebody to put a finding right in the source system. It becomes a task, and no more.
class CorrectionSheet extends StatefulWidget {
  const CorrectionSheet({super.key, required this.ask, this.people, this.about});

  final Future<void> Function(Map<String, dynamic> payload) ask;

  /// Who may open this finding, and so may be asked. Null where it is given to nobody in
  /// particular.
  final List<AuditRow>? people;

  /// What is to be put right, by name: its page lies under the sheet.
  final String? about;

  @override
  State<CorrectionSheet> createState() => _CorrectionSheetState();
}

class _CorrectionSheetState extends State<CorrectionSheet> with Acts {
  final _note = TextEditingController();
  int _who = 0;
  String? _by;

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  Future<void> _send() async {
    final asked = await act(
      () => widget.ask({
        'note': _note.text.trim(),
        if (_who > 0) 'assign_to': _who,
        'target_on': ?_by,
      }),
    );
    if (asked && mounted) Navigator.of(context).pop(true);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ActSheet(
      title: strings('legal.audit.finding.ask'),
      about: widget.about,
      follows: strings('legal.audit.finding.askBody'),
      action: strings('legal.audit.finding.ask'),
      busy: busy,
      refusals: refusals,
      onDone: _note.text.trim().isEmpty ? null : _send,
      children: [
        TextField(
          controller: _note,
          minLines: 3,
          maxLines: 6,
          textCapitalization: TextCapitalization.sentences,
          decoration: InputDecoration(
            labelText: strings('legal.audit.finding.note'),
            alignLabelWithHint: true,
          ),
          onChanged: (_) => setState(() {}),
        ),
        if (widget.people case final people?)
          ChoiceMenu<int>(
            value: _who,
            label: strings('legal.audit.finding.who'),
            choices: [
              (0, strings('legal.audit.finding.nobody')),
              for (final person in people) (countOf(person['id']), calledApart(person)),
            ],
            onChanged: (person) => setState(() => _who = person ?? 0),
          ),
        DayField(
          label: strings('legal.audit.finding.by'),
          value: _by,
          from: todayHere(),
          to: DateTime.utc(todayHere().year + 5, 12, 31),
          onChanged: (day) => setState(() => _by = day),
        ),
      ],
    );
  }
}

/// Why a record is right as it is.
class _ExplainSheet extends StatefulWidget {
  const _ExplainSheet({required this.about, required this.explain});

  /// What is explained, by name: its page lies under the sheet.
  final String about;

  final Future<void> Function(String words) explain;

  @override
  State<_ExplainSheet> createState() => _ExplainSheetState();
}

class _ExplainSheetState extends State<_ExplainSheet> with Acts {
  final _words = TextEditingController();

  @override
  void dispose() {
    _words.dispose();
    super.dispose();
  }

  Future<void> _send() async {
    if (await act(() => widget.explain(_words.text.trim())) && mounted) {
      Navigator.of(context).pop(true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ActSheet(
      title: strings('legal.audit.finding.explain'),
      about: widget.about,
      follows: strings('legal.audit.finding.explainBody'),
      action: strings('legal.audit.finding.explain'),
      busy: busy,
      refusals: refusals,
      onDone: _words.text.trim().isEmpty ? null : _send,
      children: [
        TextField(
          controller: _words,
          minLines: 3,
          maxLines: 6,
          textCapitalization: TextCapitalization.sentences,
          decoration: InputDecoration(
            labelText: strings('legal.audit.finding.explanation'),
            alignLabelWithHint: true,
          ),
          onChanged: (_) => setState(() {}),
        ),
      ],
    );
  }
}
