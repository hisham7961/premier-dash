/// What a person does about the life of a company: opens the work of forming or closing it, gives a
/// step to somebody, says how a step ended and what shows it, enters the company as registered, and
/// names the one it took over.
///
/// None of it forms or closes anything. A company exists, and stops existing, when its registrar
/// says so.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import 'act_sheet.dart';
import 'company_forms.dart';
import 'company_words.dart';
import 'decision_acts.dart' show decideFirst;
import 'decision_screen.dart' show decisionTitle;
import 'form_asks.dart' show pickAsk;

final _isDone = answered('outcome', const {'done'});

/// Whether a registration can show that one was obtained: it is for a tax, and in force. Whether a
/// withheld one is in force is not for this reader, so that is left to the server.
bool _isInForce(Json registration) =>
    registration['is_tax'] == true &&
    (registration['masked'] == true || registration['status'] == 'active');

/// A record that a step already names, as its box opens with it. It may be offered no more.
Choice? _named(Object? id, String? name) =>
    id == null ? null : Choice('$id', name ?? '$id', sent: id);

/// The steps of forming a company, and of closing one.
extension StepForms on RecordForms {
  /// Opens the work with the steps this company needs. One left out here is never asked for again.
  Future<Object?> openWork(BuildContext context, Json plan) {
    final strings = Strings.of(context);
    final steps = [
      for (final step in rowsOf(plan['steps']))
        (
          '${step['key']}',
          nameOf(strings, step) ?? '',
          step['may_be_left_out'] == false ? strings('legal.lifecycle.stepStays') : null,
        ),
    ];

    return showSheet<Object>(
      context,
      BoxSheet(
        title: nameOf(strings, plan) ?? '',
        body: strings('legal.lifecycle.open.${plan['kind']}'),
        action: strings('legal.lifecycle.open.action'),
        boxes: [
          Box.day('opened_on', strings('legal.lifecycle.openedOn'), required: true),
          Box.asked(
            pickAsk(
              'steps',
              strings('legal.lifecycle.steps'),
              steps,
              hint: strings('legal.lifecycle.stepsHint'),
              required: true,
              stays: {
                for (final (key, _, stays) in steps)
                  if (stays != null) key,
              },
            ),
          ),
          Box.long('note', strings('legal.shared.note')),
        ],
        held: {
          'opened_on': todayHere(),
          'steps': [for (final (key, _, _) in steps) key],
        },
        send: (said) => desk.record.openCase({...said, 'kind': plan['kind']}),
      ),
    );
  }

  Future<Object?> giveUpWork(BuildContext context, Json work) {
    final strings = Strings.of(context);

    return because(
      context,
      title: strings('legal.lifecycle.giveUp'),
      about: nameOf(strings, work['kind_name']),
      body: strings('legal.lifecycle.giveUpBody'),
      action: strings('legal.lifecycle.giveUp'),
      send: (said) => desk.record.giveUpCase(idOf(work['id']), said),
    );
  }

  /// Who has a step, by when, and where it stands.
  Future<Object?> giveStep(BuildContext context, Json stage) => open(context, (strings, offered) {
    final task = mapOf(stage['task']);

    return BoxSheet(
      title: nameOf(strings, stage) ?? '',
      action: strings('app.save'),
      boxes: [
        Box.choice('owner_id', strings('legal.lifecycle.owner'), choices: people(offered)),
        Box.day('target_on', strings('legal.lifecycle.due')),
        Box.choice(
          'state',
          strings('legal.lifecycle.progress'),
          choices: [
            for (final state in const ['open', 'in_progress', 'blocked'])
              Choice(state, strings('legal.lifecycle.task.$state')),
          ],
        ),
        Box.words(
          'reason',
          strings('legal.shared.why'),
          required: true,
          when: answered('state', const {'blocked'}),
        ),
      ],
      held: {
        'owner_id': _named(task['owner_id'], task['owner'] as String?),
        'target_on': task['due_on'],
        if (task['state'] != 'done') 'state': task['state'],
        'reason': task['blocked_reason'],
      },
      send: (said) => desk.record.assignStep(idOf(stage['id']), said),
    );
  });

