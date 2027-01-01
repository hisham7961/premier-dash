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
import '../../center/told_of_one.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../../../kit/kit.dart';
import '../parts/charts.dart';
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/words.dart';
import 'assets_drawn.dart';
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
    this.notes = const [],
  });

  /// Told what the first page holds, for what leads the page is drawn of the same rows. Told of nothing where the
  /// list could not be read, which says so itself.
  final void Function(Json answer)? onFirst;

  /// What is to be known of the whole register, in the line over its rows.
  final List<String> notes;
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
          try {
            final answer = await desk.repository.list(register, {
              ...filters,
              'state': filters['state'] ?? 'all',
            }, page);
            if (page == 1) onFirst?.call(answer);

            return answer;
          } on Exception {
            if (page == 1) onFirst?.call(const {});
            rethrow;
          }
        },
        filters: [
          FormAsk.choice('state', t('state'), [
            (_alive, t(_alive), null),
            ...desk.words.optionsOf('states'),
          ]),
          ...filters,
        ],
        notes: (_) => notes,
        // The onboarding asks for them one by one, out of the records and by hand.
        firstStep: (context) => switch (desk.tap(context, '/strategy/onboarding')) {
          final open? when desk.words.mayWrite => Act(
            desk.strings('strategy.know.knowledge.toOnboarding'),
            kind: ActKind.main,
            onPressed: open,
          ),
          _ => null,
        },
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

class BrandsScreen extends StatefulWidget {
  const BrandsScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  @override
  State<BrandsScreen> createState() => _BrandsScreenState();
}

class _BrandsScreenState extends State<BrandsScreen> with ToldOfOne {
  late String _tab = widget.at['tab'] == 'offers' ? 'offers' : 'brands';

  /// What a link asks for is about the part it opens on.
  Map<String, String> _startOf(String tab) =>
      tab == (widget.at['tab'] ?? 'brands') ? widget.at : const {};

  /// The rows of the part in view, of which what leads is drawn. Null until they are here.
  final _rows = ValueNotifier<List<Json>?>(null);

  @override
  void dispose() {
    _rows.dispose();
    super.dispose();
  }

  bool _isEveryBare = false;

  @override
  void letGo() {
    _isEveryBare = false;
    _rows.value = null;
  }

  /// What was refused or put away is nothing we carry.
  static bool _isCarriedOn(Json one) => one['state'] == 'confirmed' || one['state'] == 'proposed';

  void _told(KnowDesk desk, Json answer) {
    if (!isStillOf(desk.subject.desk)) return;
    final rows = rowsOf(answer['data']);
    _isEveryBare = _tab == 'brands' && rows.length > 1 && rows.every(isUnproven);
    _rows.value = rows;
  }

