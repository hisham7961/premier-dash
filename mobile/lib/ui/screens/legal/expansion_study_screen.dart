/// One study: how much of it can be compared, the places side by side, what to find out or do next
/// about each, what their rules leave unsaid, and how the question changed.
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
import '../../kit/kit.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show SmallWords, gripped;
import 'common_asks.dart' show Asking;
import 'expansion_board.dart';
import 'expansion_forms.dart';
import 'expansion_next.dart';
import 'expansion_places.dart' show isReviewed;
import 'expansion_subject_screen.dart';
import 'expansion_words.dart';
import 'form_asks.dart';
import 'legal_rates.dart';
import 'market_pieces.dart' show Rights;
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
      hasSides: true,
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
          if (latest != null && latest['is_this'] != true)
            _Older(versions, onOpen: () => openPage<void>(context, _other(idOf(latest['id'])))),
          _Comparison(
            auth: auth,
            filters: filters,
            study: study,
            change: latest?['is_this'] == true && auth.may('legal.manage_entities')
                ? RecordAct(
                    strings('legal.expansion.form.change'),
                    () => _change(context, study),
                    quiet: true,
                  )
                : null,
          ),
          _Versions(study, versions, onOpen: (id) => openPage<void>(context, _other(id))),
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

    return StateLine([
      Caution(
        title: strings('legal.expansion.olderVersion', {
          'n': isolated('${here?['version'] ?? ''}'),
        }),
        news: News.watch,
      ),
    ], act: WordLink.on(strings('legal.expansion.openLatest'), onPressed: onOpen));
  }
}

