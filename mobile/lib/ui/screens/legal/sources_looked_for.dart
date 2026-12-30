/// Where the law of a place is published, as far as a search of the web could tell: the pages and the
/// bodies it brought up, one subject at a time, and what somebody made of each.
///
/// All of them are proposals. Nobody has opened one here, the name and the kind are a model's words,
/// and a page is read only once a person has made a source of it, accepted that and allowed its site.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/places_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'audit_pieces.dart' show Following;
import 'choosing.dart' show AskSheet;
import 'common_asks.dart' show Asking;
import 'compliance_pieces.dart' show FirstFew, LinkLine, RowTile, RowsCard, restOf;
import 'duty_pieces.dart' show LoadedSheet;
import 'form_asks.dart' show bothAsks;
import 'legal_modules.dart';
import 'paper_pieces.dart';
import 'place_parts.dart';
import 'source_pieces.dart';
import 'source_screen.dart';

class SourcesLookedFor extends StatefulWidget {
  const SourcesLookedFor({super.key, required this.desk, required this.place, required this.kinds});

  final Desk desk;

  /// The place, as its own page has it.
  final Json place;

  /// What an authority can be, for the form that enters one.
  final Object? kinds;

  @override
  State<SourcesLookedFor> createState() => _SourcesLookedForState();
}

class _SourcesLookedForState extends State<SourcesLookedFor> {
  /// The search somebody opened, or null for the newest there is.
  int? _chosen;

  /// How often somebody asked from here, so that the newest is looked for again.
  int _asked = 0;

  /// How many of the earlier ones are named.
  int _most = 10;

  int get _place => idOf(widget.place['id']);

  Future<Json> _load() async {
    final places = PlacesRepository(widget.desk.auth.api);
    final asked = await places.searches(_place, most: _most);
    final newest = rowsOf(asked['data']).firstOrNull;
    final open = _chosen ?? (newest == null ? null : idOf(newest['id']));

    return {...asked, if (open != null) 'open': mapOf((await places.search(_place, open))['data'])};
  }

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    key: ValueKey((_chosen, _asked, _most)),
    title: Strings.of(context)('legal.lookedFor.title'),
    load: _load,
    builder: (context, answer) {
      final open = mapOrNull(answer['open']);
      // Somebody who can neither ask nor read what was asked has nothing to see here.
      if (open == null && !widget.desk.keepsSources) return const SizedBox.shrink();

      return Following(
        going: open?['is_under_way'] == true,
        child: _Card(
          desk: widget.desk,
          place: widget.place,
          kinds: widget.kinds,
          offer: mapOf(answer['meta']),
          open: open,
          others: [
            for (final one in rowsOf(answer['data']))
              if (one['id'] != open?['id']) one,
          ],
          onOpen: (id) => setState(() => _chosen = id),
          onMore: () => setState(() {
            _chosen = open == null ? null : idOf(open['id']);
            _most = 200;
          }),
          onAsked: () => setState(() {
            _chosen = null;
            _asked++;
          }),
        ),
      );
    },
  );
}

class _Card extends StatelessWidget {
  const _Card({
    required this.desk,
    required this.place,
    required this.kinds,
    required this.offer,
    required this.open,
    required this.others,
    required this.onOpen,
    required this.onMore,
    required this.onAsked,
  });

  final Desk desk;
  final Json place;
  final Object? kinds;

  /// Whether the web can be searched here, what is missing where it cannot, and on which subjects.
  final Json offer;

  /// What came of the one that is open.
  final Json? open;
  final List<Json> others;
  final ValueChanged<int> onOpen;
  final VoidCallback onMore;
  final VoidCallback onAsked;

  static const _atFirst = 5;

  int get _id => idOf(place['id']);

  PlacesRepository get _places => PlacesRepository(desk.auth.api);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String w(String key, [Map<String, Object?>? args]) => strings('legal.lookedFor.$key', args);
    final small = Theme.of(context).textTheme.bodySmall;
    final missing = rowsOf(offer['missing']);
    final mayAsk = offer['may_ask'] == true && missing.isEmpty;
    final search = open;
    final over = search != null && search['is_under_way'] != true;
    final finds = over ? rowsOf(search['finds']) : const <Json>[];