  @override
  Widget build(BuildContext context) => KnowPage(
    page: 'strategy.brands',
    auth: widget.auth,
    filters: widget.filters,
    parts: (context, desk) => [
      Sides.led([
        if (_tabOf(desk) == 'offers')
          // The products are listed, and what they are carried under leads: the brands are asked for as well.
          AsyncSection<Json>(
            shape: const LeadShape(),
            load: () => desk.repository.list('brands', const {'state': _alive}, 1),
            builder: (context, answer) => ValueListenableBuilder(
              valueListenable: _rows,
              builder: (context, rows, _) =>
                  _lead(context, desk, rowsOf(answer['data']), rows ?? const []),
            ),
          )
        else
          ValueListenableBuilder(
            valueListenable: _rows,
            builder: (context, rows, _) => rows == null
                ? const LeadShape()
                : _lead(context, desk, rows.where(_isCarriedOn).toList(), rows),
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
            _rows.value = null;
          }),
        ),
        if (_tab == 'offers') _offers(context, desk) else _brands(context, desk),
      ]),
    ],
  );

  /// The part in view, of the company of [desk].
  String _tabOf(KnowDesk desk) {
    nowOf(desk.subject.desk);

    return _tab;
  }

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
      notes: [if (desk.words.mayWrite) desk.strings('strategy.know.phone.onTheWeb')],
      title: t('tabs.brands'),
      start: _startOf('brands'),
      onFirst: (answer) => _told(desk, answer),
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
      notes: [if (desk.words.mayWrite) desk.strings('strategy.know.phone.onTheWeb')],
      said: 'offers',
      title: strings('strategy.know.brands.tabs.offers'),
      start: _startOf('offers'),
      onFirst: (answer) => _told(desk, answer),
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
        builder: (context, one) => Sides.led(parts(context, desk, one)),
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

      final offers = rowsOf(one['offers']);
      final assets = rowsOf(one['assets']);
      Widget asked(Cuts? grip) => FirstAsked(
        desk: desk,
        register: 'brands',
        asks: phoneSays(strings, 'waitsBrands'),
        waiting: [one],
        grip: grip,
      );

      final isAsked = one['state'] == 'proposed' && words.mayDecide('brands');

      return [
        leading(
          context,
          (grip) => RoleLead(one, desk: desk, grip: grip),
          isAsked ? asked : (grip) => _roles(context, desk, one, grip),
        ),
        Sides([
          if (isAsked) _roles(context, desk, one, null),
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
                          if (offer['pack'] case final String pack) isolated(pack),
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
          foot: words.mayWrite ? const EnteredOnTheWeb() : null,
        ),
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

  /// What proves the role, country by country: amber for as long as nothing proves any that is in force. One alone stands
  /// large, since the piece over it names the role and where it holds.
  Widget _roles(BuildContext context, KnowDesk desk, Json one, Cuts? grip) {
    String t(String key) => desk.strings('strategy.know.brand.$key');
    final rights = rowsOf(one['rights']);
    final inForce = [
      for (final right in rights)
        if (right['withdrawn_at'] == null) right,
    ];
    final isBare = inForce.isNotEmpty && inForce.every((right) => right['is_proven'] != true);
    // One whose days are over is not what the piece over it says we are: it keeps its name.
    final alone = switch (rights) {
      [final only] when only['withdrawn_at'] == null && only['role'] == one['role'] => only,
      _ => null,
    };

    return Tile(
      block: isBare ? (hues) => hues.amber : null,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          BesideGrip(grip, child: Text(t('roles'), style: context.type.titleSmall)),
          if (rights.isEmpty)
            ProseText(t('noRoles'))
          else ...[
            if (alone != null) ...[
              ProseText(t(_standing(alone)), style: context.type.titleLarge),
              _roleSays(context, desk, alone),
            ] else
              for (final role in rights) _role(context, desk, role),
            ProseText(t('rolesNote'), style: context.type.bodySmall),
          ],
        ]),
      ),
    );
  }

  static String _standing(Json role) => role['withdrawn_at'] != null
      ? 'isWithdrawn'
      : role['is_proven'] == true
      ? 'isProven'
      : role['has_lapsed'] == true
      ? 'hasLapsed'
      : 'notProven';

  /// One of several by its role and country, open where nothing proves it.
  Widget _role(BuildContext context, KnowDesk desk, Json role) {
    final (strings, words) = (desk.strings, desk.words);
    String t(String key) => strings('strategy.know.brand.$key');
    final (isProven, isOver) = (role['is_proven'] == true, role['withdrawn_at'] != null);

    return FoldRow(
      name: words.together([
        words.nameOf('roles', role['role']),
        countryName(strings, role['country']) ?? t('everywhere'),
      ]),
      state: NewsMark(
        t(_standing(role)),
        news: isOver
            ? News.calm
            : isProven
            ? News.good
            : News.watch,
      ),
      // What nothing proves is read at once, with what was said of it.
      isOpen: !isProven && !isOver,
      within: (context) => _roleSays(context, desk, role),
    );
  }

  /// Since when, by what paper and who said it.
  Widget _roleSays(BuildContext context, KnowDesk desk, Json role) {
    final (strings, words) = (desk.strings, desk.words);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => strings('strategy.know.brand.$key', args);
    String? day(Object? on) => on is String ? formats.date(on) : null;
    final (from, to) = (day(role['from']), day(role['to']));
    final (isProven, hasLapsed) = (role['is_proven'] == true, role['has_lapsed'] == true);
    final proof = mapOrNull(role['proof']);
    final open = desk.tap(context, proof?['link'] as String?);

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

    return PartsBelow(spacing: Space.one, [
      for (final line in lines) ProseText(line, style: context.type.bodySmall),
      if (role['note'] case final String note) QuoteText(note),
      if (open != null) LinkLine(t('openProof'), open),
    ]);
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

      final isAsked = one['state'] == 'proposed' && words.mayDecide('offers');

      return [
        leading(
          context,
          (grip) => PriceLead(one, desk: desk, grip: grip),
          isAsked ? asked : (grip) => PaidFor(one, desk: desk, grip: grip),
        ),
        if (isAsked) PaidFor(one, desk: desk),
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
          foot: words.mayWrite ? const EnteredOnTheWeb() : null,
        ),
      ];
    },
  );
}

