/// A policy being written: a new one, or the next words of one there is.
///
/// Nothing here takes effect. What is sent is a proposal that somebody else agrees to, so whoever
/// writes it sees what the words would have done before proposing them. A refusal leaves every word
/// where it was.
library;

import 'package:flutter/foundation.dart' show mapEquals;
import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/guardrails.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../kit/head.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'guardrail_pieces.dart';
import 'guardrail_trial.dart';
import 'law_pieces.dart' show unlessGone;
import 'paper_pieces.dart';
import 'searched_list.dart' show bothOf;

/// Answers with the id of the policy that was proposed, or with null where nothing was.
class GuardrailPolicyForm extends StatefulWidget {
  const GuardrailPolicyForm({super.key, required this.desk, this.id});

  final GuardrailDesk desk;

  /// The policy whose next words these are, or null for a new one.
  final int? id;

  @override
  State<GuardrailPolicyForm> createState() => _GuardrailPolicyFormState();
}

class _GuardrailPolicyFormState extends State<GuardrailPolicyForm> with Acts {
  PolicyDraft? _draft;

  /// What was answered when the page was opened.
  Json? _opened;
  bool _tried = false;

  /// On whichever question still has to be answered.
  final _needed = GlobalKey();

  bool get _changed => _draft != null && !mapEquals(_draft!.said, _opened);

  String _t(String key, [Json? args]) => Strings.of(context)('legal.guardrail.$key', args);

  /// The lists are asked for again when the page is pulled down. What was answered stays.
  Future<PolicyDraft> _read() async {
    final asks = widget.desk.guardrails;
    final (words, (form, policy)) = await bothOf(
      asks.words(),
      bothOf(asks.form(), switch (widget.id) {
        final id? => asks.policy(id),
        null => Future.value(const <String, dynamic>{}),
      }),
    );
    final draft = PolicyDraft(
      words,
      mapOf(form['data']),
      policy: mapOrNull(policy['data']),
      said: _draft?.said,
    );

    if (mounted) {
      setState(() {
        _draft = draft;
        _opened ??= draft.said;
      });
    }

    return draft;
  }

  void _answer(String name, Object? answer) =>
      setState(() => _draft = _draft!.answered(name, answer));

  /// Typing redraws nothing, except once: when there is something to lose.
  void _type(String name, Object? words) {
    final before = _changed;
    _draft = _draft!.answered(name, words);
    if (_changed != before) setState(() {});
  }

  Future<void> _propose() async {
    final draft = _draft!;
    setState(() => _tried = true);

    if (draft.missing != null) {
      if (_needed.currentContext case final field?) {
        await Scrollable.ensureVisible(field, alignment: 0.1);
      }
      return;
    }

    final asks = widget.desk.guardrails;
    Json saved = const {};
    final done = await act(
      () async => saved = await switch (widget.id) {
        final id? => asks.revise(id, draft.proposal),
        null => asks.write(draft.proposal),
      },
    );
    if (!done || !mounted) return;

    sayDone(context, _t('proposed'));
    Navigator.of(context).pop(idOf(mapOf(saved['data'])['id']));
  }

  @override
  Widget build(BuildContext context) => AsksBeforeLeaving(
    changed: _changed,
    child: Scaffold(
      appBar: HeadBar(title: ScreenTitle(_t(widget.id == null ? 'write' : 'change'))),
      bottomNavigationBar: switch (_draft) {
        final draft? => _foot(context, draft),
        null => null,
      },
      body: SectionedPage(
        child: AsyncSection<PolicyDraft?>(
          load: () => unlessGone(_read),
          rows: 8,
          builder: (context, read) => read == null
              ? StateBlock(state: LoadState.empty, title: _t('notHere'), body: _t('notHereBody'))
              : _form(context, _draft!),
        ),
      ),
    ),
  );