  /// How a step ended, and what shows it. What was said of a finished step is only ever corrected,
  /// and a correction says why.
  ///
  /// [requests] are the company's requests to its banks: one that was answered with an account shows
  /// that an account was opened.
  Future<Object?> endStep(BuildContext context, Json stage, List<Json> requests) async {
    final needs = mapOf(stage['needs']);
    final registrations = needs['key'] == 'registration'
        ? rowsOf((await desk.record.registrations())['data'])
        : const <Json>[];
    if (!context.mounted) return null;

    return open(context, (strings, offered) {
      final isSettled = stage['is_settled'] == true;
      final before = [for (final one in rowsOf(stage['waits_for'])) named(nameOf(strings, one))];
      final shown = _shown(strings, stage);
      final (proof, lacks) = _shownBy(strings, needs, offered, registrations, requests, shown);
      final outcomes = [
        if (before.isEmpty && lacks == null) 'done',
        if (stage['may_be_left_out'] == true) 'not_needed',
        'refused',
        if (isSettled) 'open',
      ];

      return BoxSheet(
        title: nameOf(strings, stage) ?? '',
        body: [
          if (needs.isNotEmpty) '${strings('legal.lifecycle.shownBy')}: ${textIn(strings, needs)}.',
          if (before.isNotEmpty)
            '${strings('legal.lifecycle.waitsFor')}: ${formatsOf(context).list(before)}.',
          if (lacks != null) strings('legal.lifecycle.lacks.$lacks'),
        ].join('\n'),
        action: strings('app.save'),
        boxes: [
          Box.choice(
            'outcome',
            strings('legal.lifecycle.outcome'),
            required: true,
            choices: [
              for (final outcome in outcomes)
                Choice(outcome, strings('legal.lifecycle.outcomes.$outcome')),
            ],
          ),
          Box.day(
            'settled_on',
            strings('legal.lifecycle.settledOn'),
            required: true,
            when: (answers) => !answered('outcome', const {'open'})(answers),
          ),
          ...proof,
          paper(strings, required: needs['key'] == 'paper', when: _isDone),
          // Where nothing shows it, the reason is all there is to go by.
          if (!isSettled)
            Box.long(
              'note',
              strings('legal.shared.note'),
              when: (answers) => answers['outcome'] == null || _isDone(answers),
            ),
          Box.long(
            'note',
            strings('legal.shared.why'),
            required: true,
            when: (answers) => isSettled || (answers['outcome'] != null && !_isDone(answers)),
          ),
        ],
        held: isSettled
            ? {
                if (outcomes.contains(stage['outcome'])) 'outcome': stage['outcome'],
                'settled_on': stage['settled_on'],
                ...shown,
              }
            : {'settled_on': todayHere()},
        send: (said) =>
            desk.record.settleStep(idOf(stage['id']), {...said, if (isSettled) 'correction': true}),
      );
    });
  }

  /// What a finished step already cites. A correction that left it out would take it away.
  Json _shown(Strings strings, Json stage) {
    final paper = mapOrNull(stage['evidence']);
    final act = mapOrNull(stage['decision']);
    final registration = mapOrNull(stage['registration']);
    final request = mapOrNull(stage['bank_opening']);

    return {
      'evidence_document_id': _named(paper?['id'], paperName(strings, paper)),
      if (act != null) 'legal_governance_act_id': _named(act['id'], decisionTitle(strings, act)),
      if (registration != null)
        'legal_entity_registration_id': _named(
          registration['id'],
          registrationName(strings, registration),
        ),
      if (request != null)
        'legal_bank_opening_id': _named(request['id'], bankName(strings, request)),
    };
  }

  /// The box that asks for what shows that a step was done, and the word for what is missing where
  /// nothing on record could show it.
  (List<Box>, String?) _shownBy(
    Strings strings,
    Json needs,
    Offered offered,
    List<Json> registrations,
    List<Json> requests,
    Json shown,
  ) {
    (List<Box>, String?) one(String key, String label, String lacks, List<Choice> offers) {
      // What a finished step names can still be kept, though nothing else is offered any more.
      final choices = offers.isEmpty ? [?(shown[key] as Choice?)] : offers;

      return (
        [
          if (choices.isNotEmpty)
            Box.choice(key, label, choices: choices, required: true, when: _isDone),
        ],
        choices.isEmpty ? lacks : null,
      );
    }

    switch (needs['key']) {
      case 'decision' || 'registered_decision':
        final kinds = listOf(needs['decisions']);
        final box = decision(
          strings,
          offered,
          (act) => kinds.isEmpty || kinds.contains(act['kind']),
          key: 'legal_governance_act_id',
          required: true,
          when: _isDone,
        );

        return box.isNotEmpty
            ? (box, null)
            : one(
                'legal_governance_act_id',
                strings('legal.record.decision'),
                'decision',
                const [],
              );

      case 'registration':
        return one(
          'legal_entity_registration_id',
          strings('legal.record.registration.title'),
          'registration',
          [
            for (final row in registrations)
              if (_isInForce(row))
                Choice('${row['id']}', registrationName(strings, row), sent: idOf(row['id'])),
          ],
        );

      case 'open_account':
        return one('legal_bank_opening_id', strings('legal.lifecycle.bankRequest'), 'account', [
          for (final row in requests)
            if (row['status'] == 'opened')
              Choice(
                '${row['id']}',
                bankName(strings, row),
                detail: dayIn(strings, row['decided_on']),
                sent: idOf(row['id']),
              ),
        ]);

      // Which registration a step ends is known to the step and is not asked for.
      case 'ended_registration':
        return (
          const [],
          shown.containsKey('legal_entity_registration_id') ? null : 'registration',
        );

      // A paper has a box of its own.
      default:
        return (const [], null);
    }
  }
}

