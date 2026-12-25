/// Who competes with the company, how close each is to it, and what weighed a lot at them lately.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show PickField, picked;
import '../parts/asking.dart';
import '../parts/listing.dart';
import '../parts/said.dart';
import '../strategy_page.dart';
import 'rival_words.dart';

class RivalsScreen extends StatefulWidget {
  const RivalsScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  @override
  State<RivalsScreen> createState() => _RivalsScreenState();
}

class _RivalsScreenState extends State<RivalsScreen> {
  late final _link = LinkStart(widget.at);

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.rivals',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) => [
      _Directory(
        RivalReader(auth: widget.auth, filters: widget.filters, subject: subject),
        start: _link.of(subject),
      ),
    ],
  );
}

class _Directory extends StatefulWidget {
  const _Directory(this.reader, {required this.start});

  final RivalReader reader;
  final Map<String, String> start;

  @override
  State<_Directory> createState() => _DirectoryState();
}

class _DirectoryState extends State<_Directory> {
  /// What the company does not know of itself yet, as the list that is in view says it.
  final _gaps = ValueNotifier<Object?>(null);

  RivalReader get _reader => widget.reader;

  @override
  void dispose() {
    _gaps.dispose();
    super.dispose();
  }

  Future<Json> _ask(Map<String, String> filters, int page) async {
    final answer = await _reader.repository.rivals(filters, page);
    if (mounted) _gaps.value = mapOf(mapOf(answer['meta'])['readiness'])['gaps'];

    return answer;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        rivalSays(context, 'directory.$key', args);
    final compare = _reader.tap(context, '/strategy/comparisons');
    final changes = _reader.tap(context, '/strategy/changes');
    final profile = _reader.tap(context, '/strategy/knowledge');

    return PartsBelow([
      ListNote(t('subtitle')),
      if (_reader.mayManage) ActBar(first: _naming(context)),
      _Lately(_reader),
      CenterList(
        title: t('title'),
        search: t('search'),
        start: {...widget.start, 'q': ?widget.start['words']},
        isNarrowed: _reader.subject.isNarrowed,
        ask: _ask,
        opening: Opening('state', all: 'all', said: t('live')),
        filters: [
          FormAsk.choice('state', t('state'), [
            ...choicesOf(strings, 'states', ['suggested', 'confirmed', 'excluded', 'rejected']),
            ('all', strings('app.all'), null),
          ]),
          FormAsk.choice(
            'kind',
            t('columns.kind'),
            choicesOf(strings, 'kinds', ['direct', 'indirect', 'aspirational', 'open']),
          ),
        ],
        none: (_, {required isNarrowed}) =>
            isNarrowed ? strings('strategy.parts.region.narrowed') : t('none'),
        notes: (answer) => [
          if (mapOf(answer['meta'])['withheld'] == true) strings('strategy.parts.region.withheld'),
        ],
        row: (one) => _Rival(one, reader: _reader),
      ),
      ValueListenableBuilder(
        valueListenable: _gaps,
        builder: (context, gaps, _) => listOf(gaps).isEmpty
            ? const SizedBox.shrink()
            : NoteBox(
                title: t('gaps', {'n': countOf(context, listOf(gaps).length)}),
                lines: [t('gapsNote'), ...sentencesOf(strings, gaps)],
                action: profile == null ? null : LinkLine(t('toProfile'), profile),
              ),
      ),
      if (compare != null) LinkLine(rivalSays(context, 'pages.comparisons'), compare),
      if (changes != null) LinkLine(rivalSays(context, 'pages.changes'), changes),
    ]);
  }

  PageAct _naming(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => rivalSays(context, 'directory.$key');
    String ask(String key) => rivalSays(context, 'forms.$key');

    return actAsking(
      t('name'),
      body: t('nameNote'),
      done: t('named'),
      asks: (answers) => [
        FormAsk.words('name', ask('name'), required: true),
        FormAsk.words('name_ar', strings('strategy.know.form.nameAr')),
        FormAsk.words('address', ask('address'), hint: ask('hints.address')),
        FormAsk.own(
          'markets',
          ask('markets'),
          (value, onChanged, error) => PickField(
            label: ask('markets'),
            choices: [
              for (final MapEntry(key: code, value: name) in countriesOf(strings).entries)
                (code, name, null),
            ],
            chosen: picked(value),
            onChanged: onChanged,
            error: error,
          ),
        ),
        ...kindAsked(context, answers),
        FormAsk.words('scope', ask('scope'), hint: ask('hints.scope')),
      ],
      send: (said) =>
          _reader.repository.name(said['kind'] == null ? ({...said}..remove('because')) : said),
      then: (page, answer) =>
          _reader.tap(page, '/strategy/competitors/${mapOf(answer)['id']}')?.call(),
    );
  }
}

