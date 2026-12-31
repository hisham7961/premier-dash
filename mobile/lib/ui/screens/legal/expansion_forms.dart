/// What a person writes for a comparison of places: the question a study asks, and what was found
/// out about one place on one subject.
library;

import '../../../core/api_client.dart';
import '../../../data/planning_repository.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance_forms.dart' show figureTyped;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'common_asks.dart' show Asking;
import 'expansion_next.dart' show TextOnFile;
import 'expansion_words.dart';
import 'form_asks.dart';
import 'searched_list.dart' show bothOf;

const studyNeeds = ['residence_needed', 'premises_needed', 'warehousing_needed'];

/// The activities on file, and the [study]'s own: one that was typed is on no list.
List<Choice> _activities(Strings strings, Json offered, [Json? study]) => [
  for (final MapEntry(key: code, value: name) in {
    for (final one in rowsOf(mapOf(study?['named'])['activities']))
      '${one['code']}': wordsOf(strings, one, 'name'),
    for (final one in rowsOf(offered['activities']))
      '${one['value']}': wordsOf(strings, one, 'label'),
  }.entries)
    (code, named(name ?? code), null),
];

// ─── The question ───

typedef StudyChoices = ({Json offered, List<Json> companies});

Future<StudyChoices> studyChoices(ApiClient api) async {
  final (offered, entities) = await bothOf(
    ExpansionRepository(api).choices(),
    LegalRepository(api).entities(),
  );

  return (offered: offered, companies: rowsOf(entities['data']));
}

/// The one of them that is no company on file.
const _notFormed = 'none';

/// The places, the activities, the owners and the size a study compares for. [study] is the one whose
/// question is being changed, and without it a new one is written.
FormSheet studySheet(
  Strings strings,
  ApiClient api,
  StudyChoices choices, {
  required String? currency,
  Json? study,
}) {
  final (:offered, :companies) = choices;
  final profile = mapOf(study?['profile']);
  final band = mapOf(profile['turnover_band']);
  final countries = countriesOffered(strings, offered);
  return FormSheet(
    title: strings(study == null ? 'legal.expansion.start' : 'legal.expansion.form.change'),
    body: strings(study == null ? 'legal.expansion.form.intro' : 'legal.expansion.form.changeNote'),
    action: strings(
      study == null ? 'legal.expansion.form.save' : 'legal.expansion.form.saveVersion',
    ),
    held: {
      'legal_entity_id': _notFormed,
      'reporting_currency': study?['reporting_currency'] ?? currency,
      if (study != null) ...{
        'title': study['title'],
        'title_ar': study['title_ar'],
        'jurisdiction_ids': picked(study['jurisdiction_ids']),
        for (final key in const [
          'activities',
          'owner_nationalities',
          'target_markets',
          'intended_ownership_percent',
          'headcount',
        ])
          key: profile[key],
        'turnover_low': band['low'],
        'turnover_high': band['high'],
        'needs': [
          for (final need in studyNeeds)
            if (profile[need] == true) need,
        ],
      },
    },
    asks: (_) => [
      ...bothAsks(strings, 'title', strings('legal.expansion.form.title'), required: true),
      if (study == null)
        FormAsk.choice(
          'legal_entity_id',
          strings('legal.expansion.about'),
          [
            (_notFormed, strings('legal.expansion.notFormed'), null),
            for (final one in companies)
              ('${one['id']}', isolated(legalEntityName(strings, one)), null),
          ],
          hint: strings('legal.expansion.form.aboutHint'),
          required: true,
        ),
      pickAsk(
        'jurisdiction_ids',
        strings('legal.expansion.form.places'),
        placesOffered(strings, offered),
        hint: strings('legal.expansion.form.placesHint'),
        required: true,
      ),
      pickAsk(
        'activities',
        strings('legal.expansion.form.activities'),
        _activities(strings, offered, study),
        hint: strings('legal.expansion.form.activitiesHint'),
        other: orWritten(strings),
        required: true,
      ),
      pickAsk(
        'owner_nationalities',
        strings('legal.expansion.form.nationalities'),
        countries,
        required: true,
      ),
      FormAsk.words(
        'intended_ownership_percent',
        strings('legal.expansion.form.share'),
        hint: strings('legal.expansion.form.shareHint'),
        number: true,
        required: true,
      ),
      FormAsk.words('headcount', strings('legal.expansion.form.headcount'), number: true),
      pickAsk(
        'target_markets',
        strings('legal.expansion.form.markets'),
        countries,
        hint: strings('legal.expansion.form.marketsHint'),
      ),
      FormAsk.choice(
        'reporting_currency',
        strings('legal.expansion.form.currency'),
        currenciesOffered(offered),
        required: true,
      ),
      FormAsk.words('turnover_low', strings('legal.expansion.form.turnoverLow'), number: true),
      FormAsk.words('turnover_high', strings('legal.expansion.form.turnoverHigh'), number: true),
      pickAsk(
        'needs',
        strings('legal.expansion.form.needs'),
        worded(studyNeeds, (need) => strings('legal.expansion.need.$need')),
      ),
    ],
    send: (answers) {
      final needs = picked(answers['needs']);
      final (low, high) = (
        figureTyped(answers['turnover_low']),
        figureTyped(answers['turnover_high']),
      );
      final headcount = figureTyped(answers['headcount']);

      return ExpansionRepository(api).save({
        ...saidOf(answers, const ['title', 'title_ar', 'reporting_currency']),
        'jurisdiction_ids': [for (final id in picked(answers['jurisdiction_ids'])) int.parse(id)],
        if (study == null)
          'legal_entity_id': int.tryParse('${answers['legal_entity_id']}')
        else ...{
          'revises_id': study['id'],
          'legal_entity_id': study['legal_entity_id'],
        },
        'profile': {
          for (final key in const ['activities', 'owner_nationalities', 'target_markets'])
            key: picked(answers[key]),
          'intended_ownership_percent': figureTyped(answers['intended_ownership_percent']),
          'headcount': headcount.isEmpty ? null : headcount,
          for (final need in studyNeeds) need: needs.contains(need),
          if (low.isNotEmpty || high.isNotEmpty) 'turnover_band': {'low': low, 'high': high},
        },
      });
    },
  );
}

