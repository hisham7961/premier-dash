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
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';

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

/// Who tried it, since when it waits, and what comes next if nobody answers.
List<String> whoAndSince(BuildContext context, GuardrailWords words, Json hold) {
  final strings = Strings.of(context);

  return [
    named(whoTried(strings, words, hold)),
    strings('legal.guardrail.since', {
      'at': isolated(formatsOf(context).dateTime('${hold['decided_at']}')),
    }),
    ?nextIfNobodyAnswers(context, hold),
    if (mapOf(hold['may'])['own'] == true && !answersTo(hold).contains('release'))
      strings('legal.guardrail.yourOwn'),
  ];
}

/// What a policy is about: which operations, and what narrows it further.
class PolicyAbout extends StatelessWidget {
  const PolicyAbout(this.words, this.about, {super.key, this.grip});

  final GuardrailWords words;
  final Json about;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => strings('legal.guardrail.$key');

    return Tile(
      title: grip == null ? t('about') : null,
      block: (hues) => hues.sky,
      grip: grip,
      child: Builder(
        builder: (context) => _under(
          BesideGrip(grip, child: Headline(t('about'))),
          Pairs([
            (t('whose'), policyIsOf(strings, words, about)),
            (t('operation'), policyCovers(strings, words, about)),
            if (mapOrNull(about['rule_version']) case final rule?)
              (t('rule'), ruleOf(strings, rule['called'], rule['label'])),
            if (words.maybe(strings, 'violation_type', about['violation_type']) case final kind?)
              (t('breachKind'), kind),
            if (words.maybe(strings, 'severity_threshold', about['severity']) case final how?)
              (t('breachSeverity'), how),
            if (nameOf(strings, about['jurisdiction']) case final place?)
              (t('place'), named(place)),
            if (about['activity'] ?? about['activity_code'] case final activity?)
              (t('activity'), named(activity)),
          ]),
        ),
      ),
    );
  }

  Widget _under(Widget name, Widget facts) => grip == null
      ? facts
      : Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [name, facts],
        );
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
  final _asks = GlobalKey();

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
    if (_lasts && (!isAReason(_said) || _hours == null)) return _showWhatItAsks();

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

  void _choose(String chosen) {
    Feel.choose();
    setState(() {
      _choice = chosen;
      _hours = null;
      _tried = false;
      refusals = const [];
    });
    _showWhatItAsks();
  }

  /// What the answer asks for opens under it, and comes into sight where that is below the fold.
  void _showWhatItAsks() => WidgetsBinding.instance.addPostFrameCallback((_) {
    final asks = _asks.currentContext;
    if (asks == null || !asks.mounted) return;
    Scrollable.ensureVisible(
      asks,
      duration: MediaQuery.disableAnimationsOf(asks) ? Duration.zero : Time.base,
      alignmentPolicy: ScrollPositionAlignmentPolicy.keepVisibleAtEnd,
    );
  });

  /// Answers of one reach, each before the gate as it would leave it, and under the chosen one what it asks for.
  Widget _asked(String name, List<String> answers) {
    final strings = Strings.of(context);
    String t(String key) => strings('legal.guardrail.$key');
    if (answers.isEmpty) return const SizedBox.shrink();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Headline(name),
        for (final key in answers) ...[
          ChoiceRow(
            t('answers.$key.name'),
            about: t('answers.$key.does'),
            lead: GateMark(switch (key) {
              'refuse' => AtGate.ends,
              'emergency' => AtGate.marked,
              _ => AtGate.passes,
            }),
            isChosen: key == _choice,
            isRinged: true,
            onTap: () => _choose(key),
          ),
          if (key == _choice)
            Padding(
              key: _asks,
              padding: const EdgeInsets.only(top: Space.one, bottom: Space.three),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.three,
                children: [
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
              ),
            ),
        ],
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    String t(String key) => strings('legal.guardrail.$key');

    final decision = widget.decision;
    final all = answersTo(decision);
    // What closes this one request stands before what reaches past it.
    const once = {'release', 'refuse'};

    return ActSheet(
      title: t('answerTitle'),
      about: together(strings, [
        widget.words.subject(strings, decision),
        named(nameOf(strings, decision['actor'])),
      ]),
      action: t('answers.${_choice ?? 'none'}.act'),
      danger: _choice == 'refuse',
      busy: busy,
      refusals: refusals,
      onDone: _choice == null ? null : _send,
      children: [
        ProseText(
          inLanguage(strings, decision['reason_en'], decision['reason_ar']) ?? '',
          style: theme.textTheme.bodySmall,
        ),
        _asked(t('answerAsk'), [
          for (final key in all)
            if (once.contains(key)) key,
        ]),
        _asked(t(all.any(once.contains) ? 'answerBeyond' : 'answerAsk'), [
          for (final key in all)
            if (!once.contains(key)) key,
        ]),
      ],
    );
  }
}

/// Asks why a release is taken back before its time, and takes it back.
Widget takeBackSheet(BuildContext page, GuardrailDesk desk, GuardrailWords words, Json release) {
  final strings = Strings.of(page);

  return FormSheet(
    title: strings('legal.guardrail.takeBack'),
    about: together(strings, [
      release['kind'] == null ? null : words.word(strings, 'release_kind', release['kind']),
      named(nameOf(strings, release['granted_to'])),
    ]),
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
String ruleOf(Strings strings, Object? called, Object? label) =>
    labelOf(strings, called, named(label));