/// Where the company is found: a door for each place, and with them what nobody can open or what waits for a yes.
class AssetsScreen extends StatefulWidget {
  const AssetsScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  @override
  State<AssetsScreen> createState() => _AssetsScreenState();
}

class _AssetsScreenState extends State<AssetsScreen> with ToldOfOne {
  /// The list as it stands, of which the doors are drawn. Null until it is here.
  final _listed = ValueNotifier<Json?>(null);

  @override
  void letGo() => _listed.value = null;

  @override
  void dispose() {
    _listed.dispose();
    super.dispose();
  }

  static const _groups = ['brand', 'activity', 'role', 'country', 'language', 'audience'];

  @override
  Widget build(BuildContext context) => KnowPage(
    page: 'strategy.assets',
    auth: widget.auth,
    filters: widget.filters,
    parts: (context, desk) {
      nowOf(desk.subject.desk);
      final (strings, words) = (desk.strings, desk.words);
      String t(String key) => strings('strategy.know.assets.$key');
      List<(String, String, String?)> options(String list) => words.optionsOf(list);

      return [
        Sides.led([
          ValueListenableBuilder(
            valueListenable: _listed,
            builder: (context, answer, _) =>
                answer == null ? const LeadShape() : _lead(context, desk, answer),
          ),
          _Register(
            desk: desk,
            register: 'assets',
            said: 'assets',
            notes: [
              t('noPassword'),
              if (words.mayWriteAssets) strings('strategy.know.phone.onTheWeb'),
            ],
            title: t('title'),
            start: widget.at,
            onFirst: (answer) => isStillOf(desk.subject.desk) ? _listed.value = answer : null,
            filters: [
              FormAsk.choice('kind', t('kind'), options('asset_kinds')),
              FormAsk.choice('role', t('role'), options('asset_roles')),
              FormAsk.choice('language', t('language'), [
                for (final MapEntry(:key, :value) in languagesOf(strings).entries)
                  (key, value, null),
              ]),
              FormAsk.choice('audience', t('audience'), options('audiences')),
              // Unasked they stand by what they are.
              FormAsk.choice('by', t('by'), hint: t('kind'), [
                for (final by in _groups) (by, t('groups.$by'), null),
              ]),
            ],
            together: (rows, filters, drawn) =>
                _grouped(context, words, rows, filters['by'] ?? _family, drawn),
            row: (one) => _row(context, desk, one),
          ),
        ]),
      ];
    },
  );

  static const _family = 'family';

  static void _open(BuildContext context, KnowDesk desk, Json one) =>
      desk.open(context, AssetScreen(auth: desk.auth, filters: desk.filters, id: idOf(one['id'])));

  /// The doors, and gripping into them what waits for this reader: a place that was only found, else those
  /// nobody can open.
  Widget _lead(BuildContext context, KnowDesk desk, Json answer) {
    final words = desk.words;
    final rows = rowsOf(answer['data']);
    final places = [
      for (final family in const ['places', 'accounts'])
        for (final one in rows)
          if (familyOf(one) == family) one,
    ];
    final waiting = [
      if (words.mayDecide('assets'))
        for (final one in rows)
          if (one['state'] == 'proposed') one,
    ];
    final shut = [
      for (final one in places)
        if (one['state'] == 'confirmed' && lookOf(one) == Visit.shut) one,
    ];
    Widget asked(Cuts? grip) => FirstAsked(
      desk: desk,
      register: 'assets',
      asks: phoneSays(desk.strings, 'waitsAssets'),
      name: words.nameOfAsset,
      about: (one) => _whatItIs(desk, one),
      waiting: waiting,
      grip: grip,
    );
    Widget lost(Cuts? grip) =>
        ShutPlaces(shut, desk: desk, onOpen: (one) => _open(context, desk, one), grip: grip);
    final next = waiting.isNotEmpty
        ? asked
        : shut.isNotEmpty
        ? lost
        : null;
    if (places.isEmpty) return next?.call(null) ?? const SizedBox.shrink();

    return leading(
      context,
      (grip) => DoorsLead(
        places,
        words: words,
        isWhole: (shareOf(mapOf(answer['meta'])['last_page']) ?? 1) <= 1,
        onOpen: (one) => _open(context, desk, one),
        grip: grip,
      ),
      next,
    );
  }

  static String _whatItIs(KnowDesk desk, Json one) => desk.words.together([
    desk.words.nameOf('asset_kinds', one['kind']),
    if (one['address'] != null) desk.words.named(one),
    desk.words.named(one['brand']),
    countryName(desk.strings, one['country']),
    languageName(desk.strings, one['language']),
  ]);

