/// What the pages about the guardrails are drawn with on a handset: the word for an outcome, how an
/// answer was reached, and the sheets a person answers one from.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/guardrail_repository.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/guardrails.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../kit/head.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart';
import 'duty_screen.dart';
import 'paper_pieces.dart';
import 'risk_screen.dart';

/// Who reads these pages and what they may do about what waits, handed on to every page opened
/// from them.
class GuardrailDesk {
  const GuardrailDesk({required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  GuardrailRepository get guardrails => GuardrailRepository(auth.api);
  LegalRepository get approvals => LegalRepository(auth.api);

  bool _can(String permission) => auth.user?.can(permission) ?? false;

  bool get mayTakeBack => _can('legal.approve_actions');
  bool get mayAskMore => mayTakeBack || _can('legal.manage_obligations');

  /// Opens a page over this one. This one asks its questions again afterwards: what was answered on
  /// the other may be what it lists.
  Future<void> open(BuildContext context, Widget page) async {
    await openPage<void>(context, page);
    if (context.mounted) await SectionedPage.refresh(context);
  }
}

String policyTitle(Strings strings, Json policy) =>
    inLanguage(strings, policy['title'], policy['title_ar']) ?? '';

/// Whose operations a policy covers.
String policyIsOf(Strings strings, GuardrailWords words, Json about) =>
    switch (nameOf(strings, about['entity']) ?? nameOf(strings, about['company'])) {
      final name? => named(name),
      null => words.word(strings, 'scope_kind', about['scope_kind']),
    };

/// Which of their operations it covers.
String policyCovers(Strings strings, GuardrailWords words, Json about) => about['operation'] == null
    ? strings('legal.guardrail.everyOperation')
    : words.operation(strings, about['operation']);

/// The names of several things in one line, each kept whole.
String namesOf(BuildContext context, List<Json> things) => formatsOf(context).list([
  for (final thing in things)
    if (nameOf(Strings.of(context), thing) case final name?) named(name),
]);

/// Counts by outcome in one line: "Held 2, Went ahead 5".
String countsIn(BuildContext context, GuardrailWords words, String kind, Object? counts) {
  final strings = Strings.of(context);

  return together(strings, [
    for (final (code, n) in countsOf(counts))
      '${words.word(strings, kind, code)} ${isolated(formatsOf(context).count(n))}',
  ]);
}

/// Who tried it, or what did where it was not a person.
String whoTried(Strings strings, GuardrailWords words, Json decision) =>
    nameOf(strings, decision['actor']) ?? words.word(strings, 'made_by', decision['made_by']);

/// What happens to an operation that waits if nobody answers it. Null where nothing does.
String? nextIfNobodyAnswers(BuildContext context, Json decision) {
  final strings = Strings.of(context);
  if (decision['escalated'] == true) return strings('legal.guardrail.escalated');

  final at = DateTime.tryParse('${decision['escalates_at'] ?? ''}');
  if (at == null) return null;

  return strings('legal.guardrail.${at.isAfter(DateTime.now()) ? 'escalates' : 'escalatesLate'}', {
    'at': isolated(formatsOf(context).dateTime('${decision['escalates_at']}')),
  });
}

/// What became of an operation, what a policy does or where one stands: a word, which the colour
/// only repeats. What went ahead, only watches or is over has no colour of its own.
class OutcomeChip extends StatelessWidget {
  const OutcomeChip(this.words, this.kind, this.code, {super.key});

  final GuardrailWords words;

  /// The kind of word: `effect`, `would`, `posture`, `policy_state`.
  final String kind;
  final Object? code;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);

    return StatusChip(
      words.word(Strings.of(context), kind, code),
      tone: switch (code) {
        'block' || 'blocked' || 'cannot_run' => colors.negative,
        'warn' || 'warned' => colors.warning,
        'hold' || 'held' || 'waiting_for_approval' || 'approved_not_in_force' => colors.info,
        'released' || 'in_force' => colors.positive,
        _ => null,
      },
    );
  }
}

/// What a policy is about: which operations, and what narrows it further.
class PolicyAbout extends StatelessWidget {
  const PolicyAbout(this.words, this.about, {super.key});

  final GuardrailWords words;
  final Json about;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => strings('legal.guardrail.$key');

    return Panel(
      title: t('about'),
      rows: [
        PanelRow(
          children: [
            Fact(t('whose'), policyIsOf(strings, words, about)),
            Fact(t('operation'), policyCovers(strings, words, about)),
            if (mapOrNull(about['rule_version']) case final rule?)
              Fact(t('rule'), _ruleOf(strings, rule['called'], rule['label'])),
            if (words.maybe(strings, 'violation_type', about['violation_type']) case final kind?)
              Fact(t('breachKind'), kind),
            if (words.maybe(strings, 'severity_threshold', about['severity']) case final how?)
              Fact(t('breachSeverity'), how),
            if (nameOf(strings, about['jurisdiction']) case final place?)
              Fact(t('place'), named(place)),
            if (about['activity'] ?? about['activity_code'] case final activity?)
              Fact(t('activity'), named(activity)),
          ],
        ),
      ],
    );
  }
}

