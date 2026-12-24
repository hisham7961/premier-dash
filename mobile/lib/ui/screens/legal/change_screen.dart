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
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show LinkLine;
import 'cost_of_change.dart';
import 'law_pieces.dart';
import 'legal_rates.dart';
import 'paper_pieces.dart';
import 'source_pieces.dart';
import 'source_screen.dart';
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
      next: (context, answer, _) => _Change(context, desk, answer).next,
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

  int get id => idOf(change['id']);
  Json get source => mapOf(change['source']);
  Json get may => mapOf(change['may']);
  String get state => '${mapOf(change['state'])['code']}';
  bool get isRead => change['read_at'] != null;
  bool get isRecorded => change['recorded_version_id'] != null;

  /// A change that was refused leaves nothing to do.
  bool get isAlive => state != 'refused';

  TextTheme get _text => Theme.of(context).textTheme;
  PremierColors get _colors => PremierColors.of(context);

  String _w(String key, [Map<String, Object?>? args]) => strings('legal.change.$key', args);
  String _day(Object? value) => isolated(formatsOf(context).date(value as String?));
  Widget _quiet(String words) => ProseText(words, style: _text.bodySmall);

  /// Says what was done where the act has words for it, and reads the page again.
  Future<void> _done(Object answer) {
    if (answer is String) sayDone(context, answer);

    return RecordPage.of(context).again();
  }

  List<Widget> get parts => [
    RecordHead(title: nameOf(strings, source) ?? '', lines: [placeOfSource(strings, source)]),
    if (mapOf(source['review_state'])['code'] == 'observed')
      NoteBox(
        title: strings('legal.lawSearch.found.states.observed'),
        lines: [strings('legal.lawSearch.found.changeWaits')],
        action: LinkLine(strings('legal.lawSearch.found.openSource'), () async {
          await openPage<void>(context, SourceScreen(desk: desk, id: idOf(source['id'])));
          if (context.mounted) await RecordPage.of(context).again();
        }),
      ),
    _whatChanged(),
    WorkOn(rowsOf(change['work']), auth: desk.auth),
    _compared(),
    _reading(),
    // Whom it concerns is counted among every business here, which is not an adviser's to read.
    if (!desk.fromOutside)
      AsyncSection<Json>(
        key: ValueKey((answer, 'concerned')),
        rows: 2,
        load: () => desk.law.impact(id),
        builder: (context, found) =>
            _concerned(rowsOf(found['entities']), rowsOf(found['activities'])),
      ),
    _steps(),
    if (rowsOf(change['looked_at_again']) case final runs when runs.isNotEmpty) _Again(runs),
  ];

  /// Nothing else can be decided before somebody has said what the change is.
  RecordAct? get next => may['read'] == true && !isRead
      ? RecordAct.asking(_w('say'), _readSheet, primary: true)
      : null;

  // ─── What differs ───

  Widget _whatChanged() {
    final before = mapOrNull(change['before_version']);
    final task = mapOf(change['task']);
    final who = mapOf(task['assignee'])['name'];

    return Panel(
      title: _w('what'),
      rows: [
        PanelRow(
          children: [
            ProseText(howItDiffers(strings, change['size']), style: _text.headlineSmall),
            const SizedBox(height: 2),
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: StatusChip(
                saidOf(strings, change['state']) ?? '',
                tone: changeTone(context, state),
              ),
            ),
          ],
        ),
        PanelRow(
          children: [
            Fact(
              _w('foundLabel'),
              _day(change['detected_at']),
              note: saidOf(strings, change['found_by']),
            ),
            if (before != null)
              Fact(
                _w('comparedWith'),
                before['effective_from'] == null
                    ? named(before['version_label'])
                    : _w('versionFrom', {
                        'name': named(before['version_label']),
                        'date': _day(before['effective_from']),
                      }),
              ),
            if (who != null)
              Fact(
                _w('with'),
                task['target_on'] == null
                    ? named(who)
                    : _w('byDay', {'name': named(who), 'date': _day(task['target_on'])}),
              ),
          ],
        ),
      ],
    );
  }

  Widget _compared() {
    final comparison = mapOf(change['comparison']);
    final passages = rowsOf(comparison['passages']);
    final same = (comparison['same'] as num?)?.toInt() ?? 0;
    final guess = mapOrNull(change['suggestion']);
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

    return Panel(
      title: _w('compare'),
      note: passages.isEmpty ? _w('noPlaces') : null,
      rows: [
        for (final passage in passages) PassageRow(passage),
        if (passages.isNotEmpty && rest != null) PanelRow(children: [_quiet(rest)]),
        // What an assistant made of it is never drawn as the reading of it.
        if (guess != null)
          PanelRow(
            children: [
              Text(_w('suggestion'), style: _text.labelLarge),
              QuoteText(
                saidOf(strings, guess) ?? '',
                place: _w('suggestionBy', {
                  'model': named(guess['model']),
                  'date': _day(guess['written_at']),
                }),
              ),
            ],
          ),
      ],
      foot: texts.isEmpty ? null : ActRow(texts),
    );
  }

  // ─── What it means, and the decision on it ───

  /// Reading it comes first and settles nothing. Accepting it says that the law changed, and changes
  /// no rule.
  Widget _reading() {
    final asked = mapOf(change['approval'])['status'] == 'pending';
    final mayDecide = may['decide'] == true;
    final standing = switch (state) {
      'accepted' || 'refused' => heldBy(strings, change),
      _ when !isRead => _w('unread'),
      _ when asked && !mayDecide => _w('asked'),
      _ => _w(mayDecide ? 'decisionBody' : 'notYours'),
    };

    return Panel(
      title: _w('reading'),
      rows: [
        if (isRead)
          PanelRow(
            children: [
              Fact(_w('kind'), saidOf(strings, change['kind']) ?? ''),
              Fact(
                _w('from'),
                change['takes_effect_on'] == null ? _w('noDay') : _day(change['takes_effect_on']),
                quiet: change['takes_effect_on'] == null,
              ),
              Fact(
                _w('readBy'),
                _w('onDay', {'name': named(change['read_by']), 'date': _day(change['read_at'])}),
              ),
              if (change['reading_note'] case final String note) ...[
                const SizedBox(height: 2),
                Text(_w('note'), style: _text.bodyMedium),
                Text(isolated(note), style: _text.bodyLarge),
              ],
            ],
          ),
        PanelRow(
          children: [
            ProseText(standing, style: _text.bodyMedium?.copyWith(color: _colors.text)),
            if (change['decision_note'] case final String note)
              Text(isolated(note), style: _text.bodyMedium),
          ],
        ),
      ],
      foot: switch ([
        if (mayDecide) ...[
          RecordAct.asking(
            _w('accept'),
            () => _noteSheet(
              title: _w('accept'),
              body: _w('decisionBody'),
              send: (body) => desk.law.decide(id, 'accept', body),
            ),
            primary: true,
          ),
          RecordAct.asking(
            _w('refuse'),
            () => _noteSheet(
              title: _w('refuse'),
              label: _w('why'),
              needed: true,
              send: (body) => desk.law.decide(id, 'refuse', body),
            ),
          ),
        ] else if (may['read'] == true && isRead && !asked)
          RecordAct.asking(
            _w('ask'),
            () => _noteSheet(title: _w('ask'), send: (body) => desk.law.ask(id, body)),
            primary: true,
          ),
        if (may['read'] == true && isRead) RecordAct.asking(_w('correct'), _readSheet, quiet: true),
      ]) {
        [] => null,
        final acts => ActRow(acts, done: _done),
      },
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

  FormSheet _noteSheet({
    required String title,
    required Future<void> Function(Json body) send,
    String? body,
    String? action,
    String? label,
    bool needed = false,
  }) => FormSheet(
    title: title,
    body: body,
    action: action ?? title,
    asks: (_) => [FormAsk.words('note', label ?? _w('comment'), required: needed, lines: 3)],
    send: (answers) => send(filledIn(const ['note'], answers)).then((_) => true),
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

    return Panel(
      title: _w('concerned'),
      note: switch (rows.length) {
        0 => _w('concernedNone'),
        1 => null,
        _ => _activities(activities),
      },
      rows: [
        for (final row in rows)
          PanelRow(
            children: [
              Text(isolated(nameOf(strings, row['entity']) ?? ''), style: _text.titleMedium),
              for (final reason in rowsOf(row['reasons']))
                ProseText(saidOf(strings, reason) ?? '', style: _text.bodyMedium),
              if (_activities(rowsOf(row['activities'])) case final said?)
                ProseText(said, style: _text.bodyMedium),
              if (_hasACost)
                ActRow([
                  RecordAct(_w('cost'), () async {
                    await showSheet<void>(
                      context,
                      _Cost(desk: desk, change: id, entity: mapOf(row['entity']), rules: rules),
                    );

                    return null;
                  }, quiet: true),
                ]),
            ],
          ),
      ],
    );
  }

  // ─── What should follow ───

  /// Each step is taken up or left by a person. The furthest any of them goes is a draft of a rule,
  /// which applies to nobody until it is approved.
  Widget _steps() => Panel(
    title: _w('steps'),
    rows: [for (final step in rowsOf(change['recommendations'])) _step(step)],
    foot: desk.keepsSources && isAlive
        ? ActRow([RecordAct.asking(_w('propose'), _proposeSheet)], done: _done)
        : null,
  );

  Widget _step(Json step) {
    final rule = mapOrNull(step['rule']);
    final wanted = mapOf(mapOf(step['proposed'])['outcome'])['rate'];
    final drafted = mapOrNull(step['drafted']);
    final decided = mapOf(step['state'])['code'];
    final text = isTextStep(step);

    return PanelRow(
      children: [
        Text(isolated(stepName(strings, step)), style: _text.titleMedium),
        if (decided != 'proposed')
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: StatusChip(
              saidOf(strings, step['state']) ?? '',
              tone: decided == 'accepted' ? _colors.positive : null,
            ),
          ),
        // What it says to do, where its name is the rule it is about.
        if (rule != null)
          ProseText(
            [
              '${saidOf(strings, step['kind'])}.',
              if (step['article'] != null) _w('quotes', {'article': named(step['article'])}),
              if (rule['rate'] != null) _w('itsRate', {'rate': percentOf(rule['rate'])}),
            ].join(' '),
            style: _text.bodyMedium,
          ),
        if (step['what'] case final String what) Text(isolated(what), style: _text.bodyLarge),
        if (wanted != null)
          ProseText(_w('wantsRate', {'rate': percentOf(wanted)}), style: _text.bodyLarge),
        if (step['proposed_by'] != null)
          _quiet(_w('proposedBy', {'name': named(step['proposed_by'])})),
        if (step['decided_by'] != null)
          _quiet(
            _w('decidedOn', {'name': named(step['decided_by']), 'date': _day(step['decided_at'])}),
          ),
        if (step['decision_note'] case final String note)
          Text(isolated(note), style: _text.bodySmall),
        if (drafted != null)
          LinkText(
            _w('drafted', {'name': named(drafted['version_label'])}),
            onTap: intoRule(context, desk, drafted['id']),
          ),
        if (text && isAlive && !isRecorded && !isRead) _quiet(_w('afterReading')),
        if (text && isRecorded) ...[
          _quiet(_w('onRecord')),
          LinkText(
            _w('openSource'),
            onTap: desk.intoRecord(
              'legal.source',
              source['id'],
              () => openPage<void>(context, SourceScreen(desk: desk, id: idOf(source['id']))),
            ),
          ),
        ],
        if (isAlive && stepIsOpen(step, recorded: isRecorded)) ActRow(_actsOn(step), done: _done),
      ],
    );
  }

  List<RecordAct> _actsOn(Json step) {
    if (isTextStep(step)) {
      return [if (desk.keepsSources && isRead) RecordAct.asking(_w('recordNew'), _recordSheet)];
    }
    if (!desk.decidesOnTexts) return const [];

    final what = named(stepName(strings, step));
    Future<void> Function(Json body) decide(String act) =>
        (body) => desk.law.decideStep(id, idOf(step['id']), act, body);

    return [
      RecordAct.asking(
        _w('follow'),
        () => _noteSheet(
          title: _w('followOf', {'what': what}),
          action: _w('follow'),
          send: decide('accept'),
        ),
      ),
      RecordAct.asking(
        _w('leave'),
        () => _noteSheet(
          title: _w('leaveOf', {'what': what}),
          action: _w('leave'),
          label: _w('why'),
          needed: true,
          send: decide('reject'),
        ),
        quiet: true,
      ),
    ];
  }

  /// The words are taken from the copy that was compared. Without one they are asked for.
  FormSheet _recordSheet() {
    final kept = mapOf(mapOf(change['after'])['state'])['code'];
    List<FormAsk> asks(Json answers) => textAsks(
      strings,
      answers,
      mayCopy: kept != 'not_kept',
      authoritative: source['is_authoritative'] == true,
      states: meta['verification_states'],
      wordsKept: kept == 'read',
    );

    return FormSheet(
      title: _w('recordNew'),
      action: _w('recordNew'),
      held: {
        'effective_from': change['takes_effect_on'],
        'verification_state': firstCode(meta['verification_states']),
      },
      asks: asks,
      send: (answers) => desk.law
          .recordChanged(id, textBody(asks(answers), answers))
          .then((_) => strings('legal.source.recorded')),
    );
  }

  FormSheet _proposeSheet() {
    final rules = rulesTouched(rowsOf(change['recommendations']));
    final kinds = [
      for (final row in rowsOf(meta['recommendations']))
        if (canPropose(row['code'], rules)) row,
    ];

    FormAsk ask(String name) => switch (name) {
      'kind' => FormAsk.choice(name, _w('whatToDo'), choicesOf(strings, kinds), required: true),
      'legal_rule_version_id' => FormAsk.choice(name, _w('rule'), [
        for (final MapEntry(:key, :value) in rules.entries)
          (key, isolated(titleIn(strings, value) ?? key), null),
      ], required: true),
      'what' => FormAsk.words(name, _w('whatShould'), required: true, lines: 3),
      'rate' => FormAsk.words(name, _w('newRate'), number: true),
      'effective_from' => FormAsk.day(name, strings('legal.source.from')),
      _ => FormAsk.day(name, strings('legal.source.until'), required: true),
    };

    return FormSheet(
      title: _w('propose'),
      body: _w('proposeBody'),
      action: _w('proposeIt'),
      asks: (answers) => [for (final name in stepAsks(answers, rules)) ask(name)],
      send: (answers) => desk.law
          .propose(id, stepBody(filledIn(stepAsks(answers, rules), answers)))
          .then((_) => true),
    );
  }
}

