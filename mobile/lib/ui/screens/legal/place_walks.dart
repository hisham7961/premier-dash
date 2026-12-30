/// What the public bodies of a place publish: the sites they are read from, each time those were searched,
/// and what every search turned up, kept and left.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/law_search_repository.dart';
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
import 'compliance_pieces.dart' show FirstFew, LinkLine, RowTile, RowsCard, restOf;
import 'law_pieces.dart' show unlessGone;
import 'law_search_screen.dart';
import 'paper_pieces.dart';
import 'place_parts.dart';
import 'source_screen.dart';

/// How a search that is waited for stands, in the colour its state has everywhere in the center.
Color? searchTone(BuildContext context, Object? code) => switch (code) {
  'stopped' => PremierColors.of(context).warning,
  'waiting' || 'running' => PremierColors.of(context).info,
  _ => null,
};

class PlaceWalks extends StatefulWidget {
  const PlaceWalks({super.key, required this.desk, required this.place, this.walk});

  final Desk desk;

  /// The place, as its own page has it.
  final Json place;

  /// The search a link named, or null for the newest there is.
  final int? walk;

  @override
  State<PlaceWalks> createState() => _PlaceWalksState();
}

class _PlaceWalksState extends State<PlaceWalks> {
  late int? _chosen = widget.walk;

  /// How often somebody asked from here, so that the newest is looked for again.
  int _asked = 0;

  /// How many of the earlier ones are named.
  int _most = 10;

  int get _place => idOf(widget.place['id']);