// ─── How an answer was reached ───

/// Which policy spoke, over which record, what it asked for and what was there, and why no other
/// policy spoke instead.
///
/// The same whether it is what would happen now or what was decided last month. Then it is read from
/// the decision and not from today's policies, so it goes on saying what was true.
class HowReached extends StatelessWidget {
  const HowReached({
    super.key,
    required this.desk,
    required this.words,
    required this.title,
    required this.answer,
    required this.entity,
    required this.companies,
  });

  final GuardrailDesk desk;
  final GuardrailWords words;
  final String title;

  /// What the server said about one operation: the policy, the finding, and what was compared.
  final Json answer;
  final Json? entity;
  final List<Json> companies;

  /// Whose operation the policy is about, and whose this one was: names, which the page has.
  (String, String) _whose(BuildContext context, Strings strings, Object? scope) {
    final all = namesOf(context, companies);
    final name = nameOf(strings, entity);
    final mine = name == null ? all : named(name);

    return switch (scope) {
      'company' => (all, all),
      'legal_entity' => (mine, mine),
      _ => (words.word(strings, 'scope_kind', 'global'), mine),
    };
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    String t(String key, [Json? args]) => strings('legal.guardrail.$key', args);
    String? said(String kind, Object? code) => words.maybe(strings, kind, code);

    final policy = mapOrNull(answer['policy']);
    final read = rowsOf(answer['considered']);
    final more = ((answer['considered_total'] as num?)?.toInt() ?? read.length) - read.length;
    final others = rowsOf(answer['overruled']);
    final compared = rowsOf(answer['dimensions']);

    (String, String) sides(Json one) {
      final asked = one['state'] != 'not_asked';
      final own = switch (one['key']) {
        'scope' => _whose(context, strings, policy?['scope_kind']),
        'rule_version' => (
          _ruleOf(strings, answer['rule_called'], answer['rule_version']),
          _ruleOf(strings, answer['rule_called'], answer['rule_version']),
        ),
        _ => null,
      };

      final had = own?.$2 ?? labelOf(strings, one['had'], '');

      return (
        asked
            ? own?.$1 ?? labelOf(strings, one['wanted'], '')
            : words.word(strings, 'dimension_state', 'not_asked'),
        had.isEmpty ? t('nothingOnRecord') : had,
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Panel(
          title: title,
          rows: [
            PanelRow(
              children: [
                Fact(
                  t('policy'),
                  policy == null ? t('noPolicy') : named(policyTitle(strings, policy)),
                  note: said('because', answer['because']),
                  quiet: policy == null,
                ),
                if (policy != null) Fact(t('does'), said('posture', policy['posture']) ?? ''),
                Fact(
                  t('found'),
                  said('finding', answer['finding']) ?? '',
                  note: said('detail', answer['detail']),
                ),
              ],
            ),
          ],
        ),
        if (answer['softens_a_firmer_policy'] == true)
          NoteBox(tone: Urgency.warning, title: t('softens'), lines: [t('softensBody')]),
        if (read.isNotEmpty)
          FirstFew(
            count: read.length,
            most: 4,
            builder: (context, shown, toggle) => RowsCard(
              title: t('recordsRead'),
              rows: [for (final one in read.take(shown)) _record(context, strings, one)],
              foot: [
                ...toggle,
                if (more > 0 && shown == read.length)
                  ProseText(strings.plural('legal.guardrail.moreRecords', more), style: small),
              ],
            ),
          ),
        if (compared.isNotEmpty || others.isNotEmpty)
          FoldedParts([
            if (compared.isNotEmpty)
              (
                title: t('compared'),
                said: null,
                children: [
                  for (final one in compared)
                    if (sides(one) case (final wanted, final had))
                      _Compared(said('dimension', one['key']) ?? '', wanted: wanted, had: had),
                ],
              ),
            if (others.isNotEmpty)
              (
                title: t('others'),
                said: null,
                children: [
                  for (final other in others)
                    Padding(
                      padding: const EdgeInsets.only(top: 10),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        spacing: 4,
                        children: [
                          FigureRow(
                            start: Text(
                              named(policyTitle(strings, other)),
                              style: Theme.of(context).textTheme.labelLarge,
                            ),
                            end: OutcomeChip(words, 'posture', other['posture']),
                          ),
                          ProseText(
                            t('overruled', {
                              'why': words.word(strings, 'closer_by', other['because']),
                            }),
                            style: small,
                          ),
                        ],
                      ),
                    ),
                ],
              ),
          ]),
      ],
    );
  }

  /// The page of a record on the registers. A company matched to no legal entity has none.
  Widget? _pageOf(Json one) {
    final whose = entity;
    if (whose == null) return null;

    final of = Desk(auth: desk.auth, filters: desk.filters, entity: whose);

    return switch (one['source']) {
      'risk' => RiskScreen(desk: of, id: idOf(one['id'])),
      'obligation' => DutyScreen(desk: of, id: idOf(one['id'])),
      _ => null,
    };
  }

  /// A record that was read: what it is, what it was counted as, where it is kept and since when.
  Widget _record(BuildContext context, Strings strings, Json one) {
    String word(String kind, Object? code) => words.word(strings, kind, code);
    final page = _pageOf(one);
    final lacks = together(strings, [
      for (final code in listOf(one['missing'])) word('missing', code),
    ]);

    return RowTile(
      title:
          words.maybe(strings, 'violation_type', one['violation_type']) ??
          word('source', one['source']),
      lines: [
        together(strings, [
          word('finding', one['counted_as'] ?? one['kind']),
          if (one['severity'] case final severity?)
            '${strings('legal.guardrail.severity')}: ${word('severity', severity)}',
        ]),
        if (lacks.isNotEmpty) strings('legal.guardrail.lacks', {'what': lacks}),
        together(strings, [
          word('source', one['source']),
          named(nameOf(strings, one['jurisdiction'])),
          _ruleOf(strings, one['rule_called'], one['rule_version_label']),
        ]),
        if (one['since'] case final since?)
          '${strings('legal.guardrail.onRecordSince')} ${isolated(formatsOf(context).date('$since'))}',
      ],
      onTap: page == null ? null : () => openPage<void>(context, page),
    );
  }
}