// ─── What was found about a place ───

typedef FindingChoices = ({Json offered, Json subjects});

Future<FindingChoices> findingChoices(ApiClient api) async {
  final expansion = ExpansionRepository(api);
  final (offered, subjects) = await bothOf(expansion.choices(), expansion.subjects());

  return (offered: offered, subjects: subjects);
}

/// What can be answered about each subject that has a yes or a no. An audit is owed by every
/// company or by some, so its two are the other way round.
const _outcomes = {
  'foreign_ownership': ['permitted', 'capped', 'not_permitted', 'unknown'],
  'permitted_activities': ['permitted', 'capped', 'not_permitted', 'unknown'],
  'residence': ['permitted', 'capped', 'not_permitted', 'unknown'],
  'audit_requirements': ['not_permitted', 'permitted', 'unknown'],
};
const _trade = ['import_export', 'domestic_and_international_sales'];

/// How a cost can be known.
const _one = 'one', _range = 'range', _parts = 'parts';

/// Writes down what was found out about a place, or corrects what is on file.
///
/// The day it was read and where are asked for every time: an answer without them looks current for
/// ever, and nobody else can check it. [cell] is the answer being written over, or the empty place
/// where one would stand; [about] is the place a new one was begun from.
FormSheet findingSheet(
  Asking asking,
  ApiClient api,
  FindingChoices choices, {
  required List<Json> places,
  required String currency,
  required bool seesCosts,
  Json? cell,
  Object? about,
}) {
  final strings = asking.strings;
  final (:offered, :subjects) = choices;
  final correcting = cell != null && isFound(cell);
  final countries = countriesOffered(strings, offered);
  final currencies = currenciesOffered(offered);

  String subjectOf(Json answers) => '${cell?['dimension'] ?? answers['subject'] ?? ''}';
  bool isCost(Json answers) => mapOf(subjects[subjectOf(answers)])['shape'] == 'money';
  // The way out is written step by step, whether or not anybody knows what a step costs.
  bool isExit(Json answers) => subjectOf(answers) == 'dissolution';
  bool bySize(Json answers) =>
      subjectOf(answers) == 'audit_requirements' && answers['outcome'] == 'permitted';

  return FormSheet(
    title: strings(correcting ? 'legal.expansion.form.correctTitle' : 'legal.expansion.record'),
    body: cell == null
        ? strings('legal.expansion.form.recordIntro')
        : strings('legal.expansion.form.correctIntro', {
            'subject': wordsOf(strings, cell, 'label') ?? '',
            'place': named(wordsOf(strings, places.single, 'name')),
          }),
    action: strings('app.save'),
    held: {
      'as_of': today(),
      'currency': currency,
      if (about != null) 'place': '$about',
      if (cell != null) ..._onFile(strings, cell, currency),
    },
    // What narrows an answer or proves it further. What is on file of it stands with the rest.
    mayWait: const {'entity_form', 'assumptions', 'legal_source_version_id'},
    // The answers to one subject are not answers to another.
    settle: (name, answers) {
      if (name != 'subject') return;
      for (final own in const ['outcome', 'written', 'items']) {
        answers[own] = null;
      }
    },
    asks: (answers) {
      final subject = subjectOf(answers);
      final outcomes = _outcomes[subject];
      final place = places
          .where((one) => cell != null || '${one['id']}' == '${answers['place']}')
          .firstOrNull;
      // The code is what is kept, because a simulation compares it.
      final forms = [
        for (final form in rowsOf(place?['forms_of_company']))
          ('${form['code']}', wordsOf(strings, form, 'name') ?? '${form['code']}'),
      ];

      return [
        if (cell == null) ...[
          FormAsk.choice(
            'place',
            strings('legal.expansion.form.place'),
            byNumber(strings, places),
            required: true,
          ),
          FormAsk.choice(
            'subject',
            strings('legal.expansion.subject'),
            [
              for (final MapEntry(:key, :value) in subjects.entries)
                if (mapOf(value) case final spec
                    when spec['group'] != 'tax' && (spec['shape'] != 'money' || seesCosts))
                  (key, inLanguage(strings, spec['en'], spec['ar']) ?? key, null),
            ],
            hint: strings('legal.expansion.form.taxesNote'),
            required: true,
          ),
        ],
        if (outcomes != null)
          FormAsk.choice(
            'outcome',
            strings('legal.expansion.finding.$subject.asks'),
            worded(outcomes, (one) => strings('legal.expansion.finding.$subject.$one')),
            required: true,
          ),
        if (outcomes != null && answers['outcome'] == 'capped')
          FormAsk.words(
            'cap_percent',
            strings('legal.expansion.form.limit'),
            number: true,
            required: true,
          ),
        ...bothAsks(
          strings,
          'statement',
          strings('legal.expansion.form.found'),
          required: true,
          lines: 3,
        ),
        if (subject == 'permitted_activities')
          pickAsk(
            'activities',
            strings('legal.expansion.form.lookedUpFor'),
            _activities(strings, offered),
            hint: strings('legal.expansion.form.lookedUpForHint'),
            other: orWritten(strings),
            required: true,
          ),
        if (isExit(answers)) ...[
          for (final (name, label, hint) in const [
            ('days_low', 'legal.expansion.form.takesFrom', 'legal.expansion.form.takesHint'),
            ('days_high', 'legal.expansion.form.takesTo', null),
          ])
            FormAsk.words(
              name,
              strings(label),
              hint: hint == null ? null : strings(hint),
              number: true,
            ),
          _exitSteps(strings, currency),
        ],
        if (isCost(answers)) ...[
          FormAsk.choice(
            'written',
            strings(
              isExit(answers) ? 'legal.expansion.form.wholeCost' : 'legal.expansion.form.cost',
            ),
            worded([
              _one,
              _range,
              if (!isExit(answers)) _parts,
            ], (one) => strings('legal.expansion.form.costAs.$one')),
            hint: isExit(answers) ? strings('legal.expansion.form.wholeCostHint') : null,
          ),
          if (answers['written'] == _one)
            FormAsk.words(
              'amount',
              strings('legal.expansion.form.amount'),
              number: true,
              required: true,
            ),
          if (answers['written'] == _range)
            for (final (name, label) in const [
              ('amount_low', 'legal.expansion.form.from'),
              ('amount_high', 'legal.expansion.form.to'),
            ])
              FormAsk.words(name, strings(label), number: true, required: true),
          if (answers['written'] == _parts) _costParts(strings, currency),
        ],
        if (bySize(answers))
          FormAsk.words(
            'turnover_threshold',
            strings('legal.expansion.form.fromTurnover'),
            number: true,
          ),
        if (bySize(answers) || isCost(answers) && const [_one, _range].contains(answers['written']))
          FormAsk.choice('currency', strings('legal.frame.currency'), currencies, required: true),
        if (bySize(answers))
          FormAsk.words(
            'headcount_threshold',
            strings('legal.expansion.form.fromHeadcount'),
            number: true,
          ),
        if (_trade.contains(subject)) _requirements(strings, countries),
        if (subject == 'risks')
          _whatCouldGoWrong(
            strings,
            place ?? places.first,
            known: cell != null || answers['place'] != null,
          ),
        FormAsk.choice(
          'zone',
          strings('legal.expansion.form.zone'),
          worded(const ['mainland', 'free_zone'], (one) => strings('legal.expansion.zone.$one')),
          hint: strings('legal.expansion.form.zoneHint'),
        ),
        FormAsk.words(
          'entity_form',
          strings('legal.expansion.form.entityForm'),
          hint: forms.isEmpty ? null : strings('legal.place.form.suggested'),
          offers: forms,
        ),
        rowsAsk(
          'assumptions',
          strings('legal.expansion.form.assumptions'),
          add: strings('legal.expansion.form.addAssumption'),
          hint: strings('legal.expansion.form.assumptionsHint'),
          of: (_) =>
              bothAsks(strings, 'said', strings('legal.expansion.form.assumption'), required: true),
          row: (answers) => {'en': answers['said'], 'ar': answers['said_ar']},
          held: (row) => {'said': row['en'], 'said_ar': row['ar']},
          said: (row) => written(inLanguage(strings, row['en'], row['ar']) ?? ''),
        ),
        FormAsk.words(
          'source_locator',
          strings('legal.expansion.form.where'),
          hint: strings('legal.expansion.form.whereHint'),
          required: true,
        ),
        asking.acceptedText('legal_source_version_id', label: strings('legal.expansion.form.text')),
        FormAsk.day('as_of', strings('legal.expansion.form.readOn'), required: true),
        FormAsk.choice(
          'provenance',
          strings('legal.expansion.form.standing'),
          worded(const ['observed', 'asserted'], (one) => strings('legal.expansion.standing.$one')),
          required: true,
        ),
        FormAsk.yes('checked', strings('legal.expansion.form.checked')),
      ];
    },
    send: (answers) async {
      final subject = subjectOf(answers);
      final written = isCost(answers) ? answers['written'] : null;
      final place = cell == null ? int.parse('${answers['place']}') : idOf(places.single['id']);
      Json figures(List<String> names) => {
        for (final name in names)
          if (figureTyped(answers[name]) case final figure when figure.isNotEmpty) name: figure,
      };

      await ExpansionRepository(api).record(place, subject, {
        ...saidOf(answers, const [
          'statement',
          'statement_ar',
          'zone',
          'entity_form',
          'source_locator',
          'as_of',
          'provenance',
        ]),
        if (_outcomes.containsKey(subject)) 'outcome': answers['outcome'],
        if (_outcomes.containsKey(subject) && answers['outcome'] == 'capped')
          ...figures(const ['cap_percent']),
        if (subject == 'permitted_activities') 'activities': picked(answers['activities']),
        if (written == _one) ...figures(const ['amount']),
        if (written == _range) ...figures(const ['amount_low', 'amount_high']),
        if (written == _parts || isExit(answers)) 'items': rowsOf(answers['items']),
        if (isExit(answers)) ...figures(const ['days_low', 'days_high']),
        if (subject == 'risks') 'risks': rowsOf(answers['risks']),
        if (bySize(answers)) ...figures(const ['turnover_threshold', 'headcount_threshold']),
        if (written == _one || written == _range || bySize(answers))
          'currency': answers['currency'],
        if (_trade.contains(subject)) 'requirements': rowsOf(answers['requirements']),
        // An answer is kept whole as it is sent: what is left out here is taken off the file.
        if (rowsOf(answers['assumptions']) case final assumed when assumed.isNotEmpty)
          'assumptions': assumed,
        if (answers['legal_source_version_id'] case (final String id, _, _))
          'legal_source_version_id': int.parse(id),
        'needs_expert_verification': answers['checked'] != true,
      });

      return true;
    },
  );
}

