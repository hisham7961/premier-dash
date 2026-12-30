/// One text that no longer says what it said: what differs, what that means, whom it concerns and
/// what should follow.
///
/// Nothing here moves a rule by itself. The page ends with a draft of one at most.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import '../../kit/kit.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'change_steps.dart';
import 'changed_text.dart';
import 'cost_of_change.dart';
import 'found_source.dart' show OnlyObserved;
import 'law_pieces.dart' show IfAny;
import 'paper_pieces.dart';
import 'place_parts.dart';
import 'source_pieces.dart';
import 'work_pieces.dart';

class ChangeScreen extends StatelessWidget {
  const ChangeScreen({super.key, required this.desk, required this.id});

  final Desk desk;
  final int id;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<bool>(
      title: strings('legal.change.change'),
      load: () => desk.law.change(id),
      words: () async => true,
      open: (id) => ChangeScreen(desk: desk, id: id),
      notFound: (title: strings('legal.change.notHere'), body: strings('legal.change.notHereBody')),
      regions: (context, answer, _) => _Change(context, desk, answer).parts,
    );
  }
}

/// The parts of the page, in the order somebody works through a changed text.
class _Change {
  _Change(this.context, this.desk, this.answer)
    : strings = Strings.of(context),
      change = mapOf(answer['data']),
      meta = mapOf(answer['meta']);

  final BuildContext context;
  final Desk desk;

  /// The whole answer: a new one after every act.
  final Json answer;
  final Json change;
  final Json meta;
  final Strings strings;

  /// What should follow, each with its answer.
  late final _steps = ChangeSteps(context, desk, change: change, meta: meta, done: _done);

  int get id => idOf(change['id']);
  Json get source => mapOf(change['source']);
  Json get may => mapOf(change['may']);
  String get state => '${mapOf(change['state'])['code']}';
  bool get isRead => change['read_at'] != null;

  String _w(String key, [Map<String, Object?>? args]) => strings('legal.change.$key', args);
  String _day(Object? value) => isolated(formatsOf(context).date(value as String?));

  /// Says what was done where the act has words for it, and reads the page again.
  Future<void> _done(Object answer) {
    if (answer is String) sayDone(context, answer);

    return RecordPage.of(context).again();
  }