/// What the study asks, each part of it by its name.
List<(String, String)> _asks(Strings strings, Json study) {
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
            : strings('metric.rangeSpan', {'low': money(band['low']), 'high': money(band['high'])}),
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

/// The places side by side, subject by subject, from what is on file today.
///
/// Nothing here is put in order or added up: the subjects share no unit, and a lower figure under
/// other conditions answers another question. Where that is so the row says it.
class _Comparison extends StatelessWidget {
  const _Comparison({
    required this.auth,
    required this.filters,
    required this.study,
    required this.change,
  });

  final AuthController auth;
  final FiltersController filters;
  final Json study;

  /// Asks the question anew. Null on an older version, and for whoever may not.
  final RecordAct? change;

  /// The places beside each other and what to find out about them, asked for together: the first thing to find out grips
  /// into what is known. Where only the second does not come, the first stands and the rest says so at its own place.
  Future<({Json comparison, Json? advice})> _ask(String? day) async {
    final desk = ExpansionRepository(auth.api);
    final id = idOf(study['id']);
    final advice = desk.advice(id, on: day).then<Json?>((it) => it, onError: (_) => null);

    return (comparison: await desk.comparison(id, on: day), advice: await advice);
  }

  // The place and the day somebody chose are kept with the other choices of the center.
  @override
  Widget build(BuildContext context) => ListenableBuilder(
    listenable: filters.legal,
    builder: (context, _) {
      final day = filters.legal.rulesOn;
      if (study['runnable'] != true) {
        return _lead(
          context,
          null,
          const {},
          const [],
          why: [
            for (final problem in rowsOf(study['details']))
              ?inLanguage(Strings.of(context), problem['en'], problem['ar']),
          ],
        );
      }

      return AsyncSection<({Json comparison, Json? advice})>(
        key: ValueKey('comparison/${study['id']}/$day'),
        called: wordsOf(Strings.of(context), study, 'title'),
        load: () => _ask(day),
        rows: 8,
        panel: true,
        // What the study is, for how many places it can be answered, and its question need no comparison.
        over: (context) => _lead(context, null, const {}, const []),
        builder: (context, answer) => _sideBySide(context, answer.comparison, answer.advice),
      );
    },
  );

  void _open(BuildContext context, Json comparison, Json subject) => openPage<void>(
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
  );

  Widget _sideBySide(BuildContext context, Json comparison, Json? advice) {
    final strings = Strings.of(context);
    final compared = comparedIn(comparison);
    final chosen = filters.legal.placeIn([for (final place in compared) idOf(place['id'])]);
    final places = [
      for (final place in compared)
        if (chosen == null || idOf(place['id']) == chosen) place,
    ];
    final decided = [for (final one in decidedIn(comparison, places)) one['dimension']];
    final groups = [
      for (final (group, subjects) in answeredIn(comparison, places))
        if ([
              for (final one in subjects)
                if (!decided.contains(one['dimension'])) one,
            ]
            case final rest when rest.isNotEmpty)
          (group, rest),
    ];
    final mayRecord = auth.may('legal.manage_jurisdictions') && compared.isNotEmpty;
    final desk = Desk.ofEvery(auth: auth, filters: filters);
    final first = [
      for (final place in rowsOf(mapOf(mapOf(advice?['data'])['about_the_places'])['places']))
        if ((chosen == null || idOf(place['id']) == chosen) && rowsOf(place['remarks']).isNotEmpty)
          place,
    ].firstOrNull;
    RecordAct? about(Json place, {String? called}) =>
        !mayRecord || !compared.any((one) => one['id'] == place['id'])
        ? null
        : RecordAct(
            called ??
                strings('legal.expansion.next.recordFor', {
                  'place': isolated(wordsOf(strings, place, 'name') ?? ''),
                }),
            () => _record(context, compared, about: place['id']),
            // The one on the signal is the act of the page.
            primary: called != null,
            quiet: called == null,
          );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (compared.isNotEmpty) _scope(context, comparison, compared, chosen),
        ...gripped(
          context,
          above: (grip) => _lead(context, grip, comparison, places),
          below: first == null
              ? null
              : (grip) => _first(
                  context,
                  grip,
                  first,
                  desk,
                  about(first, called: strings('legal.expansion.record')),
                ),
          beneath: [
            for (final (group, subjects) in groups)
              RowPanel(
                title: strings('legal.expansion.group.$group'),
                children: [
                  for (final subject in subjects)
                    _Subject(
                      subject,
                      places: places,
                      onTap: () => _open(context, comparison, subject),
                    ),
                ],
              ),
            // Beside the one on the signal the same words would stand twice: that one asks about every place as well.
            if (mayRecord && (first == null || !compared.any((one) => one['id'] == first['id'])))
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: Space.one),
                child: ActRow([
                  RecordAct(strings('legal.expansion.record'), () => _record(context, compared)),
                ], done: (_) => _recorded(context)),
              ),
            WhatFollows(
              desk: desk,
              study: study,
              on: filters.legal.rulesOn,
              only: chosen,
              known: advice,
              led: first?['id'],
              record: about,
              recorded: () => _recorded(context),
            ),
            if (compared.isNotEmpty)
              _RulesOnFile(
                comparison,
                places: places,
                notes: _notes(context, strings, comparison, places),
              )
            else if (_notes(context, strings, comparison, places) case final notes?)
              Tile(child: notes),
          ],
        ),
      ],
    );
  }

  /// Which places are read, and by the rules of which day.
  Widget _scope(BuildContext context, Json comparison, List<Json> compared, int? chosen) {
    final strings = Strings.of(context);
    final every = strings('legal.expansion.everyPlace');
    final names = {
      for (final place in compared)
        idOf(place['id']): isolated(wordsOf(strings, place, 'name') ?? ''),
    };
    final day = '${comparison['rules_as_of']}';

    return ScopeLine([
      if (compared.length > 1)
        ScopePick(
          label: strings('legal.expansion.places'),
          value: names[chosen] ?? every,
          onClear: chosen == null ? null : () => filters.legal.choosePlace(null),
          onTap: () async {
            final picked = await showChoiceSheet<int>(
              context,
              title: strings('legal.expansion.places'),
              value: chosen ?? 0,
              choices: [
                (0, every, null),
                for (final MapEntry(key: id, value: name) in names.entries) (id, name, null),
              ],
            );
            if (picked != null) filters.legal.choosePlace(picked == 0 ? null : picked);
          },
        ),
      ScopePick(
        label: strings('legal.expansion.rulesOn'),
        value: '${strings('legal.expansion.rulesOn')} ${dayOf(strings, day)}',
        onClear: filters.legal.rulesOn == null ? null : () => filters.legal.readRulesOn(null),
        onTap: () async {
          final picked = await pickDay(
            context,
            title: strings('legal.expansion.rulesOn'),
            opensOn: DateTime.tryParse(day) ?? DateTime.now(),
            first: DateTime(2000),
            last: DateTime(DateTime.now().year + 10, 12, 31),
          );
          if (picked != null) filters.legal.readRulesOn(isoDay(picked));
        },
      ),
    ]);
  }

  /// What can be done where, and how much is known of each place. The study is called here by its name.
  Widget _lead(
    BuildContext context,
    Cuts? grip,
    Json comparison,
    List<Json> places, {
    List<String> why = const [],
  }) {
    final strings = Strings.of(context);
    final all = rowsOf(study['places']);
    final without = [
      for (final place in all)
        if (!isReviewed(place)) wordsOf(strings, place, 'name'),
    ];
    final covered = all.length - without.length;
    final verdict = switch (covered) {
      0 => strings('legal.expansion.noneCovered'),
      _ when without.isEmpty => strings('legal.expansion.allCovered'),
      _ => strings('legal.expansion.someCovered', {
        'some': strings.plural('legal.expansion.placeCount', covered),
        'all': isolated('${all.length}'),
      }),
    };

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Semantics(
                  header: true,
                  child: ProseText(
                    written(wordsOf(strings, study, 'title') ?? strings('legal.expansion.study')),
                    style: context.type.headlineSmall,
                  ),
                ),
                SmallWords([aboutOf(strings, study)]),
              ],
            ),
            if (places.isNotEmpty)
              PlacesBoard(
                comparison,
                places: places,
                onOpen: (subject) => _open(context, comparison, subject),
              ),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                ProseText(verdict, style: context.type.titleSmall),
                SmallWords([
                  if (without.isNotEmpty)
                    strings('legal.expansion.nothingAbout', {'places': namesOf(strings, without)}),
                  if (comparison.isNotEmpty && places.isEmpty)
                    strings('legal.expansion.nothingToCompare')
                  else if (comparison.isNotEmpty && answeredIn(comparison, places).isEmpty)
                    strings('legal.expansion.nothingLookedUp'),
                  ...why,
                ]),
              ],
            ),
            if (grip != null || change != null)
              AboveGrip(grip, child: change == null ? null : ActRow([change!])),
          ],
        ),
      ),
    );
  }

  /// The first thing the server puts under a place, with the form that writes down what was found.
  Widget _first(BuildContext context, Cuts? grip, Json place, Desk desk, RecordAct? act) {
    final strings = Strings.of(context);

    return Tile(
      rank: act == null ? Rank.usual : Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.expansion.next.first'))),
            NameText(wordsOf(strings, place, 'name') ?? '', style: context.type.headlineSmall),
            AdviceRemark(
              rowsOf(place['remarks']).first,
              desk: desk,
              company: study['legal_entity_id'],
            ),
            if (act != null) ActRow([act], done: (_) => _recorded(context)),
          ],
        ),
      ),
    );
  }

  /// [about] is the place it was begun from, where it was.
  Future<Object?> _record(BuildContext context, List<Json> places, {Object? about}) => sheetOf(
    context,
    () => findingChoices(auth.api),
    (choices) => findingSheet(
      Asking(context, auth),
      auth.api,
      choices,
      places: places,
      about: about,
      currency: '${study['reporting_currency']}',
      seesCosts: auth.may('legal.view_financial_exposure'),
    ),
  );

  Future<void> _recorded(BuildContext context) async {
    sayDone(context, Strings.of(context)('legal.expansion.form.recorded'));
    await SectionedPage.refresh(context);
  }

  /// What a reader could take for an answer and is not one: costs they may not see, money converted
  /// at somebody's rates, and the subjects nobody and no rule says anything on.
  Widget? _notes(BuildContext context, Strings strings, Json comparison, List<Json> places) {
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

    final notes = [
      if (cells.any((cell) => mapOf(cell['figure'])['reason'] == 'not_permitted'))
        strings('legal.expansion.costsWithheld'),
      if (converted && comparison['converted_with'] != null)
        strings('legal.expansion.convertedWith', {'company': named(comparison['converted_with'])}),
      if (missing.byPeople.isNotEmpty)
        strings('legal.expansion.notLookedUp', {'subjects': list(missing.byPeople)}),
      if (missing.byRules.isNotEmpty)
        strings('legal.expansion.notInRules', {'subjects': list(missing.byRules)}),
      ?wordsOf(strings, comparison, 'notice'),
    ];

    return notes.isEmpty
        ? null
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              for (final note in notes)
                ProseText(note, style: Theme.of(context).textTheme.bodySmall),
            ],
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
    final apart = places.length < 2 ? null : apartFrom(strings, subject);

    return EntryRow(
      name: subjectName(strings, subject),
      about: apart ?? onlyPotential(strings, subject),
      goesOn: true,
      onTap: onTap,
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (subject['group'] == 'tax')
            ..._byTax(context, strings)
          else
            for (final place in places)
              Padding(
                padding: const EdgeInsets.only(top: Space.one),
                child: _InBrief(
                  cellOf(subject, place),
                  place: places.length < 2 ? null : wordsOf(strings, place, 'name'),
                ),
              ),
        ],
      ),
    );
  }

  /// One tax at a time, with what the rules of each place say of it: a list for each place would
  /// have its reader hold one in mind to read the other. Places that charge the same share a line, and one whose rules
  /// state no tax at all is named once, under them.
  List<Widget> _byTax(BuildContext context, Strings strings) {
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final said = [for (final place in places) (place, taxesSaid(cellOf(subject, place)))];
    final taxes = {
      for (final (_, some) in said)
        for (final tax in some) '${tax['tax']}': wordsOf(strings, tax, 'label') ?? '',
    };
    String nameOf(Json place) => isolated(wordsOf(strings, place, 'name') ?? '');
    final silent = [
      for (final (place, some) in said)
        if (some.isEmpty) nameOf(place),
    ];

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
            for (final (names, tax) in _alike(strings, [
              for (final (place, some) in said)
                if (some.isNotEmpty)
                  (nameOf(place), some.where((tax) => tax['tax'] == name).firstOrNull),
            ]))
              TableRow(
                children: [
                  Padding(
                    padding: const EdgeInsetsDirectional.fromSTEB(0, 4, 14, 3),
                    child: Text(together(strings, names), style: small),
                  ),
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 1),
                    child: _ratesOf(context, strings, tax),
                  ),
                ],
              ),
          ],
        ),
      ],
      if (taxes.isNotEmpty && silent.isNotEmpty)
        Padding(
          padding: const EdgeInsets.only(top: 6),
          child: Wrap(
            spacing: 14,
            children: [
              Text(together(strings, silent), style: small),
              Text(strings('legal.expansion.saysNothing'), style: small),
            ],
          ),
        ),
      // A place whose rules state none of them at all.
      if (taxes.isEmpty)
        for (final place in places) Text(nothingIn(strings, cellOf(subject, place)), style: small),
    ];
  }

  /// The places of one tax, those with the very same words under one answer, in the order they first stand.
  static List<(List<String>, Json?)> _alike(Strings strings, List<(String, Json?)> of) {
    final heaps = <String, (List<String>, Json?)>{};
    for (final (name, tax) in of) {
      final words = tax == null
          ? ''
          : [...linesOf(strings, tax), contestedIn(strings, tax) ?? ''].join('\n');
      heaps.putIfAbsent(words, () => (<String>[], tax)).$1.add(name);
    }

    return heaps.values.toList();
  }

  Widget _ratesOf(BuildContext context, Strings strings, Json? tax) {
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;

    return tax == null
        // On the line of the place it belongs to: its letters are as small as the name's.
        ? Padding(
            padding: const EdgeInsets.only(top: 3),
            child: Text(strings('legal.expansion.saysNothing'), style: small),
          )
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
      _ when cost != null && cost.reason != 'not_yet_measured' => CostText(
        cell,
        style: words?.copyWith(fontWeight: FontWeight.w500),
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
  const _RulesOnFile(this.comparison, {required this.places, this.notes});

  final Json comparison;
  final List<Json> places;

  /// What a reader could take for an answer and is not one, in sight under the fold.
  final Widget? notes;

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
    ], foot: notes);
  }
}

class _Versions extends StatelessWidget {
  const _Versions(this.study, this.versions, {required this.onOpen});

  final Json study;
  final List<Json> versions;
  final ValueChanged<int> onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    String called(Json version) =>
        strings('legal.expansion.version', {'n': isolated('${version['version']}')});

    final asks = _asks(strings, study);

    return FoldedParts([
      if (asks.isNotEmpty)
        (
          title: strings('legal.expansion.question'),
          said: asks.first.$2,
          children: [for (final (label, says) in asks) Fact(label, says)],
        ),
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