/// What a cost is made of: each part with what it is for, its amount and the day it was read.
FormAsk _costParts(Strings strings, String currency) => rowsAsk(
  'items',
  strings('legal.expansion.form.parts'),
  add: strings('legal.expansion.form.addPart'),
  required: true,
  of: (_) => [
    ...bothAsks(strings, 'label', strings('legal.expansion.form.part'), required: true),
    amountAsk(
      strings,
      'cost',
      strings('legal.expansion.form.amount'),
      currency: currency,
      required: true,
    ),
    FormAsk.day(
      'as_of',
      strings('legal.expansion.form.readOn'),
      hint: strings('legal.expansion.form.partDay'),
    ),
  ],
  row: (answers) {
    final cost = amountOf(answers, 'cost', 'code');

    return {
      ...saidOf(answers, const ['label', 'label_ar', 'as_of']),
      'amount': cost['cost'],
      'currency': cost['code'],
    };
  },
  held: (row) => {
    ...row,
    'cost': {'amount': row['amount'], 'currency': row['currency']},
  },
  said: (row) => written(wordsOf(strings, row, 'label') ?? ''),
  detail: (row) => isolated('${row['amount']} ${row['currency']}'),
);

/// The way out of a place: each step with the days it takes and what it costs, where that is known.
FormAsk _exitSteps(Strings strings, String currency) => rowsAsk(
  'items',
  strings('legal.expansion.steps'),
  add: strings('legal.expansion.form.addStep'),
  hint: strings('legal.expansion.form.stepsHint'),
  of: (_) => [
    ...bothAsks(strings, 'label', strings('legal.expansion.form.step'), required: true),
    FormAsk.words('days', strings('legal.expansion.form.stepDays'), number: true),
    amountAsk(strings, 'cost', strings('legal.expansion.form.stepCost'), currency: currency),
    FormAsk.day(
      'as_of',
      strings('legal.expansion.form.readOn'),
      hint: strings('legal.expansion.form.partDay'),
    ),
  ],
  row: (answers) {
    final cost = amountOf(answers, 'cost', 'code');
    final days = figureTyped(answers['days']);

    return {
      ...saidOf(answers, const ['label', 'label_ar', 'as_of']),
      if (days.isNotEmpty) 'days': days,
      if (cost.isNotEmpty) ...{'amount': cost['cost'], 'currency': cost['code']},
    };
  },
  held: (row) => {
    ...row,
    if (row['days'] != null) 'days': '${row['days']}',
    if (row['amount'] != null) 'cost': {'amount': row['amount'], 'currency': row['currency']},
  },
  said: (row) => written(wordsOf(strings, row, 'label') ?? ''),
  detail: (row) => row['amount'] == null
      ? strings('legal.expansion.noCost')
      : isolated('${row['amount']} ${row['currency']}'),
);