/// What was worked out again because of it, company by company.
class _Again extends StatelessWidget {
  const _Again(this.runs);

  final List<Json> runs;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;

    return Panel(
      title: strings('legal.change.again'),
      rows: [
        for (final run in runs)
          PanelRow(
            children: [
              Text(isolated(nameOf(strings, run['entity']) ?? ''), style: text.titleMedium),
              ProseText(
                saidOf(strings, run['why']) ??
                    switch (listOf(run['touched']).length) {
                      0 => strings('legal.change.nothingMoved'),
                      final moved => strings.plural('legal.change.moved', moved),
                    },
                style: text.bodyMedium,
              ),
              if (run['finished_at'] case final String at)
                ProseText(isolated(formatsOf(context).date(at)), style: text.bodySmall),
            ],
          ),
      ],
    );
  }
}

/// One place of the text, with what was taken out of it and what was put in.
///
/// Struck out and underlined as well as coloured, and said in words to somebody who listens. The
/// law keeps its own direction: an English article inside an Arabic page still runs left to right.
class PassageRow extends StatelessWidget {
  const PassageRow(this.passage, {super.key});

  final Json passage;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final kind = '${passage['kind']}';
    final compared = rowsOf(passage['parts']);
    // A place that is new, or gone, is one run of words.
    final parts = [
      if (compared.isEmpty)
        kind == 'removed'
            ? ('removed', '${passage['before'] ?? ''}')
            : ('added', '${passage['after'] ?? ''}')
      else
        for (final part in compared) ('${part['do']}', '${part['words'] ?? ''}'),
    ];