/// One thing a policy can ask about: what it asked for, and what was there.
class _Compared extends StatelessWidget {
  const _Compared(this.question, {required this.wanted, required this.had});

  final String question;
  final String wanted;
  final String had;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Padding(
      padding: const EdgeInsets.only(top: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(question, style: Theme.of(context).textTheme.labelLarge),
          Fact(strings('legal.guardrail.policyAsks'), wanted),
          Fact(strings('legal.guardrail.thisOperation'), had),
        ],
      ),
    );
  }
}

/// Why one operation would meet what it would meet if it were tried now.
class WhyScreen extends StatelessWidget {
  const WhyScreen({
    super.key,
    required this.desk,
    required this.words,
    required this.operation,
    required this.answer,
    required this.entity,
  });

  final GuardrailDesk desk;
  final GuardrailWords words;
  final String operation;
  final Json answer;
  final Json entity;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final companies = rowsOf(answer['companies']);

    return Scaffold(
      appBar: HeadBar(title: ScreenTitle(strings('legal.guardrail.title'))),
      body: SectionedPage(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            RecordHead(
              title: words.operation(strings, operation),
              lines: [if (companies.isNotEmpty) namesOf(context, companies)],
            ),
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: OutcomeChip(words, 'would', answer['effect']),
            ),
            if (words.maybe(strings, 'what_to_do', answer['finding']) case final toDo?)
              ProseText(toDo, style: Theme.of(context).textTheme.bodyMedium),
            HowReached(
              desk: desk,
              words: words,
              title: strings('legal.guardrail.ifNow'),
              answer: answer,
              entity: entity,
              companies: companies,
            ),
          ],
        ),
      ),
    );
  }
}

// ─── Answering ───

/// One person's answer to an operation a policy stopped.
///
/// The choices are few and unlike one another: one lets a single file go, another lets a person
/// through for a week, a third says the platform was wrong. Each says what it does before it is
/// chosen, and nothing is chosen for the reader.
class AnswerSheet extends StatefulWidget {
  const AnswerSheet(this.desk, this.words, this.decision, {super.key});

  final GuardrailDesk desk;
  final GuardrailWords words;
  final Json decision;

  @override
  State<AnswerSheet> createState() => _AnswerSheetState();
}

class _AnswerSheetState extends State<AnswerSheet> with Acts {
  final _openedAt = DateTime.now().toUtc();
  String? _choice;
  String _said = '';
  String? _hours;
  bool _tried = false;

  /// Three of them end by themselves and are answered for. The other two are over when they are
  /// done.
  bool get _lasts => const {'override', 'correction', 'emergency'}.contains(_choice);

  /// What each length comes to on the clock, because that is what the person is answering for.
  List<(String, String, String?)> _lengths(Strings strings) => [
    for (final hours in lengthsUpTo(widget.words.longest(_choice!)))
      (
        '$hours',
        strings('legal.guardrail.lasts', {
          'length': hours < 72
              ? strings.plural('legal.guardrail.hours', hours)
              : strings.plural('legal.guardrail.days', hours ~/ 24),
          'at': isolated(
            formatsOf(context).dateTime(_openedAt.add(Duration(hours: hours)).toIso8601String()),
          ),
        }),
        null,
      ),
  ];