    return PartOfPlace(
      name: w('title'),
      stands: search == null
          ? (mayAsk ? w('never') : null)
          : together(strings, [
              _nameOf(context, strings, search),
              saidOf(strings, search['state']),
            ]),
      act: desk.keepsSources && mayAsk ? (w('ask'), () => _ask(context, strings)) : null,
      isOpen:
          search?['is_under_way'] == true ||
          finds.any((find) => mapOf(find['state'])['code'] == 'proposed'),
      child: FirstFew(
        count: finds.length,
        most: _atFirst,
        builder: (context, shown, more) => RowsCard(
          title: null,
          note: w('note'),
          head: [
            // Why the web cannot be searched, and who can change that, to whoever would be the one to ask.
            if (desk.keepsSources && !mayAsk) ...[
              ProseText(
                offer['may_ask'] != true
                    ? w('notYours')
                    : [
                        for (final one in missing) ?saidOf(strings, one),
                        if (saidOf(strings, mapOf(offer['needs'])['who']) case final who?)
                          strings('legal.needs.who', {'who': who}),
                        w('byHand'),
                      ].join(' '),
              ),
              LinkLine(strings('legal.place.toSources'), () {
                final view = desk.filters.legal;
                view.setView(place: _id, activity: view.activity, asOf: view.asOf);
                openPage<void>(context, LegalModule.sources.screen(desk.auth, desk.filters));
              }),
            ],
            if (search != null) ..._about(context, strings, search),
          ],
          rows: [
            for (final (at, find) in finds.take(shown).indexed) ...[
              // The pages come first, and then the bodies behind them.
              if (at == 0 || find['what'] != finds[at - 1]['what'])
                Padding(
                  padding: const EdgeInsets.fromLTRB(16, 10, 16, 8),
                  child: Semantics(
                    header: true,
                    child: Text(w(find['what'] == 'source' ? 'pages' : 'bodies'), style: small),
                  ),
                ),
              _find(context, strings, mapOf(search), find),
            ],
          ],
          empty: search == null
              ? (mayAsk ? w('never') : null)
              : over && mapOf(search['state'])['code'] == 'done'
              ? w('none')
              : null,
          foot: [
            ...more,
            if (over)
              for (final line in _notes(strings, search)) ProseText(line, style: small),
            if (others.isNotEmpty) ...[
              ProseText(w('others'), style: small),
              for (final one in others)
                LinkLine(
                  _nameOf(context, strings, one),
                  () => onOpen(idOf(one['id'])),
                  below: switch ((one['waiting'] as num?)?.toInt() ?? 0) {
                    0 => null,
                    final n => ProseText(
                      strings.plural('legal.lookedFor.waiting', n),
                      style: small,
                    ),
                  },
                ),
              ...restOf(
                context,
                shown: others.length + 1,
                total: (offer['total'] as num?)?.toInt() ?? 0,
                onMore: onMore,
              ),
            ],
          ],
        ),
      ),
    );
  }

  String _nameOf(BuildContext context, Strings strings, Json one) => together(strings, [
    saidOf(strings, one['topic_name']),
    if (one['language'] case final String code) languageName(strings, code),
    isolated(formatsOf(context).date(one['asked_at'] as String?)),
  ]);

  /// Which subject, who asked or paid for it and how it went.
  List<Widget> _about(BuildContext context, Strings strings, Json search) {
    final text = Theme.of(context).textTheme;
    final colors = PremierColors.of(context);
    final state = mapOf(search['state']);
    final officer = search['begun_by_officer'] == true;

    return [
      ProseText(
        _nameOf(context, strings, search),
        style: text.titleMedium?.copyWith(fontSize: TypeStep.two),
      ),
      Align(
        alignment: AlignmentDirectional.centerStart,
        child: StatusChip(
          saidOf(strings, state) ?? '',
          tone: switch (state['code']) {
            'stopped' => colors.warning,
            'waiting' || 'running' => colors.info,
            _ => null,
          },
        ),
      ),
      ProseText(
        strings('legal.lookedFor.${officer ? 'byOfficer' : 'asked'}', {
          'name': named(search['asked_by'] ?? strings('legal.drafting.somebody')),
          'when': isolated(formatsOf(context).dateTime(search['asked_at'] as String?)),
        }),
        style: text.bodySmall,
      ),
      if (mapOrNull(search['why']) case final why?) ProseText(saidOf(strings, why) ?? ''),
      if (search['is_under_way'] == true) ProseText(strings('legal.lookedFor.underWay')),
    ];
  }

  // ─── What turned up ───

  String _called(Strings strings, Json find) =>
      nameOf(strings, find) ?? '${find['title'] ?? find['host']}';

  String _byAndWhen(BuildContext context, Strings strings, String key, Object? by, Object? at) =>
      strings('legal.lookedFor.$key', {
        'name': by == null ? strings('legal.source.somebody') : named(by),
        'when': isolated(formatsOf(context).dateTime(at as String?)),
      });

  Widget _find(BuildContext context, Strings strings, Json search, Json find) {
    String w(String key, [Map<String, Object?>? args]) => strings('legal.lookedFor.$key', args);
    final small = Theme.of(context).textTheme.bodySmall;
    final colors = PremierColors.of(context);
    final state = mapOf(find['state']);
    final code = state['code'];
    final called = _called(strings, find);
    final before = mapOrNull(find['set_aside_before']);
    // What this place has on record of it already: what was made of it, or the same page entered by hand.
    final became = mapOrNull(find['became']);
    final known = became ?? mapOrNull(find['on_record']);
    final isPage = find['what'] == 'source';
    final isOpen = code == 'proposed' || code == 'removed';

    return RowTile(
      title: isolated(called),
      chips: [
        StatusChip(
          saidOf(strings, state) ?? '',
          tone: switch (code) {
            'proposed' => colors.info,
            'taken_up' => colors.positive,
            _ => null,
          },
        ),
      ],
      lines: [
        saidOf(strings, find['kind']) ?? (isPage ? w('unnamed') : null),
        if (find['title'] case final String title when title != called)
          w('titled', {'title': named(title)}),
        if (before != null) ...[
          _byAndWhen(context, strings, 'before', before['by'], before['at']),
          if (before['note'] case final String note) isolated(note),
        ],
        if (find['decided_at'] case final at?)
          _byAndWhen(
            context,
            strings,
            code == 'set_aside' ? 'asideBy' : 'enteredBy',
            find['decided_by'],
            at,
          ),
      ],
      children: [
        if (find['note'] case final String note) QuoteText(note),
        // An address is held to be copied, and runs from left to right in either language.
        Directionality(
          textDirection: TextDirection.ltr,
          child: SelectableText('${find['address']}', style: small),
        ),
        if (known != null)
          LinkText(
            w(became != null ? 'became' : 'onRecord', {'name': named(nameOf(strings, known))}),
            onTap: isPage
                ? () => openPage<void>(context, SourceScreen(desk: desk, id: idOf(known['id'])))
                : null,
          ),
        if (desk.keepsSources && (isOpen || code == 'set_aside'))
          ActRow(
            [
              if (isOpen && known == null)
                RecordAct.asking(
                  w(isPage ? 'makeSource' : 'makeAuthority'),
                  () => isPage
                      ? _sourceSheet(strings, search, find)
                      : _authoritySheet(context, strings, find),
                ),
              if (isOpen)
                RecordAct.asking(
                  w('setAside'),
                  () => FormSheet(
                    title: w('asideOf', {'name': named(called)}),
                    action: w('setAside'),
                    asks: (_) => [
                      FormAsk.words('note', w('asideWhy'), hint: w('asideWhyHint'), lines: 3),
                    ],
                    send: (answers) => _decide(search, find, {
                      'state': 'set_aside',
                      ...filledIn(const ['note'], answers),
                    }),
                  ),
                  quiet: true,
                )
              else
                RecordAct(
                  w('putBack'),
                  () => _decide(search, find, const {'state': 'proposed'}),
                  quiet: true,
                ),
            ],
            done: (answer) async {
              if (answer is String) sayDone(context, answer);
              // What was entered stands elsewhere on the page too.
              if (context.mounted) await SectionedPage.refresh(context);
            },
          ),
      ],
    );
  }

  Future<Object?> _decide(Json search, Json find, Json body) =>
      _places.decideOnFind(_id, idOf(search['id']), idOf(find['id']), body).then((_) => true);

  Widget _sourceSheet(Strings strings, Json search, Json find) => LoadedSheet<(Json, List<Json>)>(
    load: () => (desk.law.sources({'jurisdiction_id': '$_id'}), _places.authorities()).wait,
    builder: (context, known) {
      final worded = mapOf(mapOf(known.$1['meta'])['worded']);
      List<FormAsk> asks(Json answers) => sourceAsks(strings, worded, [place], known.$2, answers);

      return FormSheet(
        title: strings('legal.lookedFor.makeSource'),
        body: strings('legal.lookedFor.makeSourceBody'),
        action: strings('legal.source.add'),
        held: {
          ...heldFromFind(find),
          'kind': mapOf(find['kind'])['code'],
          'url': find['address'],
          'jurisdiction_id': '$_id',
          'original_language': search['language'],
        },
        asks: asks,
        settle: settleSource,
        send: (answers) async {
          final names = asks(answers).map((ask) => ask.name);
          await desk.law.add({
            ...sourceBody(filledIn(names, answers), [place]),
            'found': find['id'],
          });

          return strings('legal.lookedFor.sourceMade');
        },
      );
    },
  );

  Widget _authoritySheet(BuildContext context, Strings strings, Json find) {
    final asking = Asking(context, desk.auth);

    return AskSheet(
      title: strings('legal.lookedFor.makeAuthority'),
      body: strings('legal.lookedFor.makeAuthorityBody'),
      action: strings('legal.place.addAuthority'),
      held: {
        ...heldFromFind(find),
        'kind': mapOf(find['kind'])['code'],
        'website': find['address'],
      },
      asks: (answers) => authorityAsks(asking, kinds, answers),
      send: (body) => _places
          .addAuthority(_id, {...body, 'found': find['id']})
          .then((_) => strings('app.saved')),
    );
  }

  /// What was thrown away, how much of it, and which model did the searching.
  List<String> _notes(Strings strings, Json search) => [
    for (final one in rowsOf(search['not_kept']))
      strings.plural('legal.lookedFor.notKept', (one['count'] as num?)?.toInt() ?? 0, {
        'why': saidOf(strings, one),
      }),
    if (search['model'] case final String model)
      strings('legal.lookedFor.model', {'model': named(model)}),
  ];

  Future<void> _ask(BuildContext context, Strings strings) async {
    String w(String key) => strings('legal.lookedFor.$key');
    final asked = await showSheet<Object>(
      context,
      FormSheet(
        title: w('ask'),
        action: w('askIt'),
        body: w('askBody'),
        asks: (_) => [
          FormAsk.choice('topic', strings('legal.place.subject'), [
            for (final one in rowsOf(offer['subjects']))
              ('${one['code']}', saidOf(strings, one) ?? '${one['code']}', null),
          ], required: true),
          FormAsk.choice('language', w('language'), [
            for (final code in lawLanguages) (code, languageName(strings, code), null),
          ], hint: w('anyLanguage')),
        ],
        send: (answers) =>
            _places.askForSources(_id, filledIn(const ['topic', 'language'], answers)),
      ),
    );
    if (asked != null) onAsked();
  }
}

/// The form that enters an authority of a place, given what was answered so far. [kinds] is what one
/// can be. Where in a text it is named is asked for once a text is chosen.
List<FormAsk> authorityAsks(Asking asking, Object? kinds, Json answers) {
  final strings = asking.strings;
  String w(String key) => strings('legal.place.$key');

  return [
    ...bothAsks(strings, 'name', w('authorityName'), required: true),
    FormAsk.choice('kind', w('authorityKind'), choicesOf(strings, kinds), required: true),
    FormAsk.words('code', w('code'), hint: w('authorityCodeHint'), required: true),
    FormAsk.words('website', w('website')),
    asking.acceptedText('legal_source_version_id', label: w('knownFrom')),
    if (answers['legal_source_version_id'] != null)
      FormAsk.words('source_locator', w('whereInText'), hint: w('whereInTextHint')),
    FormAsk.words('notes', w('notes'), lines: 3),
  ];
}