/// What could go wrong at a place. Each says where it was read, and takes an amount from an approved
/// rule or none at all.
FormAsk _whatCouldGoWrong(Strings strings, Json place, {required bool known}) {
  final rules = [
    if (known)
      for (final rule in rowsOf(place['penalty_rules']))
        ('${rule['rule_id']}', named(wordsOf(strings, rule, 'title')), null),
  ];

  return rowsAsk(
    'risks',
    strings('legal.expansion.form.risks'),
    add: strings('legal.expansion.form.addRisk'),
    hint: strings('legal.expansion.form.risksHint'),
    of: (_) => [
      FormAsk.choice('category', strings('legal.expansion.form.riskAbout'), [
        for (final one in rowsOf(place['topics']))
          if (one['topic'] != 'penalties')
            ('${one['topic']}', wordsOf(strings, one, 'label') ?? '', null),
      ], required: true),
      FormAsk.choice(
        'severity',
        strings('legal.expansion.form.riskSeverity'),
        worded(const [
          'critical',
          'high',
          'medium',
          'low',
        ], (one) => strings('legal.risk.severity.$one')),
        required: true,
      ),
      ...bothAsks(strings, 'statement', strings('legal.expansion.form.risk'), required: true),
      FormAsk.words(
        'source_locator',
        strings('legal.expansion.form.where'),
        hint: strings('legal.expansion.form.whereHint'),
        required: true,
      ),
      if (rules.isNotEmpty)
        FormAsk.choice(
          'legal_rule_id',
          strings('legal.expansion.form.riskRule'),
          rules,
          hint: strings('legal.expansion.form.riskRuleHint'),
        ),
    ],
    said: (row) => written(wordsOf(strings, row, 'statement') ?? ''),
    detail: (row) => strings('legal.risk.severity.${row['severity']}'),
  );
}

