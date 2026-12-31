/// The registers of a company: its brands, what it sells, and the addresses and names it is found by.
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
import '../../legal/paper_pieces.dart' show QuoteText;
import '../../../kit/kit.dart';
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/statement.dart';
import '../parts/words.dart';
import 'brands_drawn.dart';
import 'know_parts.dart';
import 'know_words.dart';

/// Those in use and those that wait for an answer.
const _alive = 'alive';

/// A list of one register: searched, narrowed, and several of its rows decided at once.
class _Register extends StatelessWidget {
  const _Register({
    super.key,
    required this.desk,
    required this.register,
    required this.title,
    required this.said,
    required this.start,
    required this.filters,
    required this.row,
    this.together,
    this.onFirst,
  });

  /// Told what the first page holds, for what leads the page speaks of it as well.
  final void Function(List<Json> rows)? onFirst;
  final KnowDesk desk;
  final String register;
  final String title;

  /// Where its words stand: `brands`, `offers`, `assets`.
  final String said;
  final Map<String, String> start;
  final List<FormAsk> filters;
  final Widget Function(Json row) row;
  final Widget? Function(
    List<Json> rows,
    Map<String, String> filters,
    Widget Function(Json row) drawn,
  )?
  together;

  @override
  Widget build(BuildContext context) {
    String t(String key) => desk.strings('strategy.know.$said.$key');

    return Chosen(
      desk: desk,
      register: register,
      builder: (context, head, ticked) => CenterList(
        title: title,
        search: t('search'),
        isNarrowed: desk.subject.isNarrowed,
        // What was refused or put away is no part of the register anybody works with. All of it is there
        // once that is taken away, and the server is told so: asked for no state, it leaves those out.
        start: {'state': _alive, ...start},
        opening: Opening('state', value: _alive, said: t(_alive)),
        ask: (filters, page) async {
          final answer = await desk.repository.list(register, {
            ...filters,
            'state': filters['state'] ?? 'all',
          }, page);
          if (page == 1) onFirst?.call(rowsOf(answer['data']));

          return answer;
        },
        filters: [
          FormAsk.choice('state', t('state'), [
            (_alive, t(_alive), null),
            ...desk.words.optionsOf('states'),
          ]),
          ...filters,
        ],
        // How they are grouped leaves nothing out, and the state it opens on is nobody's choice.
        none: (filters, {required isNarrowed}) => t(
          desk.subject.isNarrowed ||
                  filters.entries.any((one) => one.key != 'by' && one.value != _alive)
              ? 'noneSo'
              : 'none',
        ),
        head: (rows, _) => head(rows),
        row: (one) => ticked(one, row(one)),
        together: together == null
            ? null
            : (rows, filters) => together!(rows, filters, (one) => ticked(one, row(one))),
      ),
    );
  }
}

StateChip _stateOf(KnowWords words, Json one) =>
    StateChip(words.nameOf('states', one['state']) ?? '', signalOfRow(one['state']));

/// Whether it may be named outside, by whom it was said, who decided and why.
List<(String, String?)> _decided(KnowWords words, Json one) {
  String t(String key) => words.strings('strategy.know.fact.$key');

  return [
    (t('public'), t(one['is_public'] == true ? 'isPublic' : 'isNotPublic')),
    (t('origin'), words.nameOf('origins', one['origin'])),
    (t('statedBy'), mapOf(one['stated_by'])['name'] as String?),
    (t('decided'), words.byAndAt(one['decided_by'], one['decided_at'])),
    (t('because'), one['because'] as String?),
    (words.strings('strategy.know.form.note'), one['note'] as String?),
  ];
}

/// What it rests on, and what became of it.
List<Widget> _foot(KnowWords words, Json one) => [
  SectionCard(
    title: words.strings('strategy.parts.evidence.open'),
    child: EvidenceList(mapOrNull(one['evidence'])),
  ),
  ChangeHistory(one['history'], words: words),
];

class BrandsScreen extends StatefulWidget {
  const BrandsScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  @override
  State<BrandsScreen> createState() => _BrandsScreenState();
}

class _BrandsScreenState extends State<BrandsScreen> {
  late String _tab = widget.at['tab'] == 'offers' ? 'offers' : 'brands';

  /// What a link asks for is about the part it opens on.
  Map<String, String> _startOf(String tab) =>
      tab == (widget.at['tab'] ?? 'brands') ? widget.at : const {};

