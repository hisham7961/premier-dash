/// What every place of a study answers on one subject: the answers drawn beside each other, what nobody looked into, and
/// what each answer rests on.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/planning_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show SmallWords, gripped;
import 'common_asks.dart' show Asking;
import 'expansion_answers.dart';
import 'expansion_board.dart' show hueOfAnswer;
import 'expansion_forms.dart';
import 'expansion_next.dart' show TextOnFile;
import 'expansion_words.dart';
import 'form_asks.dart';
import 'law_pieces.dart' show intoRule;
import 'paper_pieces.dart';
import 'risk_words.dart';

class ExpansionSubjectScreen extends StatelessWidget {
  const ExpansionSubjectScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.study,
    required this.subject,
    required this.first,
    required this.onRecorded,
    this.on,
  });

  final AuthController auth;
  final FiltersController filters;
  final Json study;
  final String subject;

  /// The comparison it was opened from, and the day its rules were read for where one was chosen.
  final Json first;
  final String? on;

  /// Something was written down, so the page behind this one has to ask again.
  final Future<void> Function() onRecorded;

  bool _can(String permission) => auth.user?.can(permission) ?? false;

  /// Taxes are the rules' to state. An amount this reader cannot see is not theirs to write over.
  bool _writable(Json row) =>
      _can('legal.manage_jurisdictions') &&
      row['group'] != 'tax' &&
      (row['shape'] != 'money' || _can('legal.view_financial_exposure'));

  Future<Object?> _write(BuildContext context, Json place, Json cell) => sheetOf(
    context,
    () => findingChoices(auth.api),
    (choices) => findingSheet(
      Asking(context, auth),
      auth.api,
      choices,
      places: [place],
      currency: '${study['reporting_currency']}',
      seesCosts: _can('legal.view_financial_exposure'),
      cell: cell,
    ),
  );

  Future<void> _recorded(BuildContext context) async {
    sayDone(context, Strings.of(context)('legal.expansion.form.recorded'));
    await Future.wait([SectionedPage.refresh(context), onRecorded()]);
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: HeadBar(title: ScreenTitle(Strings.of(context)('legal.expansion.title'))),
    body: SectionedPage(
      padding: pageRoom(context, hasSides: true),
      child: AsyncSection<Json>(
        initial: first,
        panel: true,
        load: () => ExpansionRepository(auth.api).comparison(idOf(study['id']), on: on),
        builder: (context, comparison) {
          final row = rowsOf(comparison['dimensions'])
              .firstWhere((row) => row['dimension'] == subject);
          final places = comparedIn(comparison);
          final isMine = _writable(row);
          final answered = [
            for (final place in places)
              if (isAnswered(cellOf(row, place))) place,
          ];
          final open = [
            if (isMine)
              for (final place in places)
                if (!answered.contains(place)) place,
          ];

          return Sides([
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: gripped(
                context,
                above: (grip) => _lead(context, grip, comparison, row, places),
                below: open.isEmpty ? null : (grip) => _open(context, grip, row, open),
              ),
            ),
            if (answered.isNotEmpty) Aside(_rests(context, comparison, row, answered, isMine)),
          ]);
        },
      ),
    ),
  );

  Widget _lead(BuildContext context, Cuts? grip, Json comparison, Json row, List<Json> places) {
    final strings = Strings.of(context);
    final silent = [
      for (final place in places)
        if (!isAnswered(cellOf(row, place))) place,
    ];
    final notes = [
      if (places.length > 1) apartFrom(strings, row),
      onlyPotential(strings, row),
    ].nonNulls.toList();
    final pieces = [
      if (silent.length < places.length)
        SubjectAnswers(row, places: places, currency: '${study['reporting_currency']}'),
      if (notes.isNotEmpty) SmallWords(notes),
      if (silent.isNotEmpty) SilentPlaces(row, places: silent),
    ];

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.five,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Semantics(
                  header: true,
                  child: ProseText(subjectName(strings, row), style: context.type.headlineSmall),
                ),
                SmallWords([written(wordsOf(strings, study, 'title') ?? '')]),
              ],
            ),
            // What stands last leaves the corner to the piece that grips into it.
            ...pieces.take(pieces.length - 1),
            AboveGrip(grip, child: pieces.last),
          ],
        ),
      ),
    );
  }

  /// The places nobody has looked into, each with the form that writes down what was found there.
  Widget _open(BuildContext context, Cuts? grip, Json row, List<Json> places) {
    final strings = Strings.of(context);
    final names = [for (final place in places) wordsOf(strings, place, 'name')];

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.expansion.next.first'))),
            ProseText(namesOf(strings, names), style: context.type.headlineSmall),
            ActRow([
              for (final (at, place) in places.indexed)
                RecordAct(
                  places.length == 1
                      ? strings('legal.expansion.record')
                      : strings('legal.expansion.next.recordFor', {
                          'place': isolated(names[at] ?? ''),
                        }),
                  () => _write(context, place, cellOf(row, place)),
                  primary: at == 0,
                ),
            ], done: (_) => _recorded(context)),
          ],
        ),
      ),
    );
  }

  /// What each answer rests on, place by place.
  Widget _rests(BuildContext context, Json comparison, Json row, List<Json> places, bool isMine) {
    final strings = Strings.of(context);
    final desk = Desk(auth: auth, filters: filters, entity: const {});
    final isTax = row['group'] == 'tax';
    final isFinding = places.any(
      (place) => isFound(cellOf(row, place)) && !isToldAbove(row, cellOf(row, place)),
    );

    return RowPanel(
      title: strings(
        isTax
            ? 'legal.expansion.whatRulesSay'
            : isFinding
            ? 'legal.expansion.source.found'
            : 'legal.expansion.next.restsOn',
      ),
      about: isTax
          ? strings('legal.expansion.whatRulesSayNote', {
              'date': dayOf(strings, comparison['rules_as_of']),
            })
          : null,
      children: [
        for (final place in places)
          if (isTax)
            FoldRow(
              name: isolated(wordsOf(strings, place, 'name') ?? ''),
              about: strings.plural(
                'legal.expansion.rulesOnFile',
                taxesSaid(cellOf(row, place))
                    .fold(0, (sum, tax) => sum + rowsOf(tax['lines']).length),
              ),
              within: (context) => _Rests(row, place, desk: desk, act: null, isNamed: false),
            )
          else
            _Rests(
              row,
              place,
              desk: desk,
              act: isMine
                  ? ActRow([
                      RecordAct(
                        strings(
                          isFound(cellOf(row, place))
                              ? 'legal.expansion.correct'
                              : 'legal.expansion.record',
                        ),
                        () => _write(context, place, cellOf(row, place)),
                        quiet: true,
                      ),
                    ], done: (_) => _recorded(context))
                  : null,
            ),
      ],
    );
  }
}