  Widget _row(BuildContext context, KnowDesk desk, Json one) {
    final words = desk.words;
    final look = lookOf(one);

    return EntryRow(
      name: isolated(words.nameOfAsset(one)),
      lead: look == null ? null : Door.small(look),
      state: stateMark(words, one),
      about: [
        _whatItIs(desk, one),
        // What the company says is its own is the usual case, and a row speaks only where it is another.
        if (one['role'] == 'reseller' || one['is_supported'] == true) ?words.whose(one),
        ?lookedAt(context, words, one),
      ].join('\n'),
      goesOn: true,
      onTap: () => _open(context, desk, one),
    );
  }

  /// Side by side by one of what they have in common, those of which it is not said last. Unasked they stand
  /// by their nature.
  static Widget _grouped(
    BuildContext context,
    KnowWords words,
    List<Json> rows,
    String by,
    Widget Function(Json row) drawn,
  ) {
    final strings = words.strings;
    final groups = <Object?, List<Json>>{
      if (by == _family)
        for (final family in const ['places', 'accounts', 'names'])
          if (rows.any((row) => familyOf(row) == family)) family: [],
    };
    for (final row in rows) {
      final key = switch (by) {
        _family => familyOf(row),
        'brand' => row['brand_id'],
        _ => row[by],
      };
      groups.putIfAbsent(key, () => []).add(row);
    }
    String t(String key, [Map<String, Object?>? args]) =>
        strings('strategy.know.assets.$key', args);
    String? nameOf(Object? key) => key == null
        ? t('groupless', {'by': t('groups.$by')})
        : switch (by) {
            _family => t('families.$key'),
            'brand' => words.named(groups[key]!.first['brand']),
            'country' => countryName(strings, key),
            'language' => languageName(strings, key),
            'activity' => words.nameOf('activities', key),
            'role' => words.nameOf('asset_roles', key),
            _ => words.nameOf('audiences', key),
          };
    final isAnyOurs = rows.any(
      (row) => words.whose(row) == t('ownWord') && row['role'] != 'reseller',
    );

    return PartsBelow([
      for (final key in [...groups.keys.nonNulls, if (groups.containsKey(null)) null])
        RowPanel(
          title: nameOf(key) ?? isolated('$key'),
          children: [for (final row in groups[key]!) drawn(row)],
        ),
      if (isAnyOurs) ListNote(phoneSays(strings, 'usualOurs', {'whose': t('ownWord')})),
    ]);
  }
}

/// One address or name: whether anybody can open it, whose it is and by whose word, and how it is read.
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
      final look = lookOf(one);
      String t(String key) => strings('strategy.know.assets.$key');
      final may = words.mayDecide('assets');
      final isAsked = may && one['state'] == 'proposed';
      final isShut = may && one['state'] == 'confirmed' && look == Visit.shut;
      Widget whose(Cuts? grip) => WhoseItIs(one, words: words, grip: grip);

      return [
        leading(
          context,
          (grip) => AssetLead(one, desk: desk, isAsked: isShut, grip: grip),
          isAsked
              ? (grip) => FirstAsked(
                  desk: desk,
                  register: 'assets',
                  asks: phoneSays(strings, 'waitsAssets'),
                  waiting: [one],
                  grip: grip,
                )
              : isShut
              ? (grip) => LookAgain(one, desk: desk, grip: grip)
              : look != null
              ? whose
              : null,
        ),
        if (look != null && (isAsked || isShut)) whose(null),
        RestOfRecord(
          one,
          words: words,
          title: t('belongs'),
          facts: [
            if (look != null) ...[
              (t('every'), words.nameOf('how_often', one['looked_every'])),
              (
                t('last'),
                one['looked_at'] is String
                    ? formatsOf(context).dateTime('${one['looked_at']}')
                    : t('neverLooked'),
              ),
            ],
            if (one['address'] case final String address) ...[
              // The lead of a place that is visited says its address itself.
              if (look == null) (t('address'), isolated(address)),
              (t('called'), words.named(one)),
            ],
            (t('groups.role'), words.nameOf('asset_roles', one['role'])),
            (t('groups.brand'), words.named(one['brand'])),
            (t('groups.activity'), words.nameOf('activities', one['activity'])),
            (t('groups.country'), countryName(strings, one['country'])),
            (t('groups.language'), languageName(strings, one['language'])),
            (t('groups.audience'), words.nameOf('audiences', one['audience'])),
            ..._decided(words, one),
          ],
          foot: words.mayWriteAssets ? const EnteredOnTheWeb() : null,
        ),
      ];
    },
  );
}
