/// One study: how much of it can be compared, the places side by side, what their rules leave
/// unsaid, and how the question changed.
///
/// Nothing on this page says which place is better. A place with nothing on file is named as that
/// and is neither.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/planning_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'expansion_forms.dart';
import 'expansion_subject_screen.dart';
import 'expansion_words.dart';
import 'form_asks.dart';
import 'legal_links.dart';
import 'legal_rates.dart';
import 'paper_pieces.dart';
import 'risk_words.dart';

class ExpansionStudyScreen extends StatelessWidget {
  const ExpansionStudyScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.id,
  });

  final AuthController auth;
  final FiltersController filters;
  final int id;

  Widget _other(int id) => ExpansionStudyScreen(auth: auth, filters: filters, id: id);

  /// The study as it is asked from now on. The question it takes the place of stays readable among
  /// the versions, and not behind the back button.
  Future<Object?> _change(BuildContext context, Json study) async {
    final made = await sheetOf(
      context,
      () => studyChoices(auth.api),
      (choices) => studySheet(
        Strings.of(context),
        auth.api,
        choices,
        currency: filters.currency,
        study: study,
      ),
    );
    if (made case {'id': final Object id} when context.mounted) {
      await Navigator.of(context)
          .pushReplacement<void, void>(MaterialPageRoute<void>(builder: (_) => _other(idOf(id))));
    }

    return null;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<Json>(
      title: strings('legal.expansion.title'),
      load: () => ExpansionRepository(auth.api).study(id),
      words: () async => const {},
      notFound: (
        title: strings('legal.expansion.notHere'),
        body: strings('legal.expansion.notHereBody'),
      ),
      open: _other,
      regions: (context, study, _) {
        final versions = rowsOf(study['versions']);
        final latest = versions.lastOrNull;

        return [
          RecordHead(
            title: wordsOf(strings, study, 'title') ?? strings('legal.expansion.study'),
            lines: [aboutOf(strings, study)],
          ),
          if (latest != null && latest['is_this'] != true)
            _Older(versions, onOpen: () => openPage<void>(context, _other(idOf(latest['id'])))),
          _Asked(
            study,
            change: latest?['is_this'] == true && (auth.user?.can('legal.manage_entities') ?? false)
                ? RecordAct(strings('legal.expansion.form.change'), () => _change(context, study))
                : null,
          ),
          if (study['runnable'] == true)
            _Comparison(auth: auth, filters: filters, study: study)
          else
            NoteBox(
              tone: Urgency.warning,
              lines: [
                for (final problem in rowsOf(study['details']))
                  ?inLanguage(strings, problem['en'], problem['ar']),
              ],
            ),
          if (study['is_about_a_prospect'] != true)
            _Advice(auth: auth, filters: filters, study: study),
          _Versions(versions, onOpen: (id) => openPage<void>(context, _other(id))),
        ];
      },
    );
  }
}

/// That the question has changed since, on a version somebody opened from an old link.
class _Older extends StatelessWidget {
  const _Older(this.versions, {required this.onOpen});

  final List<Json> versions;
  final VoidCallback onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final here = versions.where((version) => version['is_this'] == true).firstOrNull;

    return NoteBox(
      tone: Urgency.info,
      title: strings('legal.expansion.olderVersion', {'n': isolated('${here?['version'] ?? ''}')}),
      action: LinkText(strings('legal.expansion.openLatest'), onTap: onOpen),
    );
  }
}

/// How much of the question can be answered at all, and what the question was.
class _Asked extends StatelessWidget {
  const _Asked(this.study, {required this.change});

  final Json study;
  final RecordAct? change;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final places = rowsOf(study['places']);
    final covered = places.where((place) => place['is_covered'] == true).length;
    final without = [
      for (final place in places)
        if (place['is_covered'] != true) wordsOf(strings, place, 'name'),
    ];
    final facts = _facts(strings);

