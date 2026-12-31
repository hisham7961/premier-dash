/// What is on record about a risk: the form that records one, and the one that corrects or completes
/// it while it is open.
///
/// Both ask first for what decides how a risk is dealt with: its title, how bad, how likely, the day the law sets and who is
/// on it. The rest stands behind lines that say what it is set to. The second opens with what the risk says, asks why that is changed and sends only what was. What its
/// reader may not see is not theirs to correct and is left out of it. The rules are the web's
/// (`RiskForm.vue`).
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/legal_products.dart' show plainDecimal;
import '../../../models/papers.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'common_asks.dart' show Asking;
import 'form_asks.dart'
    show amountAsk, amountOf, asPercent, bothAsks, partOfOne, placeChoices, today;
import 'paper_pieces.dart';
import 'risk_acts.dart' show risksOf;
import 'risk_words.dart';

class RiskForm {
  RiskForm(BuildContext context, this.desk, {this.places = const [], required this.people})
    : strings = Strings.of(context),
      asking = Asking(context, desk.auth);

  final Desk desk;

  /// Where it can have happened, for one that is not on record yet.
  final List<Json> places;

  /// Who can be given it: those who may see it.
  final List<Json> people;

  final Strings strings;
  final Asking asking;

  String _word(String key) => strings('legal.risk.form.$key');
  String get _currency => desk.filters.currency ?? '';

  /// Something has gone wrong or may: what, how bad, and who is on it. It answers with the risk.
  AskSheet toRecord() => AskSheet(
    title: strings('legal.risk.record'),
    follows: _word('intro'),
    folds: _folds,
    action: _word('save'),
    held: {'provenance': 'observed', 'detected_on': today(), 'penalty_as': 'one'},
    asks: (answers) => [
      ..._own(_words),
      ..._weight,
      _deadline,
      _responsible,
      FormAsk.choice(
        'provenance',
        _word('source'),
        asking.named(evidenceSources, 'legal.risk.source'),
        required: true,
      ),
      FormAsk.day('detected_on', _word('detectedOn'), required: true),
      // Asked of whoever records it as well, and after what has to be decided.
      ..._other(_words),
      _sure,
      pickAsk(
        'jurisdiction_id',
        strings('legal.risk.place'),
        choices: placeChoices(strings, places),
      ),
      _duty,
      ..._penalty(answers),
      _otherCost,
      _plan,
      _needed,
    ],
    send: (body) => risksOf(desk).record(_sent(body)),
  );

  /// Puts right or completes one that is open. It answers with the words that say so.
  AskSheet toCorrect(Json risk) {
    final readsWords = risk['masked'] != true;
    final readsMoney = risk['exposure_withheld'] != true;
    // An amount an authority set moves by its next decision, which has a form and a paper of its own.
    final isImposed = mapOf(risk['penalty'])['is_imposed'] == true;
    final held = _heldOf(risk);
    List<FormAsk> about(Json answers) => [
      if (readsWords) ..._own(_words).take(1),
      ..._weight,
      _deadline,
      _responsible,
      if (readsWords) ...[..._own(_words).skip(1), ..._other(_words)],
      _sure,
      _duty,
      if (readsMoney && !isImposed) ..._penalty(answers),
      if (readsMoney) _otherCost,
      if (readsWords) _plan,
      _needed,
    ];

    return AskSheet(
      title: strings('legal.risk.correct'),
      about: readsWords ? inLanguage(strings, risk['title'], risk['title_ar']) : null,
      follows: _word(isImposed ? 'correctImposed' : 'correctIntro'),
      folds: _folds,
      action: strings('app.save'),
      held: held,
      asks: (answers) => [
        ...about(answers),
        FormAsk.words('reason', _word('why'), hint: _word('whyHint'), lines: 3, required: true),
      ],
      send: (body) async {
        final changed = whatChanged(_sent(body), _sent(sendable(about(held), held)));
        // Nothing is known of a penalty any more, so its amount goes with what it rested on.
        final isUnknown = changed.containsKey('penalty_basis') && changed['penalty_basis'] == null;

        await risksOf(desk).correct(idOf(risk['id']), {
          ...changed,
          if (isUnknown)
            for (final amount in const ['penalty_amount', 'penalty_low', 'penalty_high'])
              amount: null,
        });

        return _word('corrected');
      },
    );
  }

  // ─── What is asked ───

  /// What few people can say at once, or what is seldom put right.
  List<AskFold> get _folds => [
    (
      name: _word('inFull'),
      asks: const {
        'description',
        'description_ar',
        'title',
        'title_ar',
      }.difference({strings.isArabic ? 'title_ar' : 'title'}),
    ),
    (name: _word('origin'), asks: const {'provenance', 'detected_on'}),
    (name: _word('basis'), asks: const {'confidence', 'jurisdiction_id', 'legal_obligation_id'}),
    (
      name: _word('cost'),
      asks: const {
        'penalty_basis',
        'penalty_as',
        'penalty_low',
        'penalty_high',
        'penalty_amount',
        'financial_impact',
      },
    ),
    (name: _word('closing'), asks: const {'remediation_plan', 'required_closure_documents'}),
  ];

  /// The questions about its words in the language of the reader, and those in the other.
  List<FormAsk> _own(List<FormAsk> words) => [
    for (final ask in words)
      if (ask.name.endsWith('_ar') == strings.isArabic) ask,
  ];

  List<FormAsk> _other(List<FormAsk> words) => [
    for (final ask in words)
      if (ask.name.endsWith('_ar') != strings.isArabic) ask,
  ];

