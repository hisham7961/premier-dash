/// What one company wants looked for on its own account, and what was asked for on it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../data/law_search_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/executive_reviews.dart' show countedOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show SmallWords, gripped;
import 'compliance_pieces.dart' show LeadWord;
import 'form_asks.dart' show pickAsk, picked;
import 'jurisdiction_screen.dart';
import 'law_search_screen.dart' show choicesOfPlaces, placesOnRecord;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'place_walks.dart' show choicesOfSubjects;
import 'searched_list.dart';

/// What one company wants looked for on its own account, and what was asked for on it. No other company
/// reads this.
class CompanyLawSearchScreen extends StatelessWidget {
  const CompanyLawSearchScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return LegalPage(
      module: LegalModule.sources,
      title: strings('legal.lawSearch.company.heading'),
      auth: auth,
      filters: filters,
      entity: true,
      regions: (context, subject) {
        final api = LawSearchRepository(auth.api);

        return [
          if (auth.fromOutside)
            StateBlock(state: LoadState.empty, title: strings('legal.source.notHere'))
          else
            AsyncSection<(Json, List<Json>)>(
              rows: 5,
              panel: true,
              load: () => (api.ofCompany(subject.entityId), placesOnRecord(auth)).wait,
              builder: (context, answers) => _Company(
                desk: Desk(auth: auth, filters: filters, entity: subject.entity),
                entity: subject.entityId,
                answer: answers.$1,
                places: answers.$2,
              ),
            ),
        ];
      },
    );
  }
}

class _Company extends StatelessWidget {
  const _Company({
    required this.desk,
    required this.entity,
    required this.answer,
    required this.places,
  });

  final Desk desk;
  final int entity;
  final Json answer;
  final List<Json> places;

  Json get _wants => mapOf(mapOf(answer['data'])['preferences']);
  Json get _meta => mapOf(answer['meta']);
  LawSearchRepository get _api => LawSearchRepository(desk.auth.api);