    return LeadFigure(
      label: strings('legal.expansion.coverage'),
      verdict: switch (covered) {
        0 => strings('legal.expansion.noneCovered'),
        _ when covered == places.length => strings('legal.expansion.allCovered'),
        _ => strings('legal.expansion.someCovered', {
          'some': strings.plural('legal.expansion.placeCount', covered),
          'all': isolated('${places.length}'),
        }),
      },
      answer: [
        if (without.isNotEmpty)
          ProseText(
            strings('legal.expansion.nothingAbout', {'places': namesOf(strings, without)}),
            style: theme.textTheme.bodySmall,
          ),
      ],
      scope: [
        FoldedPart(
          title: strings('legal.expansion.question'),
          said: facts.first.$2,
          inset: 0,
          children: [for (final (label, says) in facts) Fact(label, says)],
        ),
        if (change != null) ActRow([change]),
      ],
    );
  }

  List<(String, String)> _facts(Strings strings) {
    final profile = mapOf(study['profile']);
    final named = mapOf(study['named']);
    final band = mapOrNull(profile['turnover_band']);
    final currency = '${study['reporting_currency'] ?? ''}';
    String namesIn(String key) =>
        namesOf(strings, [for (final one in rowsOf(named[key])) wordsOf(strings, one, 'name')]);
    String money(Object? amount) => figureRun(unpadded(amount), currency: currency);

    return [
      for (final (label, says) in [
        ('legal.expansion.form.activities', namesIn('activities')),
        (
          'legal.expansion.ownership',
          strings('legal.expansion.ownershipOf', {
            'share': percentOf(profile['intended_ownership_percent']),
            'nationalities': namesIn('owner_nationalities'),
          }),
        ),
        ('legal.expansion.form.markets', namesIn('target_markets')),
        (
          'legal.expansion.form.headcount',
          profile['headcount'] == null ? '' : isolated('${profile['headcount']}'),
        ),
        (
          'legal.expansion.turnover',
          band == null
              ? ''
              : strings('metric.rangeSpan', {
                  'low': money(band['low']),
                  'high': money(band['high']),
                }),
        ),
        (
          'legal.expansion.form.needs',
          Formats(strings.locale.languageCode).list([
            for (final need in studyNeeds)
              if (profile[need] == true) strings('legal.expansion.need.$need'),
          ]),
        ),
      ])
        if (says.isNotEmpty) (strings(label), says),
    ];
  }
}

/// The places side by side, subject by subject, from what is on file today.
///
/// Nothing here is put in order or added up: the subjects share no unit, and a lower figure under
/// other conditions answers another question. Where that is so the row says it.
class _Comparison extends StatelessWidget {
  const _Comparison({required this.auth, required this.filters, required this.study});

  final AuthController auth;
  final FiltersController filters;
  final Json study;

  bool _can(String permission) => auth.user?.can(permission) ?? false;

  // The place and the day somebody chose are kept with the other choices of the center.
  @override
  Widget build(BuildContext context) => ListenableBuilder(
    listenable: filters.legal,
    builder: (context, _) {
      final day = filters.legal.rulesOn;

      return AsyncSection<Json>(
        key: ValueKey('comparison/${study['id']}/$day'),
        load: () => ExpansionRepository(auth.api).comparison(idOf(study['id']), on: day),
        rows: 8,
        builder: _sideBySide,
      );
    },
  );