  Future<Json> _load() async {
    final api = LawSearchRepository(widget.desk.auth.api);
    final asked = await api.walks(_place, most: _most);
    final newest = rowsOf(asked['data']).firstOrNull;
    final open = _chosen ?? (newest == null ? null : idOf(newest['id']));
    if (open == null) return asked;

    final walk = await unlessGone(() => api.walk(_place, open));

    return {...asked, 'open_id': open, 'open': ?walk};
  }

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    key: ValueKey((_chosen, _asked, _most)),
    title: Strings.of(context)('legal.lawSearch.walks.title'),
    load: _load,
    builder: (context, answer) {
      final open = mapOrNull(answer['open']);

      return Following(
        going: open?['is_under_way'] == true,
        child: _Card(
          desk: widget.desk,
          place: widget.place,
          answer: answer,
          isNamed: _chosen != null || _asked > 0,
          onOpen: (id) => setState(() => _chosen = id),
          onMore: () => setState(() {
            _chosen = answer['open_id'] as int?;
            _most = 100;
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
    required this.answer,
    required this.onOpen,
    required this.onMore,
    required this.onAsked,
    required this.isNamed,
  });

  final Desk desk;
  final Json place;
  final Json answer;

  /// Somebody chose the search that is open, or a link named it.
  final bool isNamed;
  final ValueChanged<int> onOpen;
  final VoidCallback onMore;
  final VoidCallback onAsked;

  static const _atFirst = 5;

  Json get _meta => mapOf(answer['meta']);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String w(String key, [Map<String, Object?>? args]) =>
        strings('legal.lawSearch.walks.$key', args);
    final small = Theme.of(context).textTheme.bodySmall;
    final walk = mapOrNull(answer['open']);
    final walks = rowsOf(answer['data']);
    final sites = _sites(walk);
    final earlier = [
      for (final one in walks)
        if (one['id'] != answer['open_id']) one,
    ];
    final over = walk != null && walk['is_under_way'] != true;
    final finds = [
      if (over)
        for (final state in const ['observed', 'known', 'refused'])
          for (final find in rowsOf(walk['finds']))
            if (mapOf(find['state'])['code'] == state) find,
    ];
    final mayAsk =
        _meta['may_ask'] == true &&
        rowsOf(_meta['sites']).isNotEmpty &&
        place['is_active'] == true &&
        !walks.any((one) => one['is_under_way'] == true);

    return PartOfPlace(
      name: w('title'),
      stands: walk == null
          ? (sites.isEmpty ? w('noSite') : w('never'))
          : together(strings, [_nameOf(context, strings, walk), saidOf(strings, walk['state'])]),
      act: mayAsk ? (w('ask'), () => _ask(context, strings)) : null,
      isOpen: isNamed || walk?['is_under_way'] == true,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          RowsCard(
            title: null,
            note: w('note'),
            most: 5,
            head: [if (sites.isNotEmpty) ProseText(w('sites'), style: small)],
            rows: [for (final site in sites) _site(context, strings, site)],
            empty: w('noSite'),
            foot: [
              if (sites.isEmpty)
                LinkLine(
                  w('nameSite'),
                  () => openPage<void>(
                    context,
                    LawSearchScreen(auth: desk.auth, filters: desk.filters),
                  ),
                ),
              if (sites.isNotEmpty && answer['open_id'] == null) ProseText(w('never')),
            ],
          ),
          if (answer['open_id'] != null)
            FirstFew(
              count: finds.length,
              most: _atFirst,
              builder: (context, shown, more) => RowsCard(
                title: walk == null ? w('gone') : _nameOf(context, strings, walk),
                head: [if (walk != null) ..._about(context, strings, walk)],
                rows: [
                  for (final (at, find) in finds.take(shown).indexed) ...[
                    if (at == 0 ||
                        mapOf(find['state'])['code'] != mapOf(finds[at - 1]['state'])['code'])
                      Padding(
                        padding: const EdgeInsets.fromLTRB(16, 10, 16, 8),
                        child: Semantics(
                          header: true,
                          child: ProseText(w('${mapOf(find['state'])['code']}'), style: small),
                        ),
                      ),
                    _find(context, strings, find),
                  ],
                ],
                // Where no site was read there is nothing to say of what they hold, and why stands above.
                empty: over && _count(walk, 'sites_known') > _count(walk, 'sites_not_read')
                    ? w('nothing')
                    : null,
                foot: [
                  ...more,
                  if (earlier.isNotEmpty) ...[
                    ProseText(w('earlier'), style: small),
                    for (final one in earlier)
                      LinkLine(
                        _nameOf(context, strings, one),
                        () => onOpen(idOf(one['id'])),
                        below: one['is_under_way'] == true
                            ? null
                            : ProseText(
                                together(strings, [
                                  w('counts', {
                                    'observed': _number(context, one['observed']),
                                    'refused': _number(context, one['refused']),
                                  }),
                                  ..._notWhole(context, strings, one),
                                ]),
                                style: small,
                              ),
                      ),
                    ...restOf(
                      context,
                      shown: walks.length,
                      total: (_meta['total'] as num?)?.toInt() ?? 0,
                      onMore: onMore,
                    ),
                  ],
                ],
              ),
            ),
        ],
      ),
    );
  }

  static int _count(Json one, String name) => (one[name] as num?)?.toInt() ?? 0;

  String _number(BuildContext context, Object? value) =>
      isolated(formatsOf(context).count((value as num?)?.toInt() ?? 0));

  String _nameOf(BuildContext context, Strings strings, Json one) => together(strings, [
    saidOf(strings, one['topic_name']) ?? strings('legal.lawSearch.walks.everySubject'),
    isolated(formatsOf(context).date(one['asked_at'] as String?)),
  ]);

  /// The sites as they are known now, each with how it went in the search that is open.
  List<Json> _sites(Json? walk) {
    final read = {for (final one in rowsOf(walk?['sites'])) '${one['host']}': one};

    return [
      for (final site in rowsOf(_meta['sites'])) {...site, ...?read.remove('${site['host']}')},
      ...read.values,
    ];
  }

  Widget _site(BuildContext context, Strings strings, Json site) {
    final pages = _count(site, 'pages');

    return RowTile(
      title: isolated('${site['host']}'),
      lines: [
        saidOf(strings, site['known_by']),
        if (mapOrNull(site['not_read']) case final why?)
          strings('legal.lawSearch.walks.siteNotRead', {'why': saidOf(strings, why)})
        else if (pages > 0)
          strings.plural('legal.lawSearch.walks.sitePages', pages),
      ],
    );
  }