  bool get _isOn => _wants['is_on'] == true;
  bool get _mayAsk => _meta['may_ask'] == true && _isOn;
  List<Json> get _askedFor => rowsOf(mapOf(answer['data'])['asked_for']);

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      ...gripped(
        context,
        above: (grip) => _lead(context, grip),
        below: _mayAsk ? (grip) => _next(context, grip) : null,
      ),
      if (_askedFor.isNotEmpty) _asked(context) else if (!_mayAsk) _noneAsked(context),
    ],
  );

  /// What of the law is looked for on its account: a field for each subject, whole where it is one of those.
  Widget _lead(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    String w(String key, [Map<String, Object?>? args]) =>
        strings('legal.lawSearch.company.$key', args);
    final formats = formatsOf(context);
    final subjects = rowsOf(_meta['subjects']);
    final chosen = [for (final code in listOf(_wants['topics'])) '$code'];
    final names = {for (final one in subjects) '${one['code']}': saidOf(strings, one)};
    final known = {for (final place in places) idOf(place['id']): place};

    String listed(List<String?> ones, String all) =>
        ones.isEmpty ? w(all) : together(strings, ones);

    final changed = _wants['updated_by'] == null
        ? null
        : countedOf(
            strings,
            w('changed'),
            w('changedBy', {
              'name': named(_wants['updated_by']),
              'when': isolated(formats.dateTime(_wants['updated_at'] as String?)),
            }),
          );

    return Tile(
      title: w('search'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (_isOn && chosen.isNotEmpty)
              Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Digits(Decimal.tryParse(chosen.length), style: FigureSize.lead.style(context)),
                  ProseText(
                    w('ofTopics', {'all': formats.count(subjects.length)}),
                    style: context.type.bodySmall,
                  ),
                ],
              )
            else
              LeadWord(_isOn ? w('everyTopic') : strings('legal.lawSearch.rules.off')),
            if (!_isOn) ProseText(w('no'), style: context.type.bodyMedium),
            if (subjects.isNotEmpty)
              InHue(
                (hues) => _isOn ? hues.sky : hues.petrol,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [
                    ExcludeSemantics(
                      child: HeldFields([
                        for (final code in names.keys)
                          _isOn && (chosen.isEmpty || chosen.contains(code))
                              ? Held.inForce
                              : Held.nothing,
                      ]),
                    ),
                    if (chosen.isNotEmpty)
                      ProseText(
                        together(strings, [for (final code in chosen) names[code] ?? code]),
                        style: context.type.bodySmall,
                      ),
                  ],
                ),
              ),
            Pairs([
              (
                w('languages'),
                listed([
                  for (final code in listOf(_wants['languages'])) languageName(strings, code),
                ], 'everyLanguage'),
              ),
              (
                w('leftOut'),
                listed([
                  for (final id in listOf(_wants['left_out_places']))
                    isolated(nameOf(strings, known[idOf(id)]) ?? '$id'),
                ], 'noneLeftOut'),
              ),
              (w('pay'), w(_wants['may_pay'] == true ? 'payYes' : 'payNo')),
            ]),
            SmallWords([w('note'), changed]),
            if (_meta['may_change'] == true)
              AboveGrip(
                grip,
                child: ActRow([
                  RecordAct.asking(w('change'), () => _prefer(strings), quiet: _isOn),
                ], done: (_) => SectionedPage.refresh(context)),
              )
            else if (grip != null)
              AboveGrip(grip),
          ],
        ),
      ),
    );
  }

  /// The one act of the page: a place searched now, on this company's account.
  Widget _next(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    String w(String key, [Map<String, Object?>? args]) =>
        strings('legal.lawSearch.company.$key', args);

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Semantics(
                header: true,
                child: Headline(w(_askedFor.isEmpty ? 'nothingAsked' : 'another')),
              ),
            ),
            ProseText(
              w('askBody', {'name': named(desk.entityName(strings))}),
              style: context.type.bodySmall,
            ),
            ActRow([
              RecordAct.asking(w('ask'), () => _ask(strings), primary: true),
            ], done: (_) => SectionedPage.refresh(context)),
          ],
        ),
      ),
    );
  }

  Widget _noneAsked(BuildContext context) => Tile(
    rank: Rank.quiet,
    child: ProseText(
      Strings.of(context)('legal.lawSearch.company.nothingAsked'),
      style: context.type.bodySmall,
    ),
  );

  Widget _asked(BuildContext context) {
    final strings = Strings.of(context);

    return RowPanel(
      title: strings('legal.lawSearch.company.asked'),
      children: [
        PagedRows(
          first: {'data': mapOf(answer['data'])['asked_for'], 'meta': _meta},
          page: (page) async {
            final next = await _api.ofCompany(entity, page: page);

            return {'data': mapOf(next['data'])['asked_for'], 'meta': next['meta']};
          },
          row: (one) => _errand(context, strings, one),
        ),
      ],
    );
  }

  /// The place, what of it, and who asked when. How it stands is said while it is not over as it should be.
  Widget _errand(BuildContext context, Strings strings, Json one) {
    final state = mapOrNull(one['state']);
    final place = mapOrNull(one['jurisdiction']);
    final topic = saidOf(strings, one['topic_name']);
    final about = [
      if (place != null) topic,
      amidLine(strings('legal.lawSearch.company.kinds.${one['kind']}')),
    ];

    return EntryRow(
      name: place == null ? topic ?? '' : isolated(nameOf(strings, place) ?? ''),
      about: [
        together(strings, about),
        strings('legal.lawSearch.company.${one['by_officer'] == true ? 'byOfficer' : 'askedBy'}', {
          'name': one['asked_by'] == null
              ? strings('legal.source.somebody')
              : named(one['asked_by']),
          'when': isolated(formatsOf(context).dateTime(one['asked_at'] as String?)),
        }),
      ].join('\n'),
      state: state == null || state['code'] == 'done'
          ? null
          : NewsMark(
              saidOf(strings, state) ?? '',
              news: state['code'] == 'stopped' ? News.watch : News.calm,
            ),
      goesOn: place != null,
      onTap: place == null
          ? null
          : () => openPage<void>(
              context,
              JurisdictionScreen(
                auth: desk.auth,
                filters: desk.filters,
                id: idOf(place['id']),
                walk: one['kind'] == 'walk' ? idOf(one['work_id']) : null,
              ),
            ),
    );
  }

  Widget _prefer(Strings strings) {
    String w(String key, [Map<String, Object?>? args]) =>
        strings('legal.lawSearch.company.$key', args);

    /// None chosen is all of them, which the server is told as nothing at all.
    List<String>? allOrThese(Object? chosen) => switch (picked(chosen)) {
      [] => null,
      final these => these,
    };

    return FormSheet(
      title: w('form', {'name': named(desk.entityName(strings))}),
      action: strings('app.save'),
      held: {
        'is_on': _wants['is_on'] == true,
        'may_pay': _wants['may_pay'] == true,
        for (final several in const ['topics', 'languages', 'left_out_places'])
          several: [for (final one in listOf(_wants[several])) '$one'],
      },
      asks: (_) => [
        FormAsk.yes('is_on', w('search')),
        FormAsk.yes('may_pay', w('pay')),
        pickAsk('topics', w('topics'), [
          for (final one in rowsOf(_meta['subjects']))
            ('${one['code']}', saidOf(strings, one) ?? '${one['code']}', null),
        ], hint: w('emptyIsAll')),
        pickAsk('languages', w('languages'), [
          for (final code in lawLanguages) (code, languageName(strings, code), null),
        ], hint: w('emptyIsAll')),
        pickAsk('left_out_places', w('leftOut'), choicesOfPlaces(strings, places)),
      ],
      send: (answers) => _api
          .prefer(entity, {
            'is_on': answers['is_on'] == true,
            'may_pay': answers['may_pay'] == true,
            'topics': allOrThese(answers['topics']),
            'languages': allOrThese(answers['languages']),
            'left_out_places': [for (final id in picked(answers['left_out_places'])) int.parse(id)],
          })
          .then((_) => true),
    );
  }

  Widget _ask(Strings strings) {
    String w(String key, [Map<String, Object?>? args]) =>
        strings('legal.lawSearch.company.$key', args);

    return FormSheet(
      title: w('ask'),
      action: w('ask'),
      body: w('askBody', {'name': named(desk.entityName(strings))}),
      asks: (_) => [
        FormAsk.choice(
          'jurisdiction_id',
          w('place'),
          choicesOfPlaces(strings, places),
          required: true,
        ),
        FormAsk.choice(
          'topic',
          strings('legal.place.subject'),
          choicesOfSubjects(strings, _meta['subjects']),
        ),
      ],
      send: (answers) => _api
          .askForCompany(entity, {
            ...filledIn(const ['topic'], answers),
            'jurisdiction_id': int.parse('${answers['jurisdiction_id']}'),
          })
          .then((_) => true),
    );
  }
}