  /// The rows of the part in view, for the first that waits for a yes stands beside what leads.
  final _rows = ValueNotifier<List<Json>>(const []);

  @override
  void dispose() {
    _rows.dispose();
    super.dispose();
  }

  bool _isEveryBare = false;

  void _told(List<Json> rows) {
    _isEveryBare = _tab == 'brands' && rows.length > 1 && rows.every(isUnproven);
    if (mounted) _rows.value = rows;
  }

  @override
  Widget build(BuildContext context) => KnowPage(
    page: 'strategy.brands',
    auth: widget.auth,
    filters: widget.filters,
    parts: (context, desk) => [
      AsyncSection<Json>(
        rows: 4,
        panel: true,
        shape: const LeadShape(),
        load: () => desk.repository.list('brands', const {'state': _alive}, 1),
        builder: (context, answer) => ValueListenableBuilder(
          valueListenable: _rows,
          builder: (context, rows, _) => _lead(context, desk, rowsOf(answer['data']), rows),
        ),
      ),
      Segments<String>(
        isWide: true,
        choices: [
          for (final tab in const ['brands', 'offers'])
            (tab, desk.strings('strategy.know.brands.tabs.$tab')),
        ],
        chosen: _tab,
        onChoose: (tab) => setState(() {
          _tab = tab;
          _rows.value = const [];
        }),
      ),
      if (_tab == 'offers') _offers(context, desk) else _brands(context, desk),
      if (desk.words.mayWrite) const EnteredOnTheWeb(),
    ],
  );

  /// What we carry, and with it what waits: a yes where this reader may give one, else the roles nobody proves.
  Widget _lead(BuildContext context, KnowDesk desk, List<Json> brands, List<Json> rows) {
    final waiting = [
      if (desk.words.mayDecide(_tab))
        for (final one in rows)
          if (one['state'] == 'proposed') one,
    ];
    final bare = brands.where(isUnproven).toList();
    final isCarried = brands.any((one) => (shareOf(one['offers']) ?? 0) > 0);
    Widget asked(Cuts? grip) => FirstAsked(
      desk: desk,
      register: _tab,
      asks: phoneSays(desk.strings, _tab == 'offers' ? 'waitsOffers' : 'waitsBrands'),
      name: desk.words.named,
      about: _tab == 'offers' ? (one) => _whatItIs(desk, one) : null,
      waiting: waiting,
      grip: grip,
    );
    Widget unproven(Cuts? grip) =>
        UnprovenRoles(bare, desk: desk, isEvery: bare.length == brands.length, grip: grip);
    final next = waiting.isNotEmpty
        ? asked
        : bare.isNotEmpty && _tab == 'brands'
        ? unproven
        : null;

    return PartsBelow([
      if (isCarried)
        leading(context, (grip) => CarriedLead(brands, words: desk.words, grip: grip), next)
      else
        ?next?.call(null),
      if (waiting.isNotEmpty && bare.isNotEmpty && _tab == 'brands') unproven(null),
    ]);
  }

  Widget _brands(BuildContext context, KnowDesk desk) {
    final (strings, words) = (desk.strings, desk.words);
    String t(String key) => strings('strategy.know.brands.$key');

    return _Register(
      key: const ValueKey('brands'),
      desk: desk,
      register: 'brands',
      said: 'brands',
      title: t('tabs.brands'),
      start: _startOf('brands'),
      onFirst: _told,
      filters: const [],
      row: (one) {
        final roles = rowsOf(one['roles']);
        final found = (shareOf(one['assets']) ?? 0).toInt();

        return _inPanel(
          EntryRow(
            name: words.named(one) ?? '',
            lead: HueMark(hueOfRole(roles.firstOrNull?['role'])),
            state: stateMark(words, one),
            figureText: formatsOf(context).count(shareOf(one['offers'])),
            about: words.together([
              roles.isEmpty
                  ? t('noRole')
                  : words.together([
                      for (final role in roles)
                        '${words.nameOf('roles', role['role']) ?? ''} '
                            '(${countryName(strings, role['country']) ?? t('everywhere')})',
                    ]),
              // Where it is so of every brand, it is said once and not in each row.
              if (!_isEveryBare && roles.any((role) => role['is_proven'] != true)) t('unproven'),
              if (found > 0)
                strings('strategy.know.says.figure', {
                  'name': t('assets'),
                  'value': formatsOf(context).count(found),
                }),
            ]),
            goesOn: true,
            onTap: desk.tap(context, '/strategy/brands/${one['id']}'),
          ),
        );
      },
    );
  }