/// A planned company that has become one, and one company taking the place of another.
extension PassageForms on RecordForms {
  /// The planned company is on a register now. [proof] is the registrar's word on the decision to
  /// form it.
  Future<Object?> promote(BuildContext context, Json? proof) => open(context, (strings, offered) {
    final company = desk.company;
    final forms = [for (final form in offered.formsOfCompany) ?nameOf(strings, form)];
    String label(String key) => strings('legal.record.particulars.$key');

    return BoxSheet(
      title: strings('legal.lifecycle.promote.title'),
      body: strings('legal.lifecycle.promote.body'),
      action: strings('legal.lifecycle.promote.action'),
      boxes: [
        Box.words('registration_number', label('registration_number'), required: true),
        Box.day('formation_date', label('formation_date'), required: true),
        // The number a tax authority gave it is written by whoever manages tax registrations.
        if (desk.keepsTaxes)
          Box.words('tax_identification_number', label('tax_identification_number')),
        Box.words(
          'entity_form',
          label('entity_form'),
          hint: forms.isEmpty ? null : strings('legal.place.form.suggested'),
          offers: [for (final name in forms) (name, name)],
        ),
        if (mapOf(company['jurisdiction'])['id'] == null)
          Box.choice(
            'jurisdiction_id',
            label('within'),
            choices: placeChoices(strings, [
              for (final place in offered.places)
                if (place['country_code'] == company['country_code']) place,
            ]),
          ),
        source(strings),
      ],
      held: {'formation_date': proof?['registered_on'], 'entity_form': company['entity_form']},
      send: desk.record.promote,
    );
  });

  /// Whose business passed to whom, by a decision to reorganise. [ways] are those the server knows.
  Future<Object?> succeed(BuildContext context, List<Json> ways) async {
    final strings = Strings.of(context);
    final decided = decision(
      strings,
      await ready(),
      (act) => act['kind'] == 'reorganisation',
      required: true,
    );
    if (!context.mounted) return null;

    if (decided.isEmpty) {
      return decideFirst(
        context,
        this,
        title: strings('legal.succession.add'),
        why: strings('legal.succession.decideFirst'),
        kind: 'reorganisation',
      );
    }

    const sides = ['predecessor_id', 'successor_id'];

    return showSheet<Object>(
      context,
      BoxSheet(
        title: strings('legal.succession.add'),
        body: strings('legal.succession.addBody'),
        action: strings('app.save'),
        boxes: [
          Box.choice(
            'side',
            strings('legal.succession.side'),
            required: true,
            choices: [
              for (final side in sides) Choice(side, strings('legal.succession.sides.$side')),
            ],
          ),
          for (final side in sides)
            Box.choice(
              side,
              strings('legal.succession.other'),
              required: true,
              when: answered('side', {side}),
              choices: [
                for (final company in desk.companies)
                  if (company['id'] != desk.company['id']) recordChoice(strings, company),
              ],
            ),
          Box.choice(
            'structure',
            strings('legal.succession.structure'),
            required: true,
            choices: namedChoices(strings, ways),
          ),
          Box.day('effective_on', strings('legal.record.trueFrom'), required: true),
          ...decided,
        ],
        send: (said) => desk.record.succeed({...said}..remove('side')),
      ),
    );
  }

  Future<Object?> takeBackSuccession(BuildContext context, Json row, {required String about}) =>
      neverTrue(
        context,
        (said) => desk.record.takeBackSuccession(idOf(row['id']), said),
        about: about,
      );
}