  List<Widget> get parts {
    final isMine = _acts.isNotEmpty;
    final below = isMine || !_steps.isWaiting ? _reading : _steps.tile;

    return [
      if (Gripping.isFor(context))
        Gripping(above: _compared, below: below)
      else ...[
        _compared(),
        below(),
      ],
      if (mapOf(source['review_state'])['code'] == 'observed') OnlyObserved(desk, source),
      isMine || !_steps.isWaiting ? _steps.rest() : _reading(),
      // Whom it concerns is counted among every business here, which is not an adviser's to read.
      if (!desk.fromOutside)
        AsyncSection<Json>(
          key: ValueKey((answer, 'concerned')),
          title: _w('concerned'),
          rows: 2,
          panel: true,
          load: () => desk.law.impact(id),
          builder: (context, found) =>
              _concerned(rowsOf(found['entities']), rowsOf(found['activities'])),
        ),
      _found(),
      if (_behind case final rows when rows.isNotEmpty)
        Tile(
          padding: const EdgeInsets.symmetric(vertical: Space.two),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: rows),
        ),
    ];
  }

  // ─── What the text says now that it did not ───

  Widget _compared([Cuts? grip]) {
    final comparison = mapOf(change['comparison']);
    final passages = rowsOf(comparison['passages']);
    final same = (comparison['same'] as num?)?.toInt() ?? 0;
    final rest = comparison['shortened'] == true
        ? _w('shortened')
        : same > 0
        ? strings.plural('legal.change.same', same)
        : null;
    final texts = [
      for (final (words, copy) in [
        (_w('readBefore'), mapOf(change['before'])),
        (_w('readAfter'), mapOf(change['after'])),
      ])
        if (mapOf(copy['state'])['code'] == 'read')
          RecordAct(words, () async {
            await openPage<void>(
              context,
              TextScreen(
                title: nameOf(strings, source) ?? '',
                when: formatsOf(context).dateTime(copy['obtained_at'] as String?),
                load: () => desk.law.copy(idOf(source['id']), idOf(copy['id'])),
              ),
            );

            return null;
          }, quiet: true),
    ];

    return Tile(
      title: isolated(nameOf(strings, source) ?? ''),
      about: placeOfSource(strings, source),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            ProseText(howItDiffers(strings, change['size']), style: FigureSize.high.style(context)),
            if (passages.isEmpty)
              ProseText(_w('noPlaces'))
            else
              Semantics(
                container: true,
                label: _w('compare'),
                child: ShortList(first: 4, [
                  for (final passage in passages)
                    Padding(
                      padding: const EdgeInsets.only(bottom: Space.four),
                      child: Passage(passage),
                    ),
                ]),
              ),
            if (texts.isNotEmpty) ActRow(texts),
            if (grip != null || rest != null && passages.isNotEmpty)
              FractionallySizedBox(
                widthFactor: grip == null ? 1 : 0.46,
                alignment: AlignmentDirectional.centerStart,
                child: ConstrainedBox(
                  constraints: BoxConstraints(minHeight: grip == null ? 0 : Space.seven),
                  child: passages.isEmpty || rest == null
                      ? null
                      : ProseText(rest, style: context.type.bodySmall),
                ),
              ),
          ],
        ),
      ),
    );
  }

  // ─── Where it came from, and what goes on about it ───

  Widget _found() {
    final before = mapOrNull(change['before_version']);

    return Tile(
      title: _w('what'),
      about: saidOf(strings, change['found_by']),
      block: (hues) => hues.sky,
      child: Builder(
        builder: (context) => Pairs([
          (_w('foundLabel'), _day(change['detected_at'])),
          if (_held case final who?) (_w('with'), who),
          if (before != null)
            (
              _w('comparedWith'),
              before['effective_from'] == null
                  ? named(before['version_label'])
                  : _w('versionFrom', {
                      'name': named(before['version_label']),
                      'date': _day(before['effective_from']),
                    }),
            ),
        ]),
      ),
    );
  }

  /// With whom it lies, and until when.
  String? get _held {
    final task = mapOf(change['task']);
    final who = mapOf(task['assignee'])['name'];

    return who == null
        ? null
        : task['target_on'] == null
        ? named(who)
        : _w('byDay', {'name': named(who), 'date': _day(task['target_on'])});
  }

  List<Widget> get _behind {
    final work = rowsOf(change['work']);
    final again = rowsOf(change['looked_at_again']);
    Widget within(List<Widget> rows) => Padding(
      padding: EdgeInsets.fromLTRB(Tile.room.left, 0, Tile.room.right, Space.four),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.four,
        children: rows,
      ),
    );

    return [
      if (work.isNotEmpty)
        PartOfPlace(
          name: strings('legal.workOn.title'),
          stands: together(strings, [
            for (final row in work.take(1)) ...[
              row['holder'] == null ? strings('legal.duty.work.unheld') : named(row['holder']),
              saidOf(strings, row['state']),
            ],
          ]),
          child: within([for (final row in work) WorkHeld(row, auth: desk.auth)]),
        ),
      if (again.isNotEmpty)
        PartOfPlace(
          name: _w('again'),
          stands: formatsOf(context)
              .list([for (final run in again) isolated(nameOf(strings, run['entity']) ?? '')]),
          child: within([for (final run in again) _Again(run)]),
        ),
    ];
  }

  // ─── What it means, and the decision on it ───

  bool get _isAsked => mapOf(change['approval'])['status'] == 'pending';

  /// What this reader can do about the reading of it. Nothing else can be decided before somebody has
  /// said what the change is.
  List<RecordAct> get _acts => [
    if (may['decide'] == true) ...[
      RecordAct.asking(
        _w('accept'),
        () => noteSheet(
          strings,
          title: _w('accept'),
          body: _w('decisionBody'),
          send: (body) => desk.law.decide(id, 'accept', body),
        ),
        primary: true,
      ),
      RecordAct.asking(
        _w('refuse'),
        () => noteSheet(
          strings,
          title: _w('refuse'),
          body: isolated(nameOf(strings, source) ?? ''),
          label: _w('why'),
          needed: true,
          send: (body) => desk.law.decide(id, 'refuse', body),
        ),
      ),
    ] else if (may['read'] == true && isRead && !_isAsked)
      RecordAct.asking(
        _w('ask'),
        () => noteSheet(strings, title: _w('ask'), send: (body) => desk.law.ask(id, body)),
        primary: true,
      ),
    if (may['read'] == true)
      isRead
          ? RecordAct.asking(_w('correct'), _readSheet, quiet: true)
          : RecordAct.asking(_w('say'), _readSheet, primary: true),
  ];

  /// Reading it comes first and settles nothing. Accepting it says that the law changed, and changes
  /// no rule.
  Widget _reading([Cuts? grip]) {
    final guess = mapOrNull(change['suggestion']);
    final mayDecide = may['decide'] == true;
    final standing = switch (state) {
      'accepted' || 'refused' => heldBy(strings, change),
      _ when !isRead => _w('unread'),
      _ when _isAsked && !mayDecide => _w('asked'),
      _ => _w(mayDecide ? 'decisionBody' : 'notYours'),
    };

    return Tile(
      rank: _acts.isNotEmpty ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Semantics(header: true, child: Headline(_w('reading')))),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Text(saidOf(strings, change['state']) ?? '', style: context.type.headlineSmall),
                ProseText(standing, style: context.type.bodyMedium),
                if (change['decision_note'] case final String note)
                  Text(isolated(note), style: context.type.bodyMedium),
              ],
            ),
            if (isRead) ...[
              Pairs([
                (_w('kind'), saidOf(strings, change['kind']) ?? ''),
                (
                  _w('from'),
                  change['takes_effect_on'] == null ? _w('noDay') : _day(change['takes_effect_on']),
                ),
                (
                  _w('readBy'),
                  _w('onDay', {'name': named(change['read_by']), 'date': _day(change['read_at'])}),
                ),
              ]),
              if (change['reading_note'] case final String note)
                MergeSemantics(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Text(_w('note'), style: context.type.bodySmall),
                      Text(isolated(note), style: context.type.bodyLarge),
                    ],
                  ),
                ),
            ],
            // What an assistant made of it is never drawn as the reading of it.
            if (guess != null)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  Text(_w('suggestion'), style: context.type.labelLarge),
                  QuoteText(
                    saidOf(strings, guess) ?? '',
                    place: _w('suggestionBy', {
                      'model': named(guess['model']),
                      'date': _day(guess['written_at']),
                    }),
                  ),
                ],
              ),
            if (_acts.isNotEmpty) ActRow(_acts, done: _done),
          ],
        ),
      ),
    );
  }

  FormSheet _readSheet() => FormSheet(
    title: _w(isRead ? 'correct' : 'say'),
    body: isRead ? _w('correctBody') : null,
    action: strings('app.save'),
    held: {
      if (isRead) ...{
        'change_kind': mapOf(change['kind'])['code'],
        'takes_effect_on': change['takes_effect_on'],
        'note': change['reading_note'],
      },
    },
    asks: (_) => [
      FormAsk.choice('change_kind', _w('kind'), choicesOf(strings, meta['kinds']), required: true),
      FormAsk.day('takes_effect_on', _w('from'), hint: _w('fromHint')),
      FormAsk.words('note', _w('note'), lines: 4),
    ],
    // All of it is what somebody says now, so what was emptied is sent as none.
    send: (answers) => desk.law
        .read(id, {
          'change_kind': answers['change_kind'],
          'takes_effect_on': answers['takes_effect_on'],
          'note': switch ('${answers['note'] ?? ''}'.trim()) {
            '' => null,
            final words => words,
          },
        })
        .then((_) => true),
  );

  // ─── Whom it concerns ───

  /// Asked wherever a rule has a rate or would change: that a change has no amount, and why, is an
  /// answer too.
  bool get _hasACost => rowsOf(change['recommendations']).any(
    (row) =>
        row['rule'] != null &&
        (mapOf(row['rule'])['rate'] != null ||
            (const {'amend_rule', 'end_rule'}.contains(mapOf(row['kind'])['code']) &&
                mapOf(row['state'])['code'] != 'rejected')),
  );

  /// What a company does that the rules quoting this text name.
  String? _activities(List<Json> which) => which.isEmpty
      ? null
      : _w('activities', {
          'activities': formatsOf(context)
              .list([for (final one in which) named(nameOf(strings, one))]),
        });

  Widget _concerned(List<Json> rows, List<Json> activities) {
    final rules = rulesTouched(rowsOf(change['recommendations']));

    List<String> why(Json row) => [
      for (final reason in rowsOf(row['reasons'])) saidOf(strings, reason) ?? '',
      ?_activities(rowsOf(row['activities'])),
    ];
    // What is true of every one of them is said once.
    final shared = [
      if (rows.length > 1)
        for (final reason in why(rows.first))
          if (rows.every((row) => why(row).contains(reason))) reason,
    ];

    return RowPanel(
      title: _w('concerned'),
      about: rows.isEmpty
          ? _w('concernedNone')
          : {...shared, if (rows.length > 1) ?_activities(activities)}.join(' ').ifAny,
      children: [
        for (final row in rows)
          EntryRow(
            name: isolated(nameOf(strings, row['entity']) ?? ''),
            about: why(row).where((one) => !shared.contains(one)).join(' ').ifAny,
            beneath: _hasACost
                ? ActRow([
                    RecordAct(_w('cost'), () async {
                      await showSheet<void>(
                        context,
                        _Cost(desk: desk, change: id, entity: mapOf(row['entity']), rules: rules),
                      );

                      return null;
                    }, quiet: true),
                  ])
                : null,
          ),
      ],
    );
  }
}

