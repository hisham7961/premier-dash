/// Requests that wait for somebody's decision, those this reader may take first, and the decisions
/// made.
///
/// Whether a request can be decided here is the server's answer for each row, never a guess from
/// this reader's permissions: one that needs a second person cannot be decided by whoever asked,
/// and a button that only ever answers with a refusal teaches nothing. A row opens the request
/// itself, which is where it is read and decided.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show quoted, saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'approval_sheet.dart';
import 'area_pieces.dart';
import 'legal_links.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'outside_screen.dart';
import 'paper_pieces.dart';
import 'request_words.dart';
import 'work_rows.dart';

const _statuses = ['pending', 'approved', 'rejected', 'withdrawn', 'superseded', 'all'];

class ApprovalsScreen extends StatefulWidget {
  const ApprovalsScreen({super.key, required this.auth, required this.filters, this.request});

  final AuthController auth;
  final FiltersController filters;

  /// The one a link was about, opened over the list.
  final int? request;

  @override
  State<ApprovalsScreen> createState() => _ApprovalsScreenState();
}

class _ApprovalsScreenState extends State<ApprovalsScreen> {
  String _status = 'pending';
  int _asked = 0;

  @override
  void initState() {
    super.initState();
    if (widget.request case final id?) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _open(id));
    }
  }

  Widget _sheetOf(int id, {String? called}) =>
      ApprovalSheet(auth: widget.auth, filters: widget.filters, id: id, called: called);

  /// What an office of the workforce asked for is answered on its page there, for whoever may open it. The
  /// office of a group is of no single company, and is named itself. A request that says neither is opened here.
  Future<void> Function()? _inOffice(Json row) {
    final (office, company) = (row['workforce_office_id'], row['legal_entity_id']);
    if (!'${row['operation']}'.startsWith('workforce.') || (office ?? company) == null) return null;

    return legalLink(
      context,
      Uri(
        path: '/workforce/approvals/${row['id']}',
        queryParameters: office != null ? {'office': '$office'} : {'entity': '$company'},
      ).toString(),
      auth: widget.auth,
      filters: widget.filters,
    );
  }

  Future<void> _open(int id) async {
    if (!mounted) return;
    if (await showSheet<Object>(context, _sheetOf(id)) case final answer?) {
      await _after(answer, () async => setState(() => _asked += 1));
    }
  }

  /// A decision was recorded, or the reader goes on to what the request is about and may decide it
  /// there. Either way the list is no longer what it was, and is asked for [again].
  Future<void> _after(Object answer, Future<void> Function() again) async {
    if (answer is String && mounted) {
      await legalLink(context, answer, auth: widget.auth, filters: widget.filters)?.call();
    }
    if (mounted) await again();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return LegalPage(
      module: LegalModule.approvals,
      title: strings('legal.approval.title'),
      auth: widget.auth,
      filters: widget.filters,
      hasSides: true,
      pick: ScopePick(
        label: strings('legal.approval.status'),
        value: strings('legal.approval.state.$_status'),
        onTap: _choose,
      ),
      regions: (context, _) => [
        AsyncSection<Json>(key: ValueKey((_status, _asked)), rows: 4, load: _read, builder: _queue),
        RowPanel(
          children: [
            EntryRow(
              name: strings('legal.outside.title'),
              goesOn: true,
              onTap: () => openPage<void>(
                context,
                OutsideScreen(auth: widget.auth, filters: widget.filters),
              ),
            ),
          ],
        ),
      ],
    );
  }

  /// Which requests are shown: those that wait, or those that were decided one way.
  Future<void> _choose() async {
    final strings = Strings.of(context);
    final chosen = await showChoiceSheet<String>(
      context,
      title: strings('legal.approval.status'),
      value: _status,
      choices: [
        for (final value in _statuses) (value, strings('legal.approval.state.$value'), null),
      ],
    );
    if (chosen != null && mounted) setState(() => _status = chosen);
  }

  Future<Json> _read() async {
    final answer = await LegalRepository(widget.auth.api)
        .approvals(status: _status == 'all' ? null : _status);
    widget.auth.heardWaiting((mapOf(answer['meta'])['waiting'] as num?)?.toInt());

    return answer;
  }

  Widget _queue(BuildContext context, Json answer) {
    final strings = Strings.of(context);
    final rows = rowsOf(answer['data']);
    final meta = mapOf(answer['meta']);

    if (rows.isEmpty) {
      final waits = _status == 'pending';

      return Tile(
        child: Blank(
          title: strings(waits ? 'legal.approval.none' : 'legal.approval.noneOfThese'),
          body: waits ? strings('legal.approval.noneBody') : null,
          sign: waits ? Signs.check : Signs.inbox,
        ),
      );
    }

    // Where other companies were chosen meanwhile, the page has asked for theirs already.
    Future<void> again() async => context.mounted ? SectionedPage.refresh(context) : null;

    return _Queue(
      rows,
      waiting: (meta['pending'] as num?)?.toInt() ?? 0,
      status: _status,
      note: meta['note'] as String?,
      isCut: meta['more'] == true,
      sheet: (row) => _sheetOf(idOf(row['id']), called: saidOf(Strings.of(context), row['about'])),
      inOffice: _inOffice,
      after: (answer) => _after(answer, again),
    );
  }
}

