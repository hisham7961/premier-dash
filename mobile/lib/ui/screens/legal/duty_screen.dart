/// One duty: how it stands and why, by when, on what evidence, under which rule, and who has it.
///
/// The status is worked out from the record and is never typed here. What a person can do is record
/// evidence, decide on it, ask for another reading of it, and say how far the work has come.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/duties_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'duty_evidence.dart';
import 'duty_lead.dart';
import 'duty_part.dart';
import 'duty_pieces.dart';
import 'duty_work.dart';
import 'law_pieces.dart';
import 'legal_links.dart';
import 'paper_pieces.dart';

class DutyScreen extends StatelessWidget {
  const DutyScreen({super.key, required this.desk, required this.id});

  final Desk desk;
  final int id;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<bool>(
      title: strings('legal.duty.duty'),
      load: () => DutiesRepository(desk.auth.api).duty(id),
      words: () async => true,
      open: (id) => DutyScreen(desk: desk, id: id),
      notFound: (title: strings('legal.duty.notHere'), body: strings('legal.duty.notHereBody')),
      regions: (context, answer, _) => _Duty(context, desk, answer).parts,
      hasSides: true,
    );
  }
}

/// The parts of the page, in the order somebody asks about a duty.
class _Duty extends DutyPart {
  _Duty(super.context, super.desk, super.answer);

  late final lead = DutyLead(this);
  late final evidence = DutyEvidence(this);
  late final inHand = DutyWork(this);

