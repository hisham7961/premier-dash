/// What one company wants looked for on its own account, and what was asked for on it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/law_search_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show RowTile;
import 'form_asks.dart' show pickAsk, picked;
import 'jurisdiction_screen.dart';
import 'law_search_screen.dart' show choicesOfPlaces, placesOnRecord;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'place_walks.dart' show choicesOfSubjects, searchTone;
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

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    String w(String key, [Map<String, Object?>? args]) =>
        strings('legal.lawSearch.company.$key', args);
    final subjects = {for (final one in rowsOf(_meta['subjects'])) one['code']: one};
    final known = {for (final place in places) idOf(place['id']): place};

    String listed(List<String?> ones, String all) =>
        ones.isEmpty ? w(all) : together(strings, ones);

    final wanted = [
      ('search', w(_wants['is_on'] == true ? 'yes' : 'no')),
      ('pay', w(_wants['may_pay'] == true ? 'payYes' : 'payNo')),
      (
        'topics',
        listed([
          for (final code in listOf(_wants['topics'])) saidOf(strings, subjects[code]) ?? '$code',
        ], 'everyTopic'),
      ),
      (
        'languages',
        listed([
          for (final code in listOf(_wants['languages'])) languageName(strings, code),
        ], 'everyLanguage'),
      ),
      (
        'leftOut',
        listed([
          for (final id in listOf(_wants['left_out_places']))
            isolated(nameOf(strings, known[idOf(id)]) ?? '$id'),
        ], 'noneLeftOut'),
      ),
      if (_wants['updated_by'] != null)
        (
          'changed',
          w('changedBy', {
            'name': named(_wants['updated_by']),
            'when': isolated(formatsOf(context).dateTime(_wants['updated_at'] as String?)),
          }),
        ),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Panel(
          title: desk.entityName(strings),
          note: w('note'),
          rows: [
            for (final (label, value) in wanted)
              PanelRow(
                children: [
                  Text(w(label), style: text.bodySmall),
                  ProseText(value, style: text.bodyLarge),
                ],
              ),
          ],
          foot: ActRow([
            if (_meta['may_ask'] == true && _wants['is_on'] == true)
              RecordAct.asking(w('ask'), () => _ask(strings)),
            if (_meta['may_change'] == true)
              RecordAct.asking(w('change'), () => _prefer(strings), quiet: true),
          ], done: (_) => SectionedPage.refresh(context)),
        ),
        Card(
          clipBehavior: Clip.antiAlias,
          child: PagedRows(
            first: {'data': mapOf(answer['data'])['asked_for'], 'meta': _meta},
            page: (page) async {
              final next = await _api.ofCompany(entity, page: page);

              return {'data': mapOf(next['data'])['asked_for'], 'meta': next['meta']};
            },
            head: (_) => Padding(
              padding: const EdgeInsets.fromLTRB(16, 14, 16, 10),
              child: Semantics(header: true, child: Text(w('asked'), style: text.titleMedium)),
            ),
            row: (one) => _errand(context, strings, one),
            empty: ProseText(w('nothingAsked')),
          ),
        ),
      ],
    );
  }

  Widget _errand(BuildContext context, Strings strings, Json one) {
    final state = mapOrNull(one['state']);
    final place = mapOrNull(one['jurisdiction']);

    return RowTile(
      title: together(strings, [
        if (place != null) isolated(nameOf(strings, place) ?? ''),
        saidOf(strings, one['topic_name']),
      ]),
      chips: [
        if (state != null)
          StatusChip(saidOf(strings, state) ?? '', tone: searchTone(context, state['code'])),
      ],
      lines: [
        strings('legal.lawSearch.company.kinds.${one['kind']}'),
        strings('legal.lawSearch.company.${one['by_officer'] == true ? 'byOfficer' : 'askedBy'}', {
          'name': one['asked_by'] == null
              ? strings('legal.source.somebody')
              : named(one['asked_by']),
          'when': isolated(formatsOf(context).dateTime(one['asked_at'] as String?)),
        }),
      ],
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