  /// A row of the kit in the ground of a register, which leaves the room beside its rows to them.
  static Widget _inPanel(Widget row) => Padding(
    padding: const EdgeInsets.symmetric(horizontal: Space.four),
    child: row,
  );

  static String _whatItIs(KnowDesk desk, Json one) => desk.words.together([
    if (one['kind'] != 'product') desk.words.nameOf('offer_kinds', one['kind']),
    desk.words.named(one['brand']),
    for (final key in const ['family', 'category', 'pack']) one[key] as String?,
    desk.words.period(one['period']),
    for (final number in const ['sku', 'gtin'])
      if (one[number] != null)
        desk.strings('strategy.know.says.$number', {'number': isolated('${one[number]}')}),
  ]);

  Widget _offers(BuildContext context, KnowDesk desk) {
    final (strings, words) = (desk.strings, desk.words);
    String t(String key) => strings('strategy.know.offers.$key');

    return _Register(
      key: const ValueKey('offers'),
      desk: desk,
      register: 'offers',
      said: 'offers',
      title: strings('strategy.know.brands.tabs.offers'),
      start: _startOf('offers'),
      onFirst: _told,
      filters: [FormAsk.choice('kind', t('kind'), words.optionsOf('offer_kinds'))],
      row: (one) => _inPanel(
        EntryRow(
          name: words.named(one) ?? '',
          // The box before a row says that it waits, to whoever can answer it.
          state: one['state'] == 'proposed' && words.mayDecide('offers')
              ? null
              : stateMark(words, one),
          about: _whatItIs(desk, one),
          goesOn: true,
          onTap: () => desk.open(
            context,
            OfferScreen(auth: desk.auth, filters: desk.filters, id: idOf(one['id'])),
          ),
        ),
      ),
    );
  }
}

/// A page of one record of a register, once it was found.
class _RecordPage extends StatelessWidget {
  const _RecordPage({
    required this.page,
    required this.auth,
    required this.filters,
    required this.register,
    required this.id,
    required this.parts,
  });

  final String page;
  final AuthController auth;
  final FiltersController filters;
  final String register;
  final int id;
  final List<Widget> Function(BuildContext context, KnowDesk desk, Json one) parts;

  @override
  Widget build(BuildContext context) => KnowPage(
    page: page,
    auth: auth,
    filters: filters,
    parts: (context, desk) => [
      RecordSection(
        load: () => desk.repository.one(register, id),
        builder: (context, one) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: parts(context, desk, one),
        ),
      ),
    ],
  );
}