  /// What a search did not come to, which its state alone does not say.
  List<String> _notWhole(BuildContext context, Strings strings, Json walk) {
    final known = _count(walk, 'sites_known');

    return [
      if (_count(walk, 'sites_not_read') > 0)
        strings.plural('legal.lawSearch.walks.sitesNotRead', known, {
          'n': _number(context, walk['sites_not_read']),
          'of': _number(context, known),
        }),
      if (_count(walk, 'lists_not_read') case final maps when maps > 0)
        strings.plural('legal.lawSearch.walks.listsNotRead', maps),
      if (_count(walk, 'left_over') case final left when left > 0)
        strings.plural('legal.lawSearch.walks.leftOver', left),
    ];
  }

  /// Why it began, how much it read, and what it did not come to.
  List<Widget> _about(BuildContext context, Strings strings, Json walk) {
    final small = Theme.of(context).textTheme.bodySmall;
    String w(String key, [Map<String, Object?>? args]) =>
        strings('legal.lawSearch.walks.$key', args);
    final state = mapOf(walk['state']);
    final cause = mapOf(walk['cause']);
    final going = walk['is_under_way'] == true;

    return [
      Align(
        alignment: AlignmentDirectional.centerStart,
        child: StatusChip(saidOf(strings, state) ?? '', tone: searchTone(context, state['code'])),
      ),
      ProseText(
        w(walk['asked_by'] == null ? 'began' : 'beganBy', {
          'cause': saidOf(strings, cause),
          'name': named(walk['asked_by']),
          'when': isolated(formatsOf(context).dateTime(walk['asked_at'] as String?)),
        }),
        style: small,
      ),
      // What a company's search used is on its own account, and is not a search that read nothing.
      if (cause['code'] == 'company')
        ProseText(w('onCompany'), style: small)
      else if (!going)
        ProseText(
          together(strings, [
            strings.plural('legal.lawSearch.walks.pages', _count(walk, 'pages')),
            strings.plural('legal.lawSearch.walks.searches', _count(walk, 'searches')),
          ]),
          style: small,
        ),
      if (mapOrNull(walk['why']) case final why?) ProseText(saidOf(strings, why) ?? ''),
      if (going)
        ProseText(w('underWay'))
      else
        for (final line in _notWhole(context, strings, walk)) ProseText(line),
    ];
  }

  Widget _find(BuildContext context, Strings strings, Json find) {
    final source = mapOrNull(find['source']);
    final state = mapOf(find['state'])['code'];

    return RowTile(
      title: isolated(nameOf(strings, source) ?? '${find['title'] ?? find['host'] ?? ''}'),
      lines: [
        saidOf(strings, find['how']),
        if (state == 'known') saidOf(strings, source?['review_state']),
        if (mapOrNull(find['why']) case final why?) saidOf(strings, why),
      ],
      onTap: source == null
          ? null
          : () => openPage<void>(context, SourceScreen(desk: desk, id: idOf(source['id']))),
      children: [
        Text(
          '${find['address'] ?? ''}',
          textDirection: TextDirection.ltr,
          style: Theme.of(context).textTheme.bodySmall,
        ),
      ],
    );
  }

  Future<void> _ask(BuildContext context, Strings strings) async {
    String w(String key) => strings('legal.lawSearch.walks.$key');
    final asked = await showSheet<Object>(
      context,
      FormSheet(
        title: w('ask'),
        action: w('ask'),
        body: w('askBody'),
        asks: (_) => [
          FormAsk.choice(
            'topic',
            strings('legal.place.subject'),
            choicesOfSubjects(strings, _meta['subjects']),
          ),
        ],
        send: (answers) =>
            LawSearchRepository(desk.auth.api)
                .askForWalk(idOf(place['id']), filledIn(const ['topic'], answers))
                .then((_) => true),
      ),
    );
    if (asked != null) onAsked();
  }
}

/// The subjects a search can be narrowed to. None chosen is all of them, and the first choice says so.
List<(String, String, String?)> choicesOfSubjects(Strings strings, Object? subjects) => [
  ('', strings('legal.lawSearch.walks.everySubject'), null),
  for (final one in rowsOf(subjects))
    ('${one['code']}', saidOf(strings, one) ?? '${one['code']}', null),
];