/// What a company that trades must do, and for which markets.
FormAsk _requirements(Strings strings, List<Choice> countries) => rowsAsk(
  'requirements',
  strings('legal.expansion.form.requirements'),
  add: strings('legal.expansion.form.addRequirement'),
  of: (_) => [
    ...bothAsks(strings, 'statement', strings('legal.expansion.form.requirement'), required: true),
    pickAsk(
      'markets',
      strings('legal.expansion.form.forWhichMarkets'),
      countries,
      hint: strings('legal.expansion.form.forWhichMarketsHint'),
    ),
  ],
  row: (answers) => {
    ...saidOf(answers, const ['statement', 'statement_ar']),
    'markets': picked(answers['markets']),
  },
  said: (row) => written(wordsOf(strings, row, 'statement') ?? ''),
  detail: (row) => switch (picked(row['markets'])) {
    [] => strings('legal.expansion.everyMarket'),
    final markets => strings('legal.expansion.forMarkets', {
      'markets': namesOf(strings, [
        for (final (code, name, _) in countries)
          if (markets.contains(code)) name,
      ]),
    }),
  },
);

/// An amount as it was typed: the column it is kept in pads it with noughts.
String? _typed(Object? amount) {
  final written = '${amount ?? ''}';

  return written.isEmpty
      ? null
      : written.contains('.')
      ? written.replaceFirst(RegExp(r'\.?0+$'), '')
      : written;
}