  Widget _sideBySide(BuildContext context, Json comparison) {
    final strings = Strings.of(context);
    final compared = comparedIn(comparison);
    final chosen = filters.legal.placeIn([for (final place in compared) idOf(place['id'])]);
    final places = [
      for (final place in compared)
        if (chosen == null || idOf(place['id']) == chosen) place,
    ];
    final groups = answeredIn(comparison, places);
    final record = _can('legal.manage_jurisdictions') && compared.isNotEmpty
        ? RecordAct(strings('legal.expansion.record'), () => _record(context, compared))
        : null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        if (compared.length > 1)
          Padding(
            padding: const EdgeInsets.only(top: 4),
            child: ChoiceMenu<int?>(
              key: ValueKey(chosen),
              label: strings('legal.expansion.places'),
              value: chosen,
              choices: [
                (null, strings('legal.expansion.everyPlace')),
                for (final place in compared)
                  (idOf(place['id']), isolated(wordsOf(strings, place, 'name') ?? '')),
              ],
              onChanged: filters.legal.choosePlace,
            ),
          ),
        if (compared.isNotEmpty)
          DayField(
            label: strings('legal.expansion.rulesOn'),
            value: '${comparison['rules_as_of']}',
            required: filters.legal.rulesOn == null,
            onChanged: filters.legal.readRulesOn,
          ),
        if (groups.isEmpty)
          NoteBox(
            lines: [
              strings(
                compared.isEmpty
                    ? 'legal.expansion.nothingToCompare'
                    : 'legal.expansion.nothingLookedUp',
              ),
            ],
          )
        else ...[
          for (final (group, subjects) in groups)
            Panel(
              title: strings('legal.expansion.group.$group'),
              rows: [
                for (final subject in subjects)
                  _Subject(
                    subject,
                    places: places,
                    onTap: () => openPage<void>(
                      context,
                      ExpansionSubjectScreen(
                        auth: auth,
                        filters: filters,
                        study: study,
                        subject: '${subject['dimension']}',
                        first: comparison,
                        on: filters.legal.rulesOn,
                        onRecorded: () => SectionedPage.refresh(context),
                      ),
                    ),
                  ),
              ],
            ),
          _notes(context, strings, comparison, places),
          NoteBox(lines: [?wordsOf(strings, comparison, 'notice')]),
        ],
        if (record != null) ActRow([record], done: (_) => _recorded(context)),
        if (compared.isNotEmpty) _RulesOnFile(comparison, places: places),
      ],
    );
  }

  Future<Object?> _record(BuildContext context, List<Json> places) => sheetOf(
    context,
    () => findingChoices(auth.api),
    (choices) => findingSheet(
      Strings.of(context),
      auth.api,
      choices,
      places: places,
      currency: '${study['reporting_currency']}',
      seesCosts: _can('legal.view_financial_exposure'),
    ),
  );

  Future<void> _recorded(BuildContext context) async {
    sayDone(context, Strings.of(context)('legal.expansion.form.recorded'));
    await SectionedPage.refresh(context);
  }

  /// What a reader could take for an answer and is not one: costs they may not see, money converted
  /// at somebody's rates, and the subjects nobody and no rule says anything on.
  Widget _notes(BuildContext context, Strings strings, Json comparison, List<Json> places) {
    final missing = unansweredIn(strings, comparison, places);
    final cells = [
      for (final subject in rowsOf(comparison['dimensions']))
        for (final place in places) cellOf(subject, place),
    ];
    final converted = cells.any((cell) {
      final figure = Metric.from(cell['figure']);

      return cell['native_figure'] != null && (figure.isAvailable || figure.isRange);
    });
    final list = Formats(strings.locale.languageCode).list;

    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 4),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          for (final note in [
            if (cells.any((cell) => mapOf(cell['figure'])['reason'] == 'not_permitted'))
              strings('legal.expansion.costsWithheld'),
            if (converted && comparison['converted_with'] != null)
              strings('legal.expansion.convertedWith', {
                'company': named(comparison['converted_with']),
              }),
            if (missing.byPeople.isNotEmpty)
              strings('legal.expansion.notLookedUp', {'subjects': list(missing.byPeople)}),
            if (missing.byRules.isNotEmpty)
              strings('legal.expansion.notInRules', {'subjects': list(missing.byRules)}),
          ])
            ProseText(note, style: Theme.of(context).textTheme.bodySmall),
        ],
      ),
    );
  }
}

/// One subject with what each place answers in as few words as a line holds. The whole of it, and
/// where it was read, opens from here.
class _Subject extends StatelessWidget {
  const _Subject(this.subject, {required this.places, required this.onTap});

  final Json subject;
  final List<Json> places;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final apart = places.length < 2 ? null : apartFrom(strings, subject);