/// One brand: what the company is to it in each country and what proves that, what is sold under it, and
/// where it is found.
class BrandScreen extends StatelessWidget {
  const BrandScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) => _RecordPage(
    page: 'strategy.brand',
    auth: auth,
    filters: filters,
    register: 'brands',
    id: id,
    parts: (context, desk, one) {
      final (strings, words) = (desk.strings, desk.words);
      String t(String key, [Map<String, Object?>? args]) =>
          strings('strategy.know.brand.$key', args);

      final rights = rowsOf(one['rights']);
      final offers = rowsOf(one['offers']);
      final assets = rowsOf(one['assets']);
      Widget asked(Cuts? grip) => FirstAsked(
        desk: desk,
        register: 'brands',
        asks: phoneSays(strings, 'waitsBrands'),
        waiting: [one],
        grip: grip,
      );

      return [
        leading(
          context,
          (grip) => RoleLead(one, desk: desk, grip: grip),
          one['state'] == 'proposed' && words.mayDecide('brands') ? asked : null,
        ),
        Sides([
          if (rights.isEmpty)
            RowPanel(
              children: [EntryRow(name: t('roles'), about: t('noRoles'))],
            )
          else
            RowPanel(
              title: t('roles'),
              about: t('rolesNote'),
              children: [
                for (final role in rights) _role(context, desk, role, isAlone: rights.length == 1),
              ],
            ),
          Aside(
            PartsBelow([
              if (offers.isEmpty)
                RowPanel(
                  children: [EntryRow(name: t('offers'), about: t('noOffers'))],
                )
              else
                RowPanel(
                  title: t('offers'),
                  children: _few(strings, [
                    for (final offer in offers)
                      EntryRow(
                        name: words.named(offer) ?? '',
                        state: stateMark(words, offer),
                        about: words.together([
                          if (offer['kind'] != 'product')
                            words.nameOf('offer_kinds', offer['kind']),
                          offer['pack'] as String?,
                          if (offer['sku'] != null)
                            strings('strategy.know.says.sku', {
                              'number': isolated('${offer['sku']}'),
                            }),
                        ]),
                        goesOn: true,
                        onTap: desk.tap(
                          context,
                          '/strategy/brands?tab=offers&offer=${offer['id']}',
                        ),
                      ),
                  ]),
                ),
              if (assets.isEmpty)
                RowPanel(
                  children: [EntryRow(name: t('assets'), about: t('noAssets'))],
                )
              else
                RowPanel(
                  title: t('assets'),
                  children: _few(strings, [
                    for (final asset in assets)
                      EntryRow(
                        name: isolated(words.nameOfAsset(asset)),
                        state: stateMark(words, asset),
                        about: words.together([
                          words.nameOf('asset_kinds', asset['kind']),
                          if (!isAWord(asset['kind'])) words.nameOf('asset_roles', asset['role']),
                          countryName(strings, asset['country']),
                        ]),
                        goesOn: true,
                        onTap: desk.tap(context, '/strategy/assets?asset=${asset['id']}'),
                      ),
                  ]),
                ),
            ], spacing: Space.two),
          ),
        ]),
        RestOfRecord(
          one,
          words: words,
          title: t('about'),
          facts: [
            (
              t('otherName'),
              strings.isArabic
                  ? (one['name_ar'] == null ? null : one['name'] as String?)
                  : one['name_ar'] as String?,
            ),
            (t('books'), t(one['is_in_the_books'] == true ? 'inBooks' : 'notInBooks')),
            ..._decided(words, one),
          ],
        ),
        if (words.mayWrite) const EnteredOnTheWeb(),
      ];
    },
  );

  /// The first five in sight, the others one press away with how many there are.
  static List<Widget> _few(Strings strings, List<Widget> rows) => [
    ...rows.take(5),
    if (rows.length > 5)
      FoldRow(
        name: strings('legal.document.showAll'),
        figureText: '+${rows.length - 5}',
        within: (_) => PartsBelow(rows.skip(5).toList(), spacing: 0),
      ),
  ];

  Widget _role(BuildContext context, KnowDesk desk, Json role, {required bool isAlone}) {
    final (strings, words) = (desk.strings, desk.words);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => strings('strategy.know.brand.$key', args);
    String? day(Object? on) => on is String ? formats.date(on) : null;
    final (from, to) = (day(role['from']), day(role['to']));
    final (isProven, hasLapsed) = (role['is_proven'] == true, role['has_lapsed'] == true);
    final isOver = role['withdrawn_at'] != null;
    final proof = mapOrNull(role['proof']);
    final open = desk.tap(context, proof?['link'] as String?);

    final said = isOver
        ? 'isWithdrawn'
        : isProven
        ? 'isProven'
        : hasLapsed
        ? 'hasLapsed'
        : 'notProven';
    final lines = <String>[
      if (from != null || to != null)
        t(
          from != null && to != null
              ? 'fromTo'
              : from != null
              ? 'from'
              : 'to',
          {'from': from, 'to': to},
        ),
      isProven && proof != null
          ? t('proof', {
              'title': isolated(inLanguage(strings, proof['title'], proof['title_ar']) ?? ''),
            })
          : t(
              isProven
                  ? 'proofNotOpen'
                  : hasLapsed
                  ? 'proofLapsed'
                  : 'noProof',
            ),
      if (mapOf(role['stated_by'])['name'] case final String name)
        t('saidBy', {'name': isolated(name)}),
      if (role['withdrawn_at'] case final String at) t('withdrawn', {'day': formats.dateTime(at)}),
    ];

    return FoldRow(
      name: words.together([
        words.nameOf('roles', role['role']),
        countryName(strings, role['country']) ?? t('everywhere'),
      ]),
      state: NewsMark(
        t(said),
        news: isOver
            ? News.calm
            : isProven
            ? News.good
            : News.watch,
      ),
      isOpen: isAlone,
      within: (context) => PartsBelow(spacing: Space.one, [
        for (final line in lines) ProseText(line, style: context.type.bodySmall),
        if (role['note'] case final String note) QuoteText(note),
        if (open != null) LinkLine(t('openProof'), open),
      ]),
    );
  }
}