/// The three changes at them that weighed most lately. Every other one stands on the page of the changes.
class _Lately extends StatelessWidget {
  const _Lately(this.reader);

  final RivalReader reader;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    rows: 3,
    panel: true,
    load: () => reader.repository.changes(const {'weight': 'material', 'per_page': '3'}, 1),
    builder: (context, answer) => RowsCard(
      title: rivalSays(context, 'directory.news'),
      empty: rivalSays(context, 'directory.noNews'),
      rows: [
        for (final one in rowsOf(answer['data']).take(3))
          RowTile(
            title: sentenceOf(Strings.of(context), one['said']) ?? '',
            lines: [
              rivalSays(context, 'changes.seenOn', {'day': dayOf(context, one['seen_on'])}),
            ],
            onTap: reader.tap(context, '/strategy/changes?change=${one['id']}'),
          ),
      ],
    ),
  );
}

/// Which kind of competitor they are, and why once one is named.
List<FormAsk> kindAsked(BuildContext context, Json answers) {
  String ask(String key) => rivalSays(context, 'forms.$key');

  return [
    FormAsk.choice(
      'kind',
      ask('kind'),
      choicesOf(Strings.of(context), 'kinds', ['direct', 'indirect', 'aspirational']),
      hint: ask('hints.kind'),
    ),
    if ('${answers['kind'] ?? ''}'.isNotEmpty)
      FormAsk.words('because', ask('kindBecause'), required: true, lines: 3),
  ];
}

class _Rival extends StatelessWidget {
  const _Rival(this.one, {required this.reader});

  final Json one;
  final RivalReader reader;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        rivalSays(context, 'directory.$key', args);
    String line(String key, String value) =>
        strings('strategy.know.says.figure', {'name': t('columns.$key'), 'value': value});
    final fit = mapOf(one['fit']);
    final close = pointsText(strings, fit['value']);
    final (pages, notRead) = (shareOf(one['pages']), shareOf(one['pages_not_read']));
    final changes = shareOf(one['material_changes']);
    final markets = [
      for (final code in listOf(one['markets'])) countryName(strings, code) ?? '$code',
    ];

    return RowTile(
      title: isolated(inLanguage(strings, one['name'], one['name_ar']) ?? ''),
      chips: [
        if (mapOf(one['state'])['value'] != 'confirmed')
          codedChip(context, one['state'], signalOfRival),
      ],
      lines: [
        if (one['domain'] case final String domain) isolated(domain),
        codedOf(strings, one['kind']),
        if (mapOrNull(one['our_company']) case final ours?)
          rivalSays(context, 'standing.ourCompany', {
            'name': isolated(inLanguage(strings, ours['name'], ours['name_ar']) ?? ''),
          }),
        line(
          'fit',
          close == null
              ? t('noFit')
              : t('fit', {
                  'value': close,
                  'share': shareText(fit['coverage']) ?? strings('strategy.parts.notKnown'),
                }),
        ),
        // One engine works out both. A kind that somebody said is no answer of it.
        sentenceOf(strings, fit['out_of_date'] ?? workedKindOfBefore(mapOf(one['kind']))),
        line(
          'markets',
          markets.isEmpty ? strings('strategy.parts.notKnown') : formatsOf(context).list(markets),
        ),
        line('items', countOf(context, one['items'])),
        line('changes', changes == 0 ? t('noChange') : countOf(context, changes)),
        line(
          'read',
          dayOf(context, one['last_read_at']) ?? t((pages ?? 0) > 0 ? 'neverRead' : 'noPage'),
        ),
        if ((notRead ?? 0) > 0)
          t('notRead', {'n': countOf(context, notRead), 'of': countOf(context, pages)}),
      ],
      onTap: reader.tap(context, '/strategy/competitors/${one['id']}'),
    );
  }
}