/// The requests as they are worked through: the one that has waited longest for this reader on the signal, the others of
/// theirs by what they ask for, then what somebody else decides, and what was decided.
class _Queue extends StatefulWidget {
  const _Queue(
    this.rows, {
    required this.waiting,
    required this.status,
    required this.note,
    required this.isCut,
    required this.sheet,
    required this.inOffice,
    required this.after,
  });

  final List<Json> rows;

  /// How many wait in all, whoever decides them.
  final int waiting;
  final String status;
  final String? note;

  /// Only the newest of them are here.
  final bool isCut;

  /// The request itself, its page in the office it was asked in, and what becomes of what was done there.
  final Widget Function(Json row) sheet;
  final Future<void> Function()? Function(Json row) inOffice;
  final Future<void> Function(Object answer) after;

  @override
  State<_Queue> createState() => _QueueState();
}

class _QueueState extends State<_Queue> {
  Object? _standing;

  late List<Json> _yours, _others, _decided;

  @override
  void initState() {
    super.initState();
    _sort();
  }

  @override
  void didUpdateWidget(_Queue old) {
    super.didUpdateWidget(old);
    if (!identical(old.rows, widget.rows)) _sort();
  }

  void _sort() {
    _yours = [];
    _others = [];
    _decided = [];
    for (final row in widget.rows) {
      final part = switch (row) {
        {'status': 'pending', 'may_decide': true} => _yours,
        {'status': 'pending'} => _others,
        _ => _decided,
      };
      part.add(row);
    }
    // They come the newest first and are decided the oldest first.
    _yours = _yours.reversed.toList();
    if (!_yours.any((row) => row['id'] == _standing)) _standing = _yours.firstOrNull?['id'];
  }

  /// The act of a request, by where it is answered. There is one place to say yes to it.
  RecordAct _act(Strings strings, Json row) {
    if (widget.inOffice(row) case final open?) {
      return RecordAct(strings('legal.approval.look'), () async {
        await open();

        return true;
      }, quiet: true);
    }
    final mayDecide = row['may_decide'] == true;

    return RecordAct.asking(
      strings(mayDecide ? 'legal.approval.decide' : 'legal.approval.look'),
      () => widget.sheet(row),
      quiet: !mayDecide,
    );
  }