    return PanelRow(
      onTap: onTap,
      children: [
        Text(
          subjectName(strings, subject),
          style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w600),
        ),
        if (apart ?? onlyPotential(strings, subject) case final note?)
          ProseText(note, style: theme.textTheme.bodySmall),
        if (subject['group'] == 'tax')
          ..._byTax(context, strings)
        else
          for (final place in places)
            Padding(
              padding: const EdgeInsets.only(top: 4),
              child: _InBrief(
                cellOf(subject, place),
                place: places.length < 2 ? null : wordsOf(strings, place, 'name'),
              ),
            ),
      ],
    );
  }

  /// One tax at a time, with what the rules of each place say of it: a list for each place would
  /// have its reader hold one in mind to read the other.
  List<Widget> _byTax(BuildContext context, Strings strings) {
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final said = [for (final place in places) (place, taxesSaid(cellOf(subject, place)))];
    final taxes = {
      for (final (_, some) in said)
        for (final tax in some) '${tax['tax']}': wordsOf(strings, tax, 'label') ?? '',
    };

    return [
      for (final MapEntry(key: name, value: label) in taxes.entries) ...[
        Padding(
          padding: const EdgeInsets.only(top: 6),
          child: Text(
            label,
            style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurface),
          ),
        ),
        // Every answer starts at the same line, however long the name of its place.
        Table(
          columnWidths: const {
            0: MinColumnWidth(IntrinsicColumnWidth(), FractionColumnWidth(0.4)),
            1: FlexColumnWidth(),
          },
          children: [
            for (final (place, some) in said)
              TableRow(
                children: [
                  Padding(
                    padding: const EdgeInsetsDirectional.fromSTEB(0, 4, 14, 3),
                    child: Text(isolated(wordsOf(strings, place, 'name') ?? ''), style: small),
                  ),
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 1),
                    child: _ratesOf(
                      context,
                      strings,
                      some.where((tax) => tax['tax'] == name).firstOrNull,
                    ),
                  ),
                ],
              ),
          ],
        ),
      ],
      // A place whose rules state none of them at all.
      if (taxes.isEmpty)
        for (final place in places) Text(nothingIn(strings, cellOf(subject, place)), style: small),
    ];
  }

  Widget _ratesOf(BuildContext context, Strings strings, Json? tax) {
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;

    return tax == null
        ? Text(strings('legal.expansion.saysNothing'), style: small)
        : Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              for (final line in linesOf(strings, tax))
                Text(line, style: theme.textTheme.bodyLarge),
              if (contestedIn(strings, tax) case final words?) ProseText(words, style: small),
            ],
          );
  }
}

class _InBrief extends StatelessWidget {
  const _InBrief(this.cell, {required this.place});

  final Json cell;

  /// Left out where every answer on the page is the same place's.
  final String? place;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final words = theme.textTheme.bodyLarge;
    final named = switch (place) {
      final name? => Text(isolated(name), style: theme.textTheme.bodyMedium),
      null => const SizedBox.shrink(),
    };

    if (!isAnswered(cell)) {
      return FigureRow(
        start: named,
        end: Text(nothingIn(strings, cell), style: small),
      );
    }

    // What fits beside the name of a place stands beside it, and a sentence under it. Steps nobody
    // has priced have no figure to stand there, so what was found is read instead.
    final cost = figureOf(cell);
    final beside = switch (cell) {
      _ when answerFor(cell) != null => OutcomeChip(cell),
      _ when cost != null && cost.reason != 'not_yet_measured' => CostText(
        cell,
        style: words?.copyWith(fontWeight: FontWeight.w600),
      ),
      _ => null,
    };

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 3,
      children: [
        if (beside != null) FigureRow(start: named, end: beside) else if (place != null) named,
        if (lengthIn(strings, cell) case final length?) ProseText(length, style: small),
        if (beside == null && isFound(cell))
          Text(written(wordsOf(strings, cell, 'statement') ?? ''), style: words),
        if (risksOf(cell) case final risks when risks.isNotEmpty)
          Wrap(
            spacing: 6,
            runSpacing: 6,
            children: [
              for (final one in risks)
                StatusChip(
                  '${strings('legal.risk.severity.${one['severity']}')}: '
                  '${wordsOf(strings, one, 'category_label') ?? ''}',
                  tone: severityTone(context, one['severity']),
                ),
            ],
          ),
        for (final one in requirementsOf(cell))
          Text(written(wordsOf(strings, one, 'statement') ?? ''), style: small),
        for (final condition in nearOf(strings, cell)) Text(condition, style: small),
        for (final form in formsIn(cell))
          ProseText(
            '${isolated(wordsOf(strings, form, 'name') ?? '')}: ${comesTo(strings, form)}',
            style: small,
          ),
        if (contestedForms(strings, cell) case final words?) ProseText(words, style: small),
        if (isFound(cell) && cell['needs_expert_verification'] == true)
          Text(strings('legal.expansion.unchecked'), style: small),
      ],
    );
  }
}

/// What each place's approved rules speak on and what they leave unsaid, topic by topic.
class _RulesOnFile extends StatelessWidget {
  const _RulesOnFile(this.comparison, {required this.places});