    TextSpan marked(String words, String said, Color color, TextDecoration line) => TextSpan(
      text: words,
      semanticsLabel: '$said $words',
      style: TextStyle(color: color, decoration: line, decorationColor: color),
    );

    return PanelRow(
      children: [
        Text(strings('legal.change.passage.$kind'), style: theme.textTheme.labelLarge),
        Text.rich(
          TextSpan(
            children: [
              for (final (index, (does, words)) in parts.indexed) ...[
                if (index > 0) const TextSpan(text: ' '),
                switch (does) {
                  'added' => marked(
                    words,
                    strings('legal.change.wordsIn'),
                    colors.positive,
                    TextDecoration.underline,
                  ),
                  'removed' => marked(
                    words,
                    strings('legal.change.wordsOut'),
                    colors.negative,
                    TextDecoration.lineThrough,
                  ),
                  _ => TextSpan(text: words),
                },
              ],
            ],
          ),
          textDirection: directionOf(parts.map((part) => part.$2).join(' ')),
          style: theme.textTheme.bodyLarge,
        ),
      ],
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
        padding: const EdgeInsets.fromLTRB(16, 0, 16, 28),
        child: AsyncSection<Json>(
          rows: 2,
          panel: true,
          load: () => desk.law.impact(change, entity: idOf(entity['id'])),
          builder: (context, answer) {
            final figure = mapOf(answer['figure']);

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 14,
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