  Future<void> _open(Json row) async {
    if (widget.inOffice(row) case final open?) {
      await open();

      return widget.after(true);
    }
    if (await showSheet<Object>(context, widget.sheet(row)) case final answer?) {
      await widget.after(answer);
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final waits = _yours.isNotEmpty || _others.isNotEmpty;
    final left = [
      for (final row in _yours)
        if (row['id'] != _standing) row,
    ];
    // What an approval does is said once, at the foot of the first list there is.
    final note = SmallWords([widget.note, if (widget.isCut && waits) _newest(strings)]);
    final lists = [left, _others, _decided];
    Widget? footOf(List<Json> list) =>
        identical(lists.where((one) => one.isNotEmpty).firstOrNull, list) ? note : null;

    return Sides([
      if (waits)
        ...gripped(context, above: _lead, below: _yours.isEmpty ? null : _turn)
      else
        Tile(
          rank: Rank.lead,
          child: Builder(
            builder: (context) => Headline(
              strings('legal.approval.state.${widget.status}'),
              about: widget.isCut ? _newest(strings) : null,
              beside: LeadCount(_decided.length),
            ),
          ),
        ),
      if (left.isNotEmpty)
        Aside(
          _panel(
            strings('legal.approval.yours'),
            left,
            byKind: true,
            isYours: true,
            foot: footOf(left),
          ),
        ),
      if (_others.isNotEmpty)
        Aside(
          RowPanel(
            foot: footOf(_others),
            children: [
              FoldRow(
                name: strings('legal.approval.others'),
                about: strings('legal.approval.forOthersWhy'),
                figureText: formatsOf(context).count(_others.length),
                isOpen: _yours.isEmpty,
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [for (final row in _others) _row(strings, row)],
                ),
              ),
            ],
          ),
        ),
      if (_decided.isNotEmpty)
        Aside(
          _panel(
            waits
                ? strings('legal.approval.decidedAlready', {
                    'n': formatsOf(context).count(_decided.length),
                  })
                : null,
            _decided,
            foot: footOf(_decided),
          ),
        ),
      if (lists.every((list) => list.isEmpty)) note,
    ]);
  }

  String _newest(Strings strings) =>
      strings('legal.approval.newestOnly', {'n': formatsOf(context).count(widget.rows.length)});