  List<FormAsk> get _words => [
    ...bothAsks(strings, 'title', _word('title'), required: true),
    ...bothAsks(strings, 'description', _word('description'), required: true, lines: 3),
  ];

  List<FormAsk> get _weight => [
    FormAsk.choice(
      'severity',
      _word('severity'),
      asking.named(severities, 'legal.risk.severity'),
      required: true,
    ),
    FormAsk.choice(
      'likelihood',
      _word('likelihood'),
      asking.named(likelihoods, 'legal.risk.likelihood'),
      required: true,
    ),
  ];

  FormAsk get _deadline => FormAsk.day(
    'statutory_deadline',
    strings('legal.risk.deadline'),
    hint: _word('deadlineHint'),
  );

  FormAsk get _responsible =>
      pickAsk('responsible_user_id', _word('responsible'), choices: peopleChoices(people));

  FormAsk get _sure => FormAsk.words(
    'confidence',
    strings('legal.risk.confidenceLabel'),
    hint: _word('confidenceHint'),
    number: true,
  );

  FormAsk get _duty => asking.duty(desk.entityId, label: _word('duty'), hint: _word('dutyHint'));

  /// What the penalty may come to, as one amount or between two. What an authority set is recorded on
  /// the page of the risk, with its paper.
  List<FormAsk> _penalty(Json answers) {
    final isAssumed = answers['penalty_basis'] == 'assumed';
    final isBetween = isAssumed && answers['penalty_as'] == 'between';

    return [
      FormAsk.choice(
        'penalty_basis',
        _word('amountKnown'),
        asking.named(const ['confirmed', 'assumed'], 'legal.risk.penaltyBasis'),
        hint: _word('amountHint'),
      ),
      if (isAssumed)
        FormAsk.choice(
          'penalty_as',
          _word('amountAs'),
          asking.named(const ['one', 'between'], 'legal.risk.form.amountIs'),
          required: true,
        ),
      if (isBetween) ...[
        amountAsk(strings, 'penalty_low', _word('lowest'), currency: _currency, required: true),
        FormAsk.words(
          'penalty_high',
          _word('highest'),
          hint: _word('highestHint'),
          number: true,
          required: true,
        ),
      ] else if (answers['penalty_basis'] != null)
        amountAsk(
          strings,
          'penalty_amount',
          strings('legal.risk.penalty'),
          currency: _currency,
          required: true,
        ),
    ];
  }

  FormAsk get _otherCost => amountAsk(
    strings,
    'financial_impact',
    strings('legal.risk.otherCost'),
    hint: _word('otherCostHint'),
    currency: _currency,
  );

  FormAsk get _plan => FormAsk.words('remediation_plan', _word('plan'), lines: 3);

  FormAsk get _needed => severalAsk(
    'required_closure_documents',
    _word('neededToClose'),
    asking.named(evidenceKinds, 'legal.risk.evidenceKind'),
  );

  // ─── What it opens with, and what travels ───

  /// A risk as the questions about it are answered.
  Json _heldOf(Json risk) {
    // One worked out from a rule is worked out again, and stays unless somebody gives another amount.
    final penalty = switch (mapOf(risk['penalty'])) {
      {'basis': 'confirmed' || 'assumed'} && final known => known,
      _ => const <String, dynamic>{},
    };
    final isBand = penalty['is_band'] == true;
    final other = mapOf(risk['financial_impact']);
    final duty = mapOrNull(risk['obligation']);
    final who = risk['responsible_user_id'];
    Json? money(Object? amount, Object? currency) =>
        amount == null ? null : {'amount': plainDecimal(amount), 'currency': currency};

    return {
      for (final name in const [
        'title',
        'title_ar',
        'description',
        'description_ar',
        'remediation_plan',
        'severity',
        'likelihood',
        'statutory_deadline',
      ])
        name: risk[name],
      'confidence': asPercent(risk['confidence']),
      if (duty != null)
        'legal_obligation_id': (
          '${duty['id']}',
          inLanguage(strings, duty['title'], duty['title_ar']) ?? '${duty['id']}',
          null,
        ),
      if (who != null)
        'responsible_user_id':
            peopleChoices(people).where((one) => one.$1 == '$who').firstOrNull ??
            ('$who', named(risk['responsible']), null),
      'required_closure_documents': asking.named([
        for (final kind in listOf(risk['required_closure_documents'])) '$kind',
      ], 'legal.risk.evidenceKind'),
      'penalty_basis': penalty['basis'],
      'penalty_as': isBand ? 'between' : 'one',
      'penalty_amount': isBand ? null : money(penalty['amount'], penalty['currency']),
      'penalty_low': isBand ? money(penalty['low'], penalty['currency']) : null,
      'penalty_high': isBand ? plainDecimal(penalty['high']) : null,
      'financial_impact': money(other['amount'], other['currency']),
    };
  }

  /// The answers as the server reads them: an amount apart from its currency, how sure somebody is as
  /// a part of one, and a list nobody needs anything of as an empty one.
  static Json _sent(Json body) => {
    for (final MapEntry(key: name, :value) in body.entries)
      if (name != 'penalty_as')
        name: switch (name) {
          'confidence' => partOfOne(value),
          'required_closure_documents' => value ?? const <Object?>[],
          _ => value,
        },
    for (final (amount, currency) in const [
      ('penalty_amount', 'penalty_currency'),
      ('penalty_low', 'penalty_currency'),
      ('financial_impact', 'financial_impact_currency'),
    ])
      ...amountOf(body, amount, currency),
  };
}