  /// Who it goes to, and sending it there.
  Widget _foot(BuildContext context, PolicyDraft draft) => ReachBar(
    child: Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 8,
      children: [
        if (refusals.isNotEmpty)
          RefusalNote(refusals)
        else
          ProseText(
            _t(draft.posture == 'block' ? 'thenOwner' : 'thenSomebody'),
            style: Theme.of(context).textTheme.bodySmall,
          ),
        FilledButton(
          style: FilledButton.styleFrom(minimumSize: const Size(0, 48)),
          onPressed: busy ? null : _propose,
          child: Text(_t('propose'), textAlign: TextAlign.center),
        ),
      ],
    ),
  );

  Widget _form(BuildContext context, PolicyDraft draft) {
    final strings = Strings.of(context);
    final words = draft.words;
    final policy = draft.policy;
    final says =
        mapOrNull(policy?['in_force']) ??
        mapOrNull(policy?['proposed']) ??
        rowsOf(policy?['versions']).firstOrNull;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (says == null)
          ProseText(_t('writeBody'), style: Theme.of(context).textTheme.bodyMedium)
        else
          RecordHead(title: policyTitle(strings, says), lines: [_t('writeBody')]),
        if (draft.isNew)
          SectionCard(
            title: _t('about'),
            child: _fields([
              _pick(draft, 'whose', _t('whose'), _whose(strings, draft.form)),
              _pick(
                draft,
                'operation',
                _t('operation'),
                words.operations(strings),
                any: _t('everyOperation'),
              ),
            ]),
          )
        else
          PolicyAbout(words, draft.about),
        SectionCard(title: _t('whatItDoes'), child: _does(context, draft)),
        FoldedParts([
          if (draft.isNew) (title: _t('narrower'), said: null, children: _narrower(draft)),
          (title: _t('situations'), said: null, children: _situations(context, draft)),
        ]),
        SectionCard(
          title: _t('namedAndWhy'),
          child: _fields([
            for (final ask in [
              ...inBoth(strings, 'title', _t('says.title')),
              FormAsk.words('rationale', _t('says.rationale'), hint: _t('rationaleHint'), lines: 3),
            ])
              ask.field(draft.said[ask.name], (words) => _type(ask.name, words)),
          ]),
        ),
        if (draft.missing == null)
          TryPolicy(
            words,
            about: draft.tried,
            note: _t('tryTyped'),
            ask: (days) => widget.desk.guardrails.tryWords({
              ...draft.proposal,
              'days': days,
              'policy_id': ?widget.id,
            }),
          ),
      ],
    );
  }

  Widget _fields(List<Widget> fields) => Padding(
    padding: const EdgeInsets.only(top: 12),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: fields,
    ),
  );

  /// One of several things. [any] is what it says while none of them was chosen, and choosing it
  /// again takes the answer back.
  Widget _pick(
    PolicyDraft draft,
    String name,
    String label,
    List<Choice> choices, {
    String? any,
    String? hint,
  }) {
    final offered = [if (any != null) ('', any, null), ...choices];
    final needed = draft.missing == name;

    return KeyedSubtree(
      key: needed ? _needed : null,
      child: pickAsk(name, label, choices: offered, hint: hint, required: true).field(
        offered.where((one) => one.$1 == '${draft.said[name] ?? ''}').firstOrNull,
        (chosen) => _answer(name, switch (chosen) {
          (final String key, _, _) when key.isNotEmpty => key,
          _ => null,
        }),
        error: _tried && needed ? Strings.of(context)('legal.frame.needed') : null,
      ),
    );
  }

  List<Choice> _whose(Strings strings, Json form) => [
    if (form['group'] == true)
      ('global', _draft!.words.word(strings, 'scope_kind', 'global'), null),
    for (final (kind, choice, things) in [
      ('legal_entity', 'entityChoice', form['entities']),
      ('company', 'companyChoice', form['companies']),
    ])
      for (final thing in rowsOf(things))
        ('$kind:${thing['id']}', _t(choice, {'name': named(nameOf(strings, thing))}), null),
  ];

  /// What it does, and what follows from that: the rule a refusal rests on, when it speaks, and who
  /// is asked next.
  Widget _does(BuildContext context, PolicyDraft draft) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    final leftOut = [
      for (final why in draft.rulesLeftOut) ?inLanguage(strings, why['en'], why['ar']),
    ];

    return _fields([
      RadioGroup<String>(
        groupValue: draft.posture,
        onChanged: (posture) => _answer('posture', posture),
        child: Column(
          children: [
            for (final posture in postures.keys)
              if (draft.needs(posture) case final needed)
                RadioListTile<String>(
                  value: posture,
                  enabled: needed == null,
                  contentPadding: EdgeInsets.zero,
                  title: Text(
                    draft.words.word(strings, 'posture', posture),
                    style: needed == null ? theme.bodyLarge : null,
                  ),
                  // Why it cannot be chosen yet stands where what it does would.
                  subtitle: ProseText(
                    needed == null ? _t('doesWhat.$posture') : _t('needs.$needed'),
                    style: theme.bodySmall,
                  ),
                ),
          ],
        ),
      ),
      if (draft.isNew && draft.posture == 'block')
        _pick(
          draft,
          'legal_rule_version_id',
          _t('ruleItRestsOn'),
          _rules(strings, draft),
          hint: leftOut.isEmpty ? null : _t('rulesLeftOut', {'why': leftOut.join(' ')}),
        ),
      if (draft.mayLookAtNothing)
        _pick(
          draft,
          'trigger',
          _t('whenItSpeaks'),
          draft.words.choices(strings, 'trigger', const ['on_finding', 'every_time']),
        ),
      if (stops(draft.posture))
        _pick(draft, 'escalate_after_hours', _t('says.escalates'), [
          for (final hours in draft.lengths)
            ('$hours', strings.plural('legal.guardrail.afterHours', hours), null),
        ], any: _t('never')),
    ]);
  }

  List<Choice> _rules(Strings strings, PolicyDraft draft) => [
    for (final rule in draft.rules)
      (
        '${rule['id']}',
        _t('ruleChoice', {
          'title': named(inLanguage(strings, rule['title'], rule['title_ar'])),
          'label': named(rule['label']),
        }),
        null,
      ),
  ];

  /// What makes it speak less often. What has to have been found is not asked where it speaks
  /// every time.
  List<Widget> _narrower(PolicyDraft draft) {
    final strings = Strings.of(context);
    final activities = rowsOf(draft.form['activities']);

    return [
      _fields([
        if (draft.said['trigger'] != 'every_time') ...[
          _pick(
            draft,
            'violation_type',
            _t('breachKind'),
            draft.words.choices(strings, 'violation_type'),
            any: _t('anyKind'),
          ),
          _pick(
            draft,
            'severity',
            _t('breachSeverity'),
            draft.words.choices(strings, 'severity_threshold'),
            any: _t('anySeverity'),
          ),
          if (draft.posture != 'block')
            _pick(
              draft,
              'legal_rule_version_id',
              _t('rule'),
              _rules(strings, draft),
              any: _t('anyRule'),
            ),
        ],
        _pick(draft, 'jurisdiction_id', _t('place'), [
          for (final place in rowsOf(draft.form['places']))
            ('${place['id']}', nameOf(strings, place) ?? '', null),
        ], any: _t('anyPlace')),
        if (activities.isNotEmpty)
          _pick(draft, 'activity_code', _t('activity'), [
            for (final activity in activities)
              if ('${activity['label'] ?? ''}' case final label)
                ('${activity['code']}', label.isEmpty ? '${activity['code']}' : label, null),
          ], any: _t('anyActivity')),
      ]),
    ];
  }

  List<Widget> _situations(BuildContext context, PolicyDraft draft) {
    final strings = Strings.of(context);

    return [
      ProseText(_t('situationsBody'), style: Theme.of(context).textTheme.bodySmall),
      _fields([
        for (final MapEntry(key: column, value: situation) in situations.entries)
          _pick(
            draft,
            column,
            draft.words.word(strings, 'situation', situation),
            draft.words.choices(strings, 'behaviour', draft.behaviours(situation)),
          ),
      ]),
    ];
  }
}