/// One thing that is sold: what is asked for it and what was paid are two things and stay apart.
class OfferScreen extends StatelessWidget {
  const OfferScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) => _RecordPage(
    page: 'strategy.brands',
    auth: auth,
    filters: filters,
    register: 'offers',
    id: id,
    parts: (context, desk, one) {
      final (strings, words) = (desk.strings, desk.words);
      String t(String key) => strings('strategy.know.offers.$key');
      final brand = mapOrNull(one['brand']);
      final openBrand = brand == null ? null : desk.tap(context, '/strategy/brands/${brand['id']}');

      Widget asked(Cuts? grip) => FirstAsked(
        desk: desk,
        register: 'offers',
        asks: phoneSays(strings, 'waitsOffers'),
        waiting: [one],
        grip: grip,
      );

      return [
        leading(
          context,
          (grip) => PriceLead(one, desk: desk, grip: grip),
          one['state'] == 'proposed' && words.mayDecide('offers') ? asked : null,
        ),
        ListNote(t('pricesNote')),
        if (openBrand != null)
          RowPanel(
            children: [
              EntryRow(
                name: words.named(brand) ?? t('brand'),
                about: t('brand'),
                goesOn: true,
                onTap: openBrand,
              ),
            ],
          ),
        RestOfRecord(
          one,
          words: words,
          title: t('about'),
          facts: [
            for (final key in const ['family', 'category', 'sku', 'gtin', 'unit', 'pack'])
              (t(key), one[key] == null ? null : isolated('${one[key]}')),
            (t('period'), words.period(one['period'])),
            for (final key in const ['features', 'limits'])
              (t(key), words.together([for (final said in listOf(one[key])) isolated('$said')])),
            (t('books'), t(one['is_in_the_books'] == true ? 'inBooks' : 'notInBooks')),
            ..._decided(words, one),
          ],
        ),
        if (words.mayWrite) const EnteredOnTheWeb(),
      ];
    },
  );
}

class AssetsScreen extends StatelessWidget {
  const AssetsScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  static const _groups = ['brand', 'activity', 'role', 'country', 'language', 'audience'];

  @override
  Widget build(BuildContext context) => KnowPage(
    page: 'strategy.assets',
    auth: auth,
    filters: filters,
    parts: (context, desk) {
      final (strings, words) = (desk.strings, desk.words);
      String t(String key, [Map<String, Object?>? args]) =>
          strings('strategy.know.assets.$key', args);
      List<(String, String, String?)> options(String list) => words.optionsOf(list);

      return [
        ProseText(t('noPassword'), style: Theme.of(context).textTheme.bodySmall),
        _Register(
          desk: desk,
          register: 'assets',
          said: 'assets',
          title: t('title'),
          start: at,
          filters: [
            FormAsk.choice('kind', t('kind'), options('asset_kinds')),
            FormAsk.choice('role', t('role'), options('asset_roles')),
            FormAsk.choice('language', t('language'), [
              for (final MapEntry(:key, :value) in languagesOf(strings).entries) (key, value, null),
            ]),
            FormAsk.choice('audience', t('audience'), options('audiences')),
            FormAsk.choice('by', t('by'), [for (final by in _groups) (by, t('groups.$by'), null)]),
          ],
          together: (rows, filters, drawn) => switch (filters['by']) {
            final by? => _grouped(context, words, rows, by, drawn),
            null => null,
          },
          row: (one) => _row(context, desk, one),
        ),
        if (words.mayWriteAssets) const EnteredOnTheWeb(),
      ];
    },
  );

  RowTile _row(BuildContext context, KnowDesk desk, Json one) {
    final (strings, words) = (desk.strings, desk.words);
    final isWord = isAWord(one['kind']);

    return RowTile(
      title: isolated(words.nameOfAsset(one)),
      chips: [_stateOf(words, one)],
      lines: [
        words.together([
          words.nameOf('asset_kinds', one['kind']),
          if (one['address'] != null) words.named(one),
          words.named(one['brand']),
          countryName(strings, one['country']),
          languageName(strings, one['language']),
        ]),
        words.whose(one),
        if (!isWord)
          one['looked_at'] is String
              ? words.together([
                  words.nameOf('look_states', one['look_state']),
                  formatsOf(context).date('${one['looked_at']}'),
                ])
              : strings('strategy.know.assets.neverLooked'),
      ],
      onTap: () => desk.open(
        context,
        AssetScreen(auth: desk.auth, filters: desk.filters, id: idOf(one['id'])),
      ),
    );
  }