  /// How far its day is, how it stands and what is asked of the reader; what bears it out; and the rest folded, each line saying
  /// what lies in it. What nobody recorded and those lines stand beside the others where there is room.
  List<Widget> get parts => [
    Sides([
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: lead.pieces,
      ),
      if (rowsOf(duty['missing']) case final missing when missing.isNotEmpty && !lead.missesFirst)
        MissingPieces(missing, title: w('needed'), link: linkerOf(context, desk)),
      ?evidence.panel(isAsked: lead.asksForEvidence),
      Aside(
        RowPanel(
          children: [
            _rules(),
            if (duty['due_on'] != null || _next.isNotEmpty || duty['is_place_switched_off'] == true)
              _due(),
            inHand.work(),
            ?inHand.judgement(),
            FoldRow(
              name: w('history.title'),
              within: (_) => _History(key: ObjectKey(answer), desk: desk, id: id),
            ),
          ],
        ),
      ),
      Aside(
        ExplainNotes([
          saidOf(strings, meta['boundary']),
          if (duty['due_on'] != null) w('noShift'),
        ], title: w('workedOut')),
      ),
    ]),
  ];

  List<String> get _next => [
    for (final one in rowsOf(duty['next_dates']))
      if (one['due_on'] != null)
        one['moved_from'] == null
            ? dayOf(one['due_on'])
            : w('nextMoved', {'date': dayOf(one['due_on']), 'from': dayOf(one['moved_from'])}),
  ];

  // ─── How its day was found ───

  Widget _due() {
    final from = mapOrNull(duty['due_from']);
    final by = mapOf(duty['due_by_rule']);
    final version = mapOf(duty['due_by_version'])['version_label'];
    final dayOff = mapOf(duty['due_day']);
    final counted = from == null
        ? null
        : together(strings, [
            saidOf(strings, from['anchor']),
            if (from['on'] != null) dayOf(from['on']),
          ]);

    return FoldRow(
      name: w('dueDate'),
      about: counted == null ? null : '${w('countedFrom')} ${amidLine(counted)}',
      within: (context) => lines([
        if (saidOf(strings, dayOff['says']) case final said?) quiet(said),
        if (counted != null) Fact(w('countedFrom'), counted),
        if (inLanguage(strings, by['title'], by['title_ar']) case final rule?)
          Fact(
            w('datedBy'),
            version == null
                ? isolated(rule)
                : w('datedByVersion', {'rule': isolated(rule), 'version': isolated('$version')}),
          ),
        if (mapOrNull(dayOff['moved_from']) case final moved?)
          Fact(w('movedFrom'), together(strings, [?_dayOffOf(moved), dayOf(moved['on'])])),
        // When it comes back, as far as an approved rule reaches.
        if (_next.isNotEmpty)
          Fact(w('next'), together(strings, _next))
        else if (duty['is_place_switched_off'] == true)
          Fact(w('next'), w('nextNone')),
      ]),
    );
  }

  /// The day off a date was moved from, by the name of the holiday where it has one.
  String? _dayOffOf(Json moved) {
    final day = mapOf(moved['day']);

    return switch (day['code']) {
      'holiday' => named(nameOf(strings, day['holiday'])),
      'weekend' => saidOf(strings, day),
      _ => null,
    };
  }

  // ─── Whether it applies, and which rules and texts say so ───

  /// Several rules can ask for one filing. Each is shown with what it answered on its own and the
  /// texts it quotes, so a filing two laws agree on is told from one that rests on a single text.
  Widget _rules() {
    final rules = rowsOf(duty['contributions']);
    final trust = mapOf(meta['rule_trust']);
    // The paper or the licence behind a duty no rule produced, or what set the rule off.
    final from = saidOf(strings, duty['came_from']);

    String rule(Object? one) {
      final read = mapOf(one);

      return inLanguage(strings, read['title'], read['title_ar']) ?? '${read['key'] ?? ''}';
    }

    return FoldRow(
      name: w('applies'),
      about: [
        w('applicability.${duty['applicability']}'),
        // What makes the answer doubtful is said before anybody opens it.
        if (trust['is_stale'] == true) w('trustStale'),
        if (trust['has_undecided_change'] == true) w('trustChange'),
      ].join('\n'),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          lines([
            if (saidOf(strings, duty['applies_because']) case final why?)
              ProseText(why, style: textTheme.bodyMedium),
            if (_addedBy case final who?) quiet(who),
            // What somebody wrote about why it applies. A note that only repeats what it came from is
            // not said twice.
            if (duty['basis_given'] ?? (from == null ? duty['manual_provenance'] : null)
                case final why?)
              quiet(quoted(why)),
            if (from != null)
              switch (legalLink(
                context,
                mapOf(duty['came_from'])['link'] as String?,
                auth: desk.auth,
                filters: desk.filters,
              )) {
                final open? => LinkText(from, onTap: open),
                null => quiet(from),
              },
            // Whose periods these are, where an authority gave this company its own.
            if (mapOrNull(duty['period_given']) case final given?) ...[
              quiet(saidOf(strings, given) ?? ''),
              if (legalLink(
                    context,
                    given['link'] as String?,
                    auth: desk.auth,
                    filters: desk.filters,
                  )
                  case final open?)
                LinkText(w('openEntity'), onTap: open),
            ],
          ]),
          for (final line in rules)
            lines([
              if (mapOrNull(line['rule_version']) case final version?)
                LinkText(
                  isolated(rule(line['rule'])),
                  onTap: intoRule(context, desk, version['id']),
                )
              else
                Text(isolated(rule(line['rule'])), style: textTheme.labelLarge),
              if (rules.length > 1)
                if (saidOf(strings, line['applies_because']) case final why?) quiet(why),
              quiet(
                [
                  w('version', {'version': mapOf(line['rule_version'])['version_label'] ?? ''}),
                  if (_textsOf(line) case final texts when texts.isNotEmpty)
                    w('readFrom', {'texts': formatsOf(context).list(texts)}),
                ].join('. '),
              ),
              if (mapOrNull(line['trace_in_words']) case final trace?)
                FoldedPart(title: w('howAnswered'), inset: 0, children: [ConditionTree(trace)]),
            ]),
          for (final one in rowsOf(duty['exceptions']))
            lines([
              Text(isolated(rule(one['rule'])), style: textTheme.labelLarge),
              quiet(
                [
                  w(one['is_full'] == true ? 'exemptionFull' : 'exemptionPart'),
                  if (one['effective_from'] != null)
                    w('from', {'date': dayOf(one['effective_from'])}),
                ].join('. '),
              ),
            ]),
          if ([
                ?saidOf(strings, status['rule_approval_state']),
                ?saidOf(strings, trust['verification']),
                if (trust['is_stale'] == true) w('trustStale'),
                if (trust['has_undecided_change'] == true) w('trustChange'),
              ]
              case final standing when standing.isNotEmpty)
            quiet(standing.join(' ')),
        ],
      ),
    );
  }

  /// Who put it there, for one that a rule did not find by itself. Nobody recorded a duty that was
  /// read off the company's own record.
  String? get _addedBy {
    final by = duty['recorded_by'];
    if (const {
      'came_with_a_list',
      'added_and_found_by_a_rule_since',
    }.contains(mapOf(duty['how_it_came'])['code'])) {
      return together(strings, [
        saidOf(strings, duty['how_it_came']),
        if (by != null) named(by),
        if (duty['recorded_at'] != null) dayOf(duty['recorded_at']),
      ]);
    }

    return by != null && duty['origin'] == 'manual' ? w('byHand', {'name': named(by)}) : null;
  }

  List<String> _textsOf(Json line) => {
    for (final source in rowsOf(line['sources']))
      ?switch ((
        source['article_note'],
        nameOf(strings, mapOf(source['source_version'])['source']),
      )) {
        (final Object article, final String text) => w('textAt', {
          'article': named(article),
          'text': named(text),
        }),
        (_, final String text) => named(text),
        (final Object article, _) => named(article),
        _ => null,
      },
  }.toList();
}