  final Json comparison;
  final List<Json> places;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    int rules(Json place, Object? topic) =>
        rowsOf(place['topics'])
            .where((one) => one['topic'] == topic)
            .fold(0, (_, one) => (one['rules'] as num?)?.toInt() ?? 0);
    final topics = rowsOf(places.firstOrNull?['topics']);
    final said = [
      for (final topic in topics)
        if (places.any((place) => rules(place, topic['topic']) > 0)) topic,
    ];
    final unsaid = [
      for (final topic in topics)
        if (!said.contains(topic)) ?wordsOf(strings, topic, 'label'),
    ];

    return FoldedParts([
      (
        title: strings('legal.expansion.whatRulesSay'),
        said: strings('legal.expansion.whatRulesSayNote', {
          'date': dayOf(strings, comparison['rules_as_of']),
        }),
        children: [
          for (final topic in said)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 7),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 2,
                children: [
                  Text(
                    wordsOf(strings, topic, 'label') ?? '',
                    style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurface),
                  ),
                  for (final place in places)
                    FigureRow(
                      start: Text(isolated(wordsOf(strings, place, 'name') ?? ''), style: small),
                      end: Text(switch (rules(place, topic['topic'])) {
                        0 => strings('legal.expansion.saysNothing'),
                        final count => strings.plural('legal.expansion.rulesOnFile', count),
                      }, style: small),
                    ),
                ],
              ),
            ),
          if (unsaid.isNotEmpty) ...[
            const SizedBox(height: 6),
            ProseText(
              strings('legal.expansion.topicsUnsaid', {
                'topics': Formats(strings.locale.languageCode).list(unsaid),
              }),
              style: small,
            ),
          ],
        ],
      ),
    ]);
  }
}

/// What is on file about the company itself that the study turns on.
class _Advice extends StatelessWidget {
  const _Advice({required this.auth, required this.filters, required this.study});

  final AuthController auth;
  final FiltersController filters;
  final Json study;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    key: ValueKey('advice/${study['id']}'),
    load: () => ExpansionRepository(auth.api).advice(idOf(study['id'])),
    builder: (context, advice) {
      final strings = Strings.of(context);
      final theme = Theme.of(context);
      final points = rowsOf(advice['recommendations']);
      final open = legalLink(
        context,
        '/legal/entities?entity=${study['legal_entity_id']}',
        auth: auth,
        filters: filters,
      );

      return Panel(
        title: strings('legal.expansion.fromTheFile'),
        note: strings('legal.expansion.fromTheFileNote'),
        rows: [
          for (final point in points)
            PanelRow(
              children: [
                ProseText(
                  wordsOf(strings, point, 'statement') ?? '',
                  style: theme.textTheme.bodyLarge,
                ),
              ],
            ),
          if (points.isEmpty)
            PanelRow(
              children: [
                ProseText(
                  wordsOf(strings, advice, 'reason') ?? '',
                  style: theme.textTheme.bodySmall,
                ),
              ],
            ),
        ],
        foot: open == null ? null : LinkText(strings('legal.expansion.openTheFile'), onTap: open),
      );
    },
  );
}

class _Versions extends StatelessWidget {
  const _Versions(this.versions, {required this.onOpen});

  final List<Json> versions;
  final ValueChanged<int> onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    String called(Json version) =>
        strings('legal.expansion.version', {'n': isolated('${version['version']}')});

    return FoldedParts([
      (
        title: strings('legal.expansion.versions'),
        said: called(versions.lastWhere((version) => version['is_this'] == true)),
        children: [
          for (final version in versions.reversed)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 7),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 2,
                children: [
                  if (version['is_this'] == true)
                    Text(called(version), style: theme.textTheme.labelLarge)
                  else
                    LinkText(called(version), onTap: () => onOpen(idOf(version['id']))),
                  Text(switch (listOf(version['changed'])) {
                    [] => strings('legal.expansion.firstWritten'),
                    final changed => strings('legal.expansion.changedIn', {
                      'what': Formats(strings.locale.languageCode).list([
                        for (final what in changed) strings('legal.expansion.changes.$what'),
                      ]),
                    }),
                  }, style: theme.textTheme.bodyMedium),
                  Text(
                    together(strings, [
                      dayOf(strings, version['recorded_at']),
                      if (version['author'] != null) named(version['author']),
                    ]),
                    style: theme.textTheme.bodySmall,
                  ),
                ],
              ),
            ),
        ],
      ),
    ]);
  }
}