/// What is on file about a place on a subject, as the answers that would write it again.
Json _onFile(Strings strings, Json cell, String currency) {
  final conditions = mapOf(cell['applicability']);
  final cost = mapOf(mapOf(cell['figure'])['meta']);
  final parts = partsOf(cell);
  final steps = stepsOf(cell);
  final takes = Metric.from(cell['takes']);
  final (shortest, longest) = (takes.low ?? takes.raw, takes.high ?? takes.raw);

  return {
    for (final key in const [
      'outcome',
      'statement',
      'statement_ar',
      'source_locator',
      'provenance',
    ])
      key: cell[key],
    for (final key in const ['activities', 'zone', 'entity_form', 'requirements'])
      key: conditions[key],
    if (rowsOf(cell['assumptions']) case final assumed when assumed.isNotEmpty)
      'assumptions': assumed,
    // It stays with the answer, accepted or not, until somebody chooses another.
    if (mapOrNull(cell['source']) case final text?)
      'legal_source_version_id': (
        '${text['source_version_id']}',
        TextOnFile.called(strings, text),
        null,
      ),
    for (final key in const ['turnover_threshold', 'headcount_threshold'])
      key: _typed(conditions[key]),
    'cap_percent': _typed(cell['cap_percent']),
    'written': parts.isNotEmpty
        ? _parts
        // What the steps come to is worked out, and was not written as one amount.
        : steps.any((step) => Metric.from(step['cost']).isAvailable)
        ? null
        : cost['native_low'] != null
        ? _range
        : cost['native_amount'] != null
        ? _one
        : null,
    'amount': _typed(cost['native_amount']),
    'amount_low': _typed(cost['native_low']),
    'amount_high': _typed(cost['native_high']),
    'currency': cost['native_currency'] ?? currency,
    // As they were quoted, the ones no rate converts included.
    'items': [
      for (final part in parts)
        {
          'label': part['label'],
          'label_ar': part['label_ar'],
          'as_of': part['as_of'],
          'amount': _typed(part['native_amount'] ?? part['amount']),
          'currency': part['native_currency'] ?? part['currency'],
        },
      for (final step in steps)
        {
          'label': step['label'],
          'label_ar': step['label_ar'],
          'as_of': step['as_of'],
          if (step['days'] != null) 'days': step['days'],
          if (Metric.from(step['cost']) case final cost when cost.isAvailable) ...{
            'amount': _typed(cost.raw),
            'currency': cost.currency,
          },
        },
    ],
    if (shortest != null) 'days_low': '$shortest',
    if (longest != null) 'days_high': '$longest',
    'risks': [
      for (final risk in risksOf(cell))
        {
          for (final key in const [
            'category',
            'severity',
            'statement',
            'statement_ar',
            'source_locator',
          ])
            key: risk[key],
          if (mapOf(risk['penalty'])['rule_id'] case final rule?) 'legal_rule_id': '$rule',
        },
    ],
    'checked': cell['needs_expert_verification'] == false,
  };
}