  /// How many wait for this reader, and how long all of them have waited.
  Widget _lead(Cuts? grip) {
    final strings = Strings.of(context);
    final now = DateTime.now();
    final days = [
      for (final row in [..._yours, ..._others])
        if (DateTime.tryParse('${row['requested_at']}') case final at?) now.difference(at).inDays,
    ];
    int within(int over, int most) => days.where((past) => past > over && past <= most).length;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) {
          final all = formatsOf(context).count(widget.waiting);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Headline(
                strings(_yours.isEmpty ? 'legal.approval.others' : 'legal.approval.yours'),
                about: _yours.isEmpty && !widget.isCut
                    ? null
                    : strings('legal.approval.waiting', {'n': all}),
                beside: LeadCount(_yours.isEmpty ? _others.length : _yours.length),
              ),
              if (days.length > 1)
                WaitedBand([
                  for (final (name, count, hue) in [
                    ('day', within(-1, 0), context.shades.text),
                    ('week', within(0, 7), context.hues.sky.hue),
                    ('month', within(7, 30), context.hues.amber.hue),
                    ('older', within(30, 1 << 30), context.hues.coral.hue),
                  ])
                    if (count > 0) (strings('legal.approval.waited.$name'), count, hue),
                ], says: strings('legal.approval.waited.title')),
              if (grip != null) AboveGrip(grip),
            ],
          );
        },
      ),
    );
  }

  Widget _turn(Cuts? grip) {
    final strings = Strings.of(context);

    return WorkTurn(
      grip: grip,
      keys: [for (final row in _yours) idOf(row['id'])],
      title: (at) => requestWords(strings, _yours[at]).act ?? strings('legal.approval.yours'),
      done: widget.after,
      onTurn: (at) => setState(() => _standing = _yours[at]['id']),
      builder: (context, at) {
        final row = _yours[at];
        final words = requestWords(strings, row);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            MediaQuery.withClampedTextScaling(
              maxScaleFactor: 1.25,
              child: NameText(words.lead, style: context.type.titleLarge),
            ),
            SmallWords([
              words.facts,
              if (_whose(strings, row) case final whose?) named(whose),
              ...requestHistory(strings, row),
            ]),
            if (row['request_note'] case final note?) QuoteText('$note'),
          ],
        );
      },
      act: (at) => [_act(strings, _yours[at])],
    );
  }

  static String? _whose(Strings strings, Json row) =>
      saidOf(strings, row['whose']) ??
      (row['scope_kind'] == 'global' ? strings('legal.approval.everybody') : null);

  /// Whose most of them are, and how many: said once over them.
  static (String, int)? _usual(Strings strings, List<Json> rows) {
    final each = <String, int>{};
    for (final row in rows) {
      if (_whose(strings, row) case final whose?) each[whose] = (each[whose] ?? 0) + 1;
    }
    final most = each.entries
        .where((one) => one.value > 2 && one.value * 2 > rows.length)
        .firstOrNull;

    return most == null ? null : (most.key, most.value);
  }

  /// Rows under one head. [byKind] sets those that ask for the same thing, three or more of them, under one line.
  Widget _panel(
    String? title,
    List<Json> rows, {
    bool byKind = false,
    bool isYours = false,
    Widget? foot,
  }) {
    final strings = Strings.of(context);
    final count = formatsOf(context).count;
    final kinds = <String, List<Json>>{};
    final usual = _usual(strings, rows);
    if (byKind) {
      for (final row in rows) {
        (kinds['${row['operation_label'] ?? row['operation']}'] ??= []).add(row);
      }
    }

    return RowPanel(
      title: title,
      foot: foot,
      about: usual == null
          ? null
          : usual.$1 == strings('legal.approval.everybody')
          ? strings('legal.approval.usualEverybody', {'n': count(usual.$2)})
          : strings('legal.work.usual', {'n': count(usual.$2), 'name': named(usual.$1)}),
      beside: isYours ? Text(count(rows.length), style: context.type.titleSmall) : null,
      children: [
        if (byKind) ...[
          // What is asked for often comes first, and opens on its requests.
          for (final MapEntry(key: name, value: those) in kinds.entries)
            if (those.length > 2)
              FoldRow(
                name: name,
                figureText: count(those.length),
                within: (_) => ShortList([
                  for (final row in those) _row(strings, row, usual: usual?.$1, isNamed: true),
                ], first: 8),
              ),
          ShortList([
            for (final those in kinds.values)
              if (those.length < 3)
                for (final row in those) _row(strings, row, usual: usual?.$1),
          ], first: 8),
        ] else
          ShortList([for (final row in rows) _row(strings, row, usual: usual?.$1)], first: 12),
      ],
    );
  }

  /// What a request is about and asks for, what the decision turns on, whose it is and who asked. [isNamed] where what it
  /// asks for stands over it.
  Widget _row(Strings strings, Json row, {String? usual, bool isNamed = false}) {
    final words = requestWords(strings, row);
    final waits = row['status'] == 'pending';
    final whose = _whose(strings, row) == usual ? null : _whose(strings, row);
    final history = requestHistory(strings, row);
    final note = waits
        ? row['request_note']
        : mapOf(row['taken_back'])['reason'] ?? row['decision_note'];
    final standing = standingOf(row);

    return EntryRow(
      name: words.lead,
      about: [
        together(strings, [
          if (!isNamed) words.act,
          if (words.facts case final facts?)
            !isNamed && words.act != null ? amidLine(facts) : facts,
        ]),
        together(strings, [
          if (whose != null) named(whose),
          whose == null ? history.firstOrNull : amidLine(history.firstOrNull ?? ''),
        ]),
        ...history.skip(1),
        // What the act itself says of it. The general reasons stand over the part it is in.
        if (waits && row['may_decide'] != true) ?saidOf(strings, row['why_not_yours']),
        if (note != null) quoted('$note'),
      ].where((line) => line.isNotEmpty).join('\n'),
      // A state all of them are in stands over them.
      state: waits || standing == widget.status
          ? null
          : NewsMark(
              strings('legal.approval.state.$standing'),
              news: switch (standing) {
                'approved' => News.good,
                'rejected' => News.critical,
                _ => News.calm,
              },
            ),
      goesOn: true,
      onTap: () => _open(row),
    );
  }
}