/// What was worked out again because of it for one company.
class _Again extends StatelessWidget {
  const _Again(this.run);

  final Json run;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return MergeSemantics(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(isolated(nameOf(strings, run['entity']) ?? ''), style: context.type.titleSmall),
          ProseText(
            saidOf(strings, run['why']) ??
                switch (listOf(run['touched']).length) {
                  0 => strings('legal.change.nothingMoved'),
                  final moved => strings.plural('legal.change.moved', moved),
                },
            style: context.type.bodyMedium,
          ),
          if (run['finished_at'] case final String at)
            ProseText(isolated(formatsOf(context).date(at)), style: context.type.bodySmall),
        ],
      ),
    );
  }
}

/// What the proposed rules would come to for one entity on what it has on record.
///
/// Asked for one entity at a time and never added up: two entities are two companies' books.
class _Cost extends StatelessWidget {
  const _Cost({
    required this.desk,
    required this.change,
    required this.entity,
    required this.rules,
  });

  final Desk desk;
  final int change;
  final Json entity;

  /// The rules that the change touches, by version.
  final Map<String, Json> rules;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final name = strings('legal.change.costOf', {'name': named(nameOf(strings, entity))});

    return ConstrainedBox(
      constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.88),
      child: SingleChildScrollView(
        padding: pageRoom(context),
        child: AsyncSection<Json>(
          rows: 2,
          panel: true,
          load: () => desk.law.impact(change, entity: idOf(entity['id'])),
          builder: (context, answer) {
            final figure = mapOf(answer['figure']);

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                LeadFigure(
                  label: name,
                  metric: Metric.from(figure['total']),
                  scope: [ProseText(costScope(context, figure), style: small)],
                ),
                CostParts(figure, rules: rules),
              ],
            );
          },
        ),
      ),
    );
  }
}
