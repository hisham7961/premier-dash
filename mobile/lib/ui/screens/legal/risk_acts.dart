/// What a person does about a risk from a sheet: confirms it, gives somebody the work, works out its
/// penalty from a rule, and asks for it to be closed or answers whoever asked.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/repositories.dart';
import '../../../data/risks_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance_forms.dart' show figureTyped;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'form_asks.dart';
import 'paper_pieces.dart';
import 'risk_words.dart';

RisksRepository risksOf(Desk desk) => RisksRepository(desk.auth.api, desk.listed);

/// Several lines somebody writes, long enough to be read as they are written.
const _lines = 3;

/// Where a risk that is still open stands. Ending it is a request of its own.
FormSheet handleRiskSheet(Strings strings, Desk desk, Json risk) => FormSheet(
  title: strings('legal.risk.handling'),
  about: riskTitle(strings, risk),
  action: strings('app.save'),
  held: {'remediation_state': risk['remediation_state']},
  asks: (_) => [
    FormAsk.choice(
      'remediation_state',
      strings('legal.risk.handling'),
      worded([
        risk['remediation_state'],
        for (final state in listOf(risk['may_move_to']))
          if (!waysToClose.contains(state)) state,
      ], (one) => strings('legal.risk.remediation.$one')),
      required: true,
    ),
  ],
  send: (answers) async {
    if (answers['remediation_state'] != risk['remediation_state']) {
      await risksOf(desk).move(idOf(risk['id']), '${answers['remediation_state']}');
    }

    return true;
  },
);

// ─── Who confirms it ───

/// Saying that it is so, or that an authority has decided it. [standing] is `established` or
/// `determined`.
FormSheet confirmRiskSheet(Strings strings, Desk desk, Json risk, String standing) => FormSheet(
  title: strings('legal.risk.confirm.$standing'),
  about: riskTitle(strings, risk),
  body: strings('legal.risk.confirm.${standing}Intro'),
  action: strings('legal.risk.confirm.$standing'),
  asks: (_) => [
    if (standing == 'determined')
      FormAsk.words(
        'determining_document',
        strings('legal.risk.confirm.document'),
        hint: strings('legal.risk.confirm.documentHint'),
        required: true,
      )
    else if (ruleIsOpen(risk))
      FormAsk.words(
        'determining_document',
        strings('legal.risk.confirm.document'),
        hint: strings('legal.risk.confirm.documentInstead'),
      ),
  ],
  send: (answers) async {
    await risksOf(desk).confirm(idOf(risk['id']), {
      'determination': standing,
      ...saidOf(answers, const ['determining_document']),
    });

    return true;
  },
);

// ─── The work ───

FormSheet giveTaskSheet(Strings strings, Desk desk, Json risk, List<Json> people) => FormSheet(
  title: strings('legal.risk.work.add'),
  about: riskTitle(strings, risk),
  action: strings('legal.risk.work.give'),
  asks: (_) => [
    FormAsk.words('title', strings('legal.risk.work.what'), required: true),
    FormAsk.choice(
      'responsible_user_id',
      strings('legal.risk.work.who'),
      peopleChoices(people),
      required: true,
    ),
    FormAsk.day('target_on', strings('legal.risk.work.by')),
    FormAsk.words('detail', strings('legal.risk.work.detail'), lines: _lines),
  ],
  send: (answers) async {
    await risksOf(desk).giveTask(idOf(risk['id']), {
      ...saidOf(answers, const ['title', 'target_on', 'detail']),
      ...numbersOf(answers, const ['responsible_user_id']),
    });

    return true;
  },
);

FormSheet moveTaskSheet(Strings strings, Desk desk, Json risk, Json task) => FormSheet(
  title: strings('legal.risk.work.change'),
  about: task['title'] == null ? null : named(task['title']),
  action: strings('app.save'),
  held: {
    'state': task['state'],
    'percent': '${task['percent'] ?? ''}',
    'reason': task['blocked_reason'],
  },
  asks: (answers) => [
    FormAsk.choice(
      'state',
      strings('legal.risk.work.state'),
      worded(const [
        'open',
        'in_progress',
        'blocked',
        'done',
        'cancelled',
      ], (one) => strings('legal.risk.actionState.$one')),
      required: true,
    ),
    if (answers['state'] == 'in_progress')
      FormAsk.words('percent', strings('legal.risk.work.percent'), number: true),
    if (answers['state'] == 'blocked')
      FormAsk.words('reason', strings('legal.risk.work.reason'), required: true, lines: _lines),
  ],
  send: (answers) async {
    final state = answers['state'];

    await risksOf(desk).moveTask(idOf(risk['id']), idOf(task['id']), {
      'state': state,
      if (state == 'in_progress' && figureTyped(answers['percent']).isNotEmpty)
        'percent': figureTyped(answers['percent']),
      if (state == 'blocked') ...saidOf(answers, const ['reason']),
    });

    return true;
  },
);

// ─── Closing it ───