/// One place: what was found there, what it is made of, and where it was read.
class _Rests extends StatelessWidget {
  const _Rests(
    this.subject,
    this.place, {
    required this.desk,
    required this.act,
    this.isNamed = true,
  });

  final Json subject;
  final Json place;
  final Desk desk;
  final Widget? act;

  /// False where the row it opened from says whose it is.
  final bool isNamed;

  Json get cell => cellOf(subject, place);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final hue = hueOfAnswer(context, cell);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: Space.three),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (isNamed)
            Row(
              spacing: Space.two,
              children: [
                if (hue != null) HueMark((_) => hue),
                Expanded(
                  child: NameText(
                    wordsOf(strings, place, 'name') ?? '',
                    style: context.type.titleMedium,
                  ),
                ),
              ],
            ),
          if (isFound(cell) && !isToldAbove(subject, cell))
            ProseText(
              written(wordsOf(strings, cell, 'statement') ?? ''),
              style: context.type.bodyLarge,
            ),
          for (final part in partsOf(cell)) _part(context, strings, part),
          for (final (at, step) in stepsOf(cell).indexed) _step(context, strings, at + 1, step),
          for (final risk in risksOf(cell)) _risk(context, strings, risk),
          for (final tax in taxesSaid(cell)) ..._tax(context, strings, tax),
          if (taxesUnsaid(cell).isNotEmpty)
            SmallWords([
              strings('legal.expansion.taxesUnsaid', {
                'taxes': namesOf(strings, [
                  for (final tax in taxesUnsaid(cell)) wordsOf(strings, tax, 'label'),
                ]),
              }),
            ]),
          ..._forms(context, strings),
          if (cell['rules'] == null && isFound(cell)) _source(context, strings),
          ?act,
        ],
      ),
    );
  }

  String _readOn(Strings strings, Object? day, {required bool isFirst}) {
    final says = strings('legal.expansion.source.read', {'date': dayOf(strings, day)});

    return isFirst ? says : amidLine(says);
  }

  /// Under which conditions it holds, where it was read, who says so and on what day.
  Widget _source(BuildContext context, Strings strings) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.one,
    children: [
      SmallWords([
        for (final (label, says) in [
          ...farOf(strings, cell),
          for (final one in rowsOf(cell['assumptions']))
            (strings('legal.expansion.source.assumes'), inLanguage(strings, one['en'], one['ar'])),
          (strings('legal.expansion.source.where'), cell['source_locator'] as String?),
        ])
          if (says != null && says.isNotEmpty) '$label: ${named(says)}',
        together(strings, [
          if (cell['provenance'] != null) strings('legal.expansion.standing.${cell['provenance']}'),
          if (cell['as_of'] != null)
            _readOn(strings, cell['as_of'], isFirst: cell['provenance'] == null),
        ]),
      ]),
      if (mapOrNull(cell['source']) case final text?) ...[
        Text(strings('legal.expansion.source.text'), style: context.type.bodySmall),
        TextOnFile(text, desk: desk),
      ],
    ],
  );

  /// What the rules say form by form. It stands beside what somebody found about the place as a whole.
  List<Widget> _forms(BuildContext context, Strings strings) {
    final forms = formsIn(cell);

    return [
      if (forms.isNotEmpty) Text(strings('legal.expansion.byForm'), style: context.type.titleSmall),
      for (final form in forms)
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            LinkText(
              isolated(wordsOf(strings, form, 'name') ?? ''),
              onTap: intoRule(context, desk, mapOf(form['rule'])['rule_version_id']),
            ),
            for (final limit in ownersLimits(strings, form))
              ProseText(limit, style: context.type.bodyLarge),
            ProseText(comesTo(strings, form), style: context.type.bodySmall),
          ],
        ),
      SmallWords([contestedForms(strings, cell)]),
    ];
  }

  /// The rule behind each rate, and what else it turns on. The rates themselves stand above.
  List<Widget> _tax(BuildContext context, Strings strings, Json tax) => [
    for (final line in rowsOf(tax['lines']))
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          ProseText(written(wordsOf(strings, line, 'title') ?? ''), style: context.type.bodyLarge),
          SmallWords([
            if (line['rate'] != null) rateInWords(strings, line),
            if (rowsOf(line['depends_on']) case final asks when asks.isNotEmpty)
              strings('legal.expansion.turnsOn', {
                'questions': namesOf(strings, [
                  for (final ask in asks) wordsOf(strings, ask, 'label'),
                ]),
              }),
          ]),
        ],
      ),
  ];

  /// A name with its amount beside it and a small line under both.
  Widget _priced(BuildContext context, {required String name, Widget? figure, String? under}) {
    final words = ProseText(name, style: context.type.bodyLarge);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (figure == null)
          words
        else
          NameAndFigure(least: 40, way: Directionality.of(context), children: [words, figure]),
        SmallWords([under]),
      ],
    );
  }

  Widget _part(BuildContext context, Strings strings, Json part) => _priced(
    context,
    name: written(wordsOf(strings, part, 'label') ?? ''),
    figure: Figure(Metric.from(part['native_figure'])),
    under: strings('legal.expansion.source.read', {'date': dayOf(strings, part['as_of'])}),
  );

  /// One step of the way out. What nobody knows the cost of says so, where another step has one.
  Widget _step(BuildContext context, Strings strings, int number, Json step) {
    final cost = Metric.from(step['cost']);
    final isPriced = stepsOf(cell).any((one) => mapOf(one['cost'])['reason'] != 'not_yet_measured');
    final days = (step['days'] as num?)?.toInt();

    final row = _priced(
      context,
      name: written(wordsOf(strings, step, 'label') ?? ''),
      figure: cost.isAvailable
          ? Figure(cost)
          : isPriced
          ? Text(
              strings(
                cost.reason == 'not_permitted' ? 'legal.risk.withheld' : 'legal.expansion.noCost',
              ),
              style: context.type.bodySmall,
            )
          : null,
      under: together(strings, [
        if (days != null) strings.plural('legal.expansion.stepDays', days),
        _readOn(strings, step['as_of'], isFirst: days == null),
      ]),
    );

    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.two,
      children: [
        StepMark(number),
        Expanded(child: row),
      ],
    );
  }

  /// One thing that could go wrong: how bad, about what, what the rule it names charges, and where it was read.
  Widget _risk(BuildContext context, Strings strings, Json risk) {
    final penalty = mapOrNull(risk['penalty']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        Wrap(
          spacing: Space.two,
          runSpacing: Space.one,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            RiskMarks({'severity': risk['severity']}),
            Text(wordsOf(strings, risk, 'category_label') ?? '', style: context.type.bodySmall),
          ],
        ),
        ProseText(
          written(wordsOf(strings, risk, 'statement') ?? ''),
          style: context.type.bodyLarge,
        ),
        SmallWords([
          if (penalty != null) penaltyIn(strings, penalty),
          '${strings('legal.expansion.source.where')}: ${named(risk['source_locator'])}',
        ]),
      ],
    );
  }
}