  /// Side by side by one of what they have in common, those of which it is not said last.
  static Widget _grouped(
    BuildContext context,
    KnowWords words,
    List<Json> rows,
    String by,
    Widget Function(Json row) drawn,
  ) {
    final strings = words.strings;
    final groups = <Object?, List<Json>>{};
    for (final row in rows) {
      groups.putIfAbsent(row[by == 'brand' ? 'brand_id' : by], () => []).add(row);
    }
    String t(String key, [Map<String, Object?>? args]) =>
        strings('strategy.know.assets.$key', args);
    String? nameOf(Object? key) => key == null
        ? t('groupless', {'by': t('groups.$by')})
        : switch (by) {
            'brand' => words.named(groups[key]!.first['brand']),
            'country' => countryName(strings, key),
            'language' => languageName(strings, key),
            'activity' => words.nameOf('activities', key),
            'role' => words.nameOf('asset_roles', key),
            _ => words.nameOf('audiences', key),
          };

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final key in [...groups.keys.nonNulls, if (groups.containsKey(null)) null]) ...[
          const Divider(),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
            child: Semantics(
              header: true,
              child: ProseText(
                nameOf(key) ?? isolated('$key'),
                style: Theme.of(context).textTheme.titleMedium,
              ),
            ),
          ),
          for (final row in groups[key]!) drawn(row),
        ],
      ],
    );
  }
}

/// One address or name: whose it is and by whose word, where it belongs, and how it is read.
class AssetScreen extends StatelessWidget {
  const AssetScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) => _RecordPage(
    page: 'strategy.assets',
    auth: auth,
    filters: filters,
    register: 'assets',
    id: id,
    parts: (context, desk, one) {
      final (strings, words) = (desk.strings, desk.words);
      final formats = formatsOf(context);
      final isWord = isAWord(one['kind']);
      String t(String key, [Map<String, Object?>? args]) =>
          strings('strategy.know.assets.$key', args);

      return [
        RecordHead(
          name: words.nameOfAsset(one),
          about: words.nameOf('asset_kinds', one['kind']),
          chips: [
            _stateOf(words, one),
            if (!isWord)
              if (words.nameOf('asset_roles', one['role']) case final role?)
                StateChip(role, signalOfRow(null)),
          ],
          why: one['why'],
          children: [
            if (one['address'] case final String address) AddressLine(address),
            registerActs(
              desk,
              'assets',
              one,
              more: [
                if (one['state'] == 'confirmed' && !isWord)
                  PageAct(t('lookNow'), (_) async {
                    await desk.repository.lookAt(id);

                    return t('lookStarted');
                  }),
              ],
            ),
          ],
        ),
        if (!isWord)
          SectionCard(
            title: t('whose'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 8,
              children: [
                ProseText(
                  t(
                    one['role'] == 'reseller'
                        ? 'whoseReseller'
                        : one['is_supported'] == true
                        ? 'whoseSupported'
                        : 'whoseWord',
                  ),
                ),
                for (final by in rowsOf(one['supported_by']))
                  if (sentenceOf(strings, by) case final said?)
                    ProseText(
                      by['on'] is String
                          ? t('seenOn', {'said': said, 'day': formats.date('${by['on']}')})
                          : said,
                    ),
              ],
            ),
          ),
        FactsCard(
          title: t('belongs'),
          facts: [
            if (one['address'] != null) (t('called'), words.named(one)),
            (t('groups.brand'), words.named(one['brand'])),
            (t('groups.activity'), words.nameOf('activities', one['activity'])),
            (t('groups.country'), countryName(strings, one['country'])),
            (t('groups.language'), languageName(strings, one['language'])),
            (t('groups.audience'), words.nameOf('audiences', one['audience'])),
            ..._decided(words, one),
          ],
        ),
        if (!isWord)
          FactsCard(
            title: t('look'),
            note: t('noPassword'),
            facts: [
              (t('every'), words.nameOf('how_often', one['looked_every'])),
              (
                t('last'),
                one['looked_at'] is String
                    ? formats.dateTime('${one['looked_at']}')
                    : t('neverLooked'),
              ),
              (t('went'), words.nameOf('look_states', one['look_state'])),
            ],
          ),
        ..._foot(words, one),
        if (words.mayWriteAssets) const EnteredOnTheWeb(),
      ];
    },
  );
}