/// What must be on file before it can be closed and is not, by name.
List<String> stillMissing(Strings strings, Json risk) {
  final kinds = {for (final item in rowsOf(risk['evidence'])) '${item['kind']}'};

  return [
    for (final kind in listOf(risk['required_closure_documents']))
      if (!kinds.contains('$kind')) strings('legal.risk.evidenceKind.$kind'),
  ];
}

/// Where the closing of a risk stands, in one sentence.
String closingSentence(Strings strings, Json risk) {
  final formats = Formats(strings.locale.languageCode);
  final closure = mapOf(risk['closure']);
  String on(String key) => isolated(formats.dateTime('${closure[key] ?? ''}'));

  return switch (closure['state']) {
    'closed' => strings('legal.risk.closingWords.closed', {
      'as': strings('legal.risk.remediation.${risk['remediation_state']}'),
      'date': isolated(formats.date('${risk['closed_at'] ?? ''}')),
    }),
    'waiting' => strings('legal.risk.closingWords.waiting', {
      'by': closure['asked_by'] == null
          ? strings('legal.risk.closingWords.somebody')
          : named(closure['asked_by']),
      'date': on('asked_at'),
      'as': closure['close_as'] == null
          ? ''
          : strings('legal.risk.remediation.${closure['close_as']}'),
    }),
    'approved' => strings('legal.risk.closingWords.approved', {
      'by': named(closure['decided_by']),
      'date': on('decided_at'),
      'until': closure['expires_at'] == null ? '' : on('expires_at'),
    }),
    'refused' => strings('legal.risk.closingWords.refused', {
      'by': named(closure['decided_by']),
      'date': on('decided_at'),
    }),
    'lapsed' => strings('legal.risk.closingWords.lapsed'),
    _ => strings('legal.risk.closingWords.notAsked'),
  };
}

/// What this reader can do about the closing of a risk now.
///
/// What a second person agrees to is the evidence as it stood, so an answer the evidence has moved
/// away from closes nothing and has to be asked for again. Whoever lowered a confirmed breach from
/// critical neither asks for its closing nor closes it.
({bool ask, bool answer, bool close}) closingSteps(Desk desk, Json risk) {
  final closure = mapOf(risk['closure']);
  final (state, moved) = (closure['state'], closure['moved'] != null);
  final mayEnd = desk.mayOblige && closure['you_lowered_it'] != true;

  return (
    ask:
        mayEnd &&
        state != 'closed' &&
        (moved || const {'not_asked', 'refused', 'lapsed'}.contains(state)),
    answer: closure['may_decide'] == true && state == 'waiting' && !moved,
    close: mayEnd && state == 'approved' && !moved,
  );
}

FormSheet askToCloseSheet(Strings strings, Desk desk, Json risk) => FormSheet(
  title: strings('legal.risk.closingWords.ask'),
  about: riskTitle(strings, risk),
  body: strings('legal.risk.closingWords.askIntro'),
  action: strings('legal.risk.closingWords.send'),
  asks: (_) => [
    FormAsk.choice(
      'close_as',
      strings('legal.risk.closingWords.as'),
      worded([
        for (final state in listOf(risk['may_move_to']))
          if (waysToClose.contains(state)) state,
      ], (one) => strings('legal.risk.remediation.$one')),
      required: true,
    ),
    FormAsk.words('note', strings('legal.risk.closingWords.why'), required: true, lines: _lines),
  ],
  send: (answers) async {
    await risksOf(desk).askToClose(idOf(risk['id']), saidOf(answers, const ['close_as', 'note']));

    return true;
  },
);

/// Agreeing to what somebody asked, or not. What they gave as the reason is shown first, because
/// the answer is recorded against it.
FormSheet answerClosingSheet(Strings strings, Desk desk, Json risk, {required bool agree}) {
  final closure = mapOf(risk['closure']);
  final gate = LegalRepository(desk.auth.api);
  final (id, seen) = (idOf(closure['approval_id']), '${closure['payload_digest']}');

  return FormSheet(
    title: strings('legal.risk.closingWords.${agree ? 'agree' : 'refuse'}'),
    about: riskTitle(strings, risk),
    body: closingSentence(strings, risk),
    action: strings('legal.risk.closingWords.${agree ? 'agree' : 'refuse'}'),
    head: [
      if (closure['note'] case final note?)
        QuoteText('$note')
      else if (closure['note_withheld'] == true)
        ProseText(strings('legal.risk.closingWords.noteWithheld')),
    ],
    asks: (_) => [
      if (!agree)
        FormAsk.words(
          'note',
          strings('legal.risk.closingWords.whyNot'),
          required: true,
          lines: _lines,
        ),
    ],
    send: (answers) async {
      agree
          ? await gate.approveRequest(id, seenDigest: seen)
          : await gate.rejectRequest(id, seenDigest: seen, note: '${answers['note']}'.trim());

      return true;
    },
  );
}

// ─── What a rule would charge ───

/// What an approved rule would charge for a risk, worked out from the facts somebody gives.
///
/// The rules offered are the ones that governed on the day it was due, so the day is asked first and
/// another day asks for the rules again.
class EstimateSheet extends StatefulWidget {
  const EstimateSheet({super.key, required this.desk, required this.risk, required this.currency});