  Future<void> _send() async {
    final how = _choice!;
    setState(() => _tried = true);
    if (_lasts && (!isAReason(_said) || _hours == null)) return;

    final id = idOf(widget.decision['id']);
    final asked = mapOf(widget.decision['asked']);
    final seen = '${asked['seen_digest']}';
    final note = _said.trim().isEmpty ? null : _said.trim();
    final desk = widget.desk;
    int hours() => int.parse(_hours!);

    final done = await act(
      () => switch (how) {
        'release' => desk.approvals.approveRequest(
          idOf(asked['approval_id']),
          seenDigest: seen,
          note: note,
        ),
        'refuse' => desk.approvals.rejectRequest(
          idOf(asked['approval_id']),
          seenDigest: seen,
          note: note,
        ),
        'override' => desk.guardrails.override(id, reason: note!, hours: hours()),
        'correction' => desk.guardrails.correct(id, reason: note!, hours: hours()),
        _ => desk.guardrails.releaseInAnEmergency(id, reason: note!, hours: hours()),
      },
    );
    if (!done || !mounted) return;

    sayDone(context, Strings.of(context)('legal.guardrail.answers.$how.done'));
    Navigator.of(context).pop(true);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    String t(String key) => strings('legal.guardrail.$key');

    final decision = widget.decision;

    return ActSheet(
      title: t('answerTitle'),
      action: t('answers.${_choice ?? 'none'}.act'),
      danger: _choice == 'refuse',
      busy: busy,
      refusals: refusals,
      onDone: _choice == null ? null : _send,
      children: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 2,
          children: [
            Text(widget.words.subject(strings, decision), style: theme.textTheme.titleMedium),
            if (nameOf(strings, decision['actor']) case final who?)
              Text(isolated(who), style: theme.textTheme.bodyMedium),
            ProseText(
              inLanguage(strings, decision['reason_en'], decision['reason_ar']) ?? '',
              style: theme.textTheme.bodySmall,
            ),
          ],
        ),
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(t('answerAsk'), style: theme.textTheme.labelLarge),
            RadioGroup<String>(
              groupValue: _choice,
              onChanged: (chosen) => setState(() {
                _choice = chosen;
                _hours = null;
                _tried = false;
                refusals = const [];
              }),
              child: Column(
                children: [
                  for (final key in answersTo(decision))
                    RadioListTile<String>(
                      value: key,
                      contentPadding: EdgeInsets.zero,
                      title: Text(t('answers.$key.name'), style: theme.textTheme.bodyLarge),
                      subtitle: ProseText(t('answers.$key.does'), style: theme.textTheme.bodySmall),
                    ),
                ],
              ),
            ),
          ],
        ),
        if (_choice != null)
          WordsField(
            label: t(_lasts ? 'why' : 'note'),
            hint: _lasts ? t('whyHint') : null,
            error: _tried && _lasts && !isAReason(_said) ? t('whyHint') : null,
            value: _said,
            lines: 3,
            onChanged: (words) => setState(() => _said = words),
          ),
        if (_lasts)
          ChoiceField(
            label: t('howLong'),
            value: _hours,
            choices: _lengths(strings),
            required: true,
            error: _tried && _hours == null ? strings('legal.frame.needed') : null,
            onChanged: (hours) => setState(() => _hours = hours),
          ),
      ],
    );
  }
}

/// Asks why a release is taken back before its time, and takes it back.
Widget takeBackSheet(BuildContext page, GuardrailDesk desk, Json release) {
  final strings = Strings.of(page);

  return FormSheet(
    title: strings('legal.guardrail.takeBack'),
    body: strings('legal.guardrail.takeBackBody'),
    action: strings('legal.guardrail.takeBack'),
    danger: true,
    asks: (_) => [
      FormAsk.words(
        'reason',
        strings('legal.guardrail.why'),
        hint: strings('legal.guardrail.whyHint'),
        lines: 3,
        required: true,
      ),
    ],
    wrong: (_, answers) =>
        isAReason(answers['reason'] as String?) ? null : strings('legal.guardrail.whyHint'),
    send: (answers) async {
      await desk.guardrails.takeBack(idOf(release['id']), reason: '${answers['reason']}'.trim());
      if (page.mounted) sayDone(page, strings('legal.guardrail.takenBackDone'));

      return true;
    },
  );
}

/// A rule by its title. What was kept before a title could be found with it has its key.
String _ruleOf(Strings strings, Object? called, Object? label) =>
    labelOf(strings, called, named(label));