/// Every answer this duty has had, latest first, asked for when somebody opens it.
///
/// What an answer was worked out from is kept with it. Working it out again runs that same rule on
/// those same readings and says whether it still gives the answer on record.
class _History extends StatefulWidget {
  const _History({super.key, required this.desk, required this.id});

  final Desk desk;
  final int id;

  @override
  State<_History> createState() => _HistoryState();
}

class _HistoryState extends State<_History> with Acts {
  /// What came of working one out again, by its number.
  final _found = <int, String>{};

  DutiesRepository get _duties => DutiesRepository(widget.desk.auth.api);

  Future<void> _again(int evaluation) => act(() async {
    final answer = await _duties.again(widget.id, evaluation);
    if (!mounted) return;
    final said = saidOf(Strings.of(context), answer['said']);
    if (said != null) setState(() => _found[evaluation] = said);
  });

  @override
  Widget build(BuildContext context) => AsyncSection<List<Json>>(
    rows: 2,
    load: () => _duties.history(widget.id),
    builder: (context, rows) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (index, row) in rows.indexed) ...[
          if (index > 0) const SizedBox(height: Space.three),
          _one(row),
        ],
        if (refusals.isNotEmpty) ...[const SizedBox(height: 10), RefusalNote(refusals)],
      ],
    ),
  );

  /// One of them: what it read and why, with the press at its end that works it out again, and what came of that.
  Widget _one(Json row) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final theme = Theme.of(context).textTheme;
    final id = idOf(row['id']);

    final said = _found[id];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          spacing: Space.two,
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 2,
                children: [
                  ProseText(
                    strings('legal.duty.history.on', {
                      'status': strings('legal.status.${row['status']}'),
                      'date': isolated(formats.date('${row['judged_on']}')),
                    }),
                    style: theme.labelLarge,
                  ),
                  if (saidOf(strings, row['because']) case final why?)
                    ProseText(why, style: theme.bodySmall),
                  ProseText(
                    together(strings, [
                      strings('legal.duty.history.cause.${row['cause']}'),
                      if (row['caused_by'] != null) named(row['caused_by']),
                      isolated(formats.dateTime('${row['evaluated_at']}')),
                    ]),
                    style: theme.bodySmall,
                  ),
                ],
              ),
            ),
            if (said == null)
              RoundAct(
                Signs.sync,
                says: strings('legal.duty.history.again'),
                ground: context.shades.up,
                onPressed: busy ? null : () => _again(id),
              ),
          ],
        ),
        if (said != null)
          Semantics(
            liveRegion: true,
            child: Padding(
              padding: const EdgeInsets.only(top: Space.one),
              child: ProseText(said, style: theme.bodyMedium),
            ),
          ),
      ],
    );
  }
}