  final Desk desk;
  final Json risk;

  /// What the amount it is charged on is taken to be in until somebody says otherwise.
  final String currency;

  @override
  State<EstimateSheet> createState() => _EstimateSheetState();
}

class _EstimateSheetState extends State<EstimateSheet> with Acts {
  late final RisksRepository _risks = risksOf(widget.desk);
  int get _id => idOf(widget.risk['id']);

  final Json _answers = {'late_until': today()};
  Json _offered = const {};

  Future<Json> _rules() async {
    final day = _answers['late_from'] as String?;
    final read = await _risks.penaltyRules(_id, day);
    // Another day may have been chosen while this one was asked about.
    if (mounted && day == _answers['late_from']) setState(() => _offered = read);

    return read;
  }

  Json? get _chosen =>
      rowsOf(_offered['rules'])
          .where((rule) => '${rule['rule_version_id']}' == _answers['legal_rule_version_id'])
          .firstOrNull;

  void _answer(String name, Object? value) => setState(() {
    _answers[name] = value;
    // Another day may fall under another version of the rules.
    if (name == 'late_from') {
      _answers['legal_rule_version_id'] = null;
      _offered = const {};
    }
  });

  Future<void> _work(Json needs) async {
    final done = await act(
      () => _risks.estimate(_id, {
        'legal_rule_version_id': idOf(_chosen!['rule_version_id']),
        ...saidOf(_answers, const ['late_from']),
        if (needs['dates'] == true) ...saidOf(_answers, const ['late_until']),
        if (needs['times'] == true && figureTyped(_answers['times']).isNotEmpty)
          'times': figureTyped(_answers['times']),
        if (needs['base'] == true) ...amountOf(_answers, 'base_amount', 'base_currency'),
      }),
    );
    if (done && mounted) Navigator.of(context).pop(true);
  }

  /// What the choice of a day and a rule comes to, before anything is worked out.
  List<String> _notes(Strings strings, Json? chosen) {
    final formats = formatsOf(context);
    final waiting = [
      for (final one in rowsOf(chosen?['waiting_for']))
        ?inLanguage(strings, one['label'], one['label_ar']),
    ];

    return [
      ?termsInWords(strings, mapOrNull(chosen?['terms'])),
      if (waiting.isNotEmpty)
        strings('legal.risk.estimate.unsettled', {'inputs': formats.list(waiting)}),
      if (_offered['governed_on'] case final day?)
        strings('legal.risk.estimate.governedBy.${_offered['governed_by']}', {
          'date': isolated(formats.date('$day')),
        }),
      if (listOf(_offered['contested']).isNotEmpty) strings('legal.risk.estimate.contested'),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final chosen = _chosen;
    final needs = mapOf(chosen?['needs']);
    final terms = mapOf(chosen?['terms']);
    final base = inLanguage(strings, terms['charged_on_label'], terms['charged_on_label_ar']);
    final rules = [
      for (final rule in rowsOf(_offered['rules']))
        if (rule['applies'] != 'no')
          (
            '${rule['rule_version_id']}',
            titleOf(strings, rule) ?? '${rule['rule_version_id']}',
            null,
          ),
    ];

    final asks = [
      if (needs['dates'] == true)
        FormAsk.day('late_until', strings('legal.risk.estimate.until'), required: true),
      if (needs['times'] == true)
        FormAsk.words('times', strings('legal.risk.estimate.times'), number: true),
      if (needs['base'] == true)
        amountAsk(
          strings,
          'base_amount',
          base == null
              ? strings('legal.risk.estimate.base')
              : strings('legal.risk.estimate.baseOf', {'base': base}),
          currency: widget.currency,
        ),
    ];

    return ActSheet(
      title: strings('legal.risk.estimate.title'),
      about: riskTitle(strings, widget.risk),
      body: strings('legal.risk.estimate.intro'),
      action: strings('legal.risk.estimate.action'),
      busy: busy,
      refusals: refusals,
      onDone: chosen == null ? null : () => _work(needs),
      children: [
        FormAsk.day(
          'late_from',
          strings('legal.risk.estimate.dueOn'),
          hint: strings('legal.risk.estimate.dueOnHint'),
        ).field(_answers['late_from'], (day) => _answer('late_from', day)),
        AsyncSection<Json>(
          key: ValueKey(_answers['late_from']),
          load: _rules,
          rows: 1,
          builder: (context, read) => rules.isEmpty
              ? ProseText(
                  strings(
                    widget.risk['jurisdiction_id'] == null
                        ? 'legal.risk.estimate.noPlace'
                        : 'legal.risk.estimate.noRules',
                  ),
                )
              : ChoiceField(
                  label: strings('legal.risk.estimate.rule'),
                  value: _answers['legal_rule_version_id'] as String?,
                  choices: rules,
                  required: true,
                  onChanged: (rule) => _answer('legal_rule_version_id', rule),
                ),
        ),
        for (final note in _notes(strings, chosen)) ProseText(note, style: small),
        for (final ask in asks)
          ask.field(_answers[ask.name], (answer) => _answer(ask.name, answer)),
      ],
    );
  }
}
