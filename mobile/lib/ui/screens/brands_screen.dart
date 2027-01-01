/// Brands — العلامات التجارية.
///
/// §46 asks that the handset be the business, not a companion to it, and allows sensitive
/// administration to stay on the web. Brands sat on the web side of that line and should not
/// have: a brand is a fact about what the owner sells, not about who may log in. The parity
/// matrix recorded it as a gap rather than a decision, and this closes it.
///
/// A brand groups products for every figure that can be cut by brand, so two things follow
/// and both are visible here. Changing one moves those figures, which is why the server bumps
/// the KPI cache version. And a brand that products already carry cannot be deleted — only
/// deactivated — because deleting it would restate every past report broken down by brand
/// without saying so. The server refuses with `brand_in_use`; this screen reads that refusal
/// and offers the deactivation the owner actually wanted, rather than reporting a failure.
///
/// The page opens on what is left to do: how many products have no brand, and under that every product as a dot in the colour
/// of its brand, open where it has none. Each brand is one row that says what brings its products in, and opens on its
/// rules and on what can be done with it.
///
/// Assigning individual products to a brand by hand is not here. That is a long two-pane
/// search on the web, and a rule — `sku_prefix`, `category`, `name_contains` — is how an owner
/// expresses the same intent in one line. The explicit list stays a desk task.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/formats.dart';
import '../../core/money.dart' show Decimal;
import '../../l10n/strings.dart';
import '../../models/brands.dart';
import '../../models/papers.dart' show amidLine, amidLines;
import '../../models/sources.dart' show plainNumber;
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'legal/act_sheet.dart' show PressField;
import 'legal/choosing.dart' show chooseOne;
import 'settings_pieces.dart' show isSure;

class BrandsScreen extends StatefulWidget {
  const BrandsScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<BrandsScreen> createState() => _BrandsScreenState();
}

class _BrandsScreenState extends State<BrandsScreen> {
  final _page = GlobalKey<SectionedPageState>();

  /// Whether a new brand is begun at the foot. It waits for the list, since without one brand the act stands on the page itself.
  bool _adds = false;

  bool get _canManage => widget.auth.user?.can('products.manage_brands') ?? false;

  Future<BrandBook> _load() async {
    try {
      final book = await widget.auth.brands.list();
      _letAdd(book.brands.isNotEmpty);

      return book;
    } on ApiException catch (error) {
      // A list that cannot be read now keeps nobody from adding to it. Whom it is refused to, adds nothing either.
      _letAdd(!error.isForbidden);
      rethrow;
    }
  }

  void _letAdd(bool adds) {
    if (mounted && _adds != adds) setState(() => _adds = adds);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      extendBody: true,
      appBar: HeadBar(title: ScreenTitle(strings('brands.title'))),
      bottomNavigationBar: _canManage && _adds
          ? ThumbBar([Doing(strings('brands.new'), Signs.add, _create)], isMain: true)
          : null,
      body: Builder(
        builder: (context) => SectionedPage(
          key: _page,
          padding: pageRoom(context, below: Space.two, hasSides: true),
          child: AsyncSection<BrandBook>(
            load: _load,
            rows: 6,
            panel: true,
            builder: (context, book) => _pieces(context, book),
          ),
        ),
      ),
    );
  }

  Widget _pieces(BuildContext context, BrandBook book) {
    Widget lead(Cuts? grip) => _Lead(book, grip: grip);
    Widget below(Cuts? grip) =>
        book.brands.isEmpty ? _bare(context, grip) : _shelves(context, book, grip);

    if (MediaQuery.sizeOf(context).width >= Sides.window) {
      return Sides([lead(null), Aside(below(null))]);
    }
    if (Gripping.isFor(context)) return Gripping(above: lead, below: below);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [lead(null), below(null)],
    );
  }

  /// Nothing has a brand yet: what one is for, and the act that begins.
  Widget _bare(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);

    return Tile(
      rank: _canManage ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(grip, child: Headline(strings('brands.noneTitle'))),
            ProseText(strings('brands.noneBody'), style: context.type.bodyMedium),
            if (_canManage) ...[
              const SizedBox(height: Space.four),
              Act(
                strings('brands.new'),
                kind: ActKind.main,
                sign: Signs.add,
                isWide: true,
                onPressed: _create,
              ),
            ],
          ],
        ),
      ),
    );
  }

  Widget _shelves(BuildContext context, BrandBook book, Cuts? grip) {
    final strings = Strings.of(context);

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(grip, child: Headline(strings('brands.byBrand'))),
            for (final brand in book.brands)
              FoldRow(
                key: ValueKey(brand.id),
                name: brand.label(strings.locale.languageCode),
                about: brand.rules.isEmpty
                    ? strings('brands.noRule')
                    : amidLines([for (final rule in brand.rules) _said(strings, rule)])
                          .join(strings.isArabic ? '، ' : ', '),
                isAboutKept: brand.rules.isEmpty,
                // The word, and never the colour alone.
                state: brand.isActive ? null : NewsMark(strings('brands.inactive')),
                lead: _BrandMark(brand.label(strings.locale.languageCode), brand.colour),
                figure: Digits(Decimal.tryParse(brand.productCount)),
                within: (context) => _opened(context, brand, book),
              ),
            const SizedBox(height: Space.three),
            ProseText(strings('brands.lead'), style: context.type.bodySmall),
          ],
        ),
      ),
    );
  }

  /// What brings the products of [brand] in, and what can be done with it.
  Widget _opened(BuildContext context, Brand brand, BrandBook book) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final rule in brand.rules)
          _RuleRow(rule: rule, onRemove: _canManage ? () => _removeRule(brand, rule) : null),
        if (_canManage) ...[
          const SizedBox(height: Space.two),
          Wrap(
            spacing: Space.two,
            runSpacing: Space.two,
            children: [
              Act(
                strings('brands.addRule'),
                sign: Signs.rules,
                onPressed: () => _addRule(brand, book),
              ),
              Act(strings('app.edit'), sign: Signs.pencil, onPressed: () => _edit(brand)),
              Act(
                strings(brand.isActive ? 'brands.deactivate' : 'brands.activate'),
                sign: brand.isActive ? Signs.eyeOff : Signs.eye,
                onPressed: () => _setActive(brand, !brand.isActive),
              ),
              Act(
                strings('brands.delete'),
                sign: Signs.trash,
                harms: true,
                onPressed: () => _delete(brand),
              ),
            ],
          ),
        ],
      ],
    );
  }

  /// Runs [work], says what the server said, and asks again once it is done.
  ///
  /// The server's own message is shown rather than a sentence of this screen's: the API knows
  /// precisely what stood in the way and the handset would only paraphrase.
  Future<void> _submit(Future<void> Function() work, {required String done}) async {
    try {
      await work();
      if (mounted) _isDone(done);
    } on ApiException catch (error) {
      if (mounted) toast(context, error.message, isRefused: true);
    }
  }

  void _isDone(String words) {
    toast(context, words);
    _page.currentState?.refresh();
  }

  Future<void> _create() => _write(null);

  Future<void> _edit(Brand brand) => _write(brand);

  Future<void> _write(Brand? editing) async {
    final brands = widget.auth.brands;
    final isKept = await openBareSheet<bool>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (_) => _BrandSheet(
        editing: editing,
        send: (draft) => editing == null
            ? brands.create(
                name: draft.name,
                nameAr: draft.nameAr,
                colour: draft.colour,
                sortOrder: draft.sortOrder,
              )
            : brands.update(
                editing.id,
                name: draft.name,
                nameAr: draft.nameAr,
                clearNameAr: draft.nameAr == null,
                colour: draft.colour,
                clearColour: draft.colour == null,
                sortOrder: draft.sortOrder,
              ),
      ),
    );
    if (isKept != true || !mounted) return;
    _isDone(Strings.of(context)(editing == null ? 'brands.created' : 'brands.saved'));
  }

  Future<void> _setActive(Brand brand, bool active) => _submit(
    () => widget.auth.brands.update(brand.id, isActive: active),
    done: Strings.of(context)(active ? 'brands.activated' : 'brands.deactivated'),
  );

  /// Delete, or — when the server refuses because products carry it — offer to deactivate.
  Future<void> _delete(Brand brand) async {
    final strings = Strings.of(context);
    final name = brand.label(strings.locale.languageCode);

    if (brand.productCount > 0) {
      // The server would refuse this, and it is better to say so before asking than to ask,
      // send, and come back with an error. The offer is the action that will work.
      final deactivate = await isSure(
        context,
        title: strings('brands.cannotDeleteTitle'),
        about: isolated(name),
        follows: strings('brands.cannotDeleteBody', {
          'count': Formats(strings.locale.languageCode).count(brand.productCount),
        }),
        act: strings('brands.deactivate'),
        harms: false,
      );
      if (deactivate && mounted) await _setActive(brand, false);

      return;
    }

    final sure = await isSure(
      context,
      title: strings('brands.deleteTitle'),
      about: isolated(name),
      follows: strings('brands.deleteBody', {'name': name}),
      act: strings('brands.delete'),
    );
    if (!sure || !mounted) return;

    await _submit(() => widget.auth.brands.remove(brand.id), done: strings('brands.deleted'));
  }

  Future<void> _addRule(Brand brand, BrandBook book) async {
    final isKept = await openBareSheet<bool>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (_) => _RuleSheet(
        brand: brand,
        book: book,
        send: (type, value, accountId) => widget.auth.brands.addRule(
          brand.id,
          matchType: type,
          matchValue: value,
          accountId: accountId,
        ),
      ),
    );
    if (isKept != true || !mounted) return;
    _isDone(Strings.of(context)('brands.ruleAdded'));
  }

  Future<void> _removeRule(Brand brand, BrandRule rule) async {
    final strings = Strings.of(context);
    final sure = await isSure(
      context,
      title: strings('brands.removeRuleTitle'),
      about: isolated(brand.label(strings.locale.languageCode)),
      follows: strings('brands.removeRuleBody', {'value': _wanted(strings, rule)}),
      act: strings('brands.removeRule'),
    );
    if (!sure || !mounted) return;

    await _submit(
      () => widget.auth.brands.removeRule(brand.id, rule.id),
      done: strings('brands.ruleRemoved'),
    );
  }
}

/// Whether the server cannot say which category a rule names, and has its number alone.
bool _isNumberAlone(BrandRule rule) =>
    rule.matchType == 'category' && rule.category == null && int.tryParse(rule.matchValue) != null;

/// What a rule does with what it looks for. The number of a category says that it is one by itself.
String _does(Strings strings, BrandRule rule) =>
    _isNumberAlone(rule) ? '' : '${strings.or('brands.match.${rule.matchType}', rule.matchType)} ';

/// What a rule looks for. A category is said by its name and its account: its number is another category in the next one, and
/// stands only where nobody can say which it is.
String _wanted(Strings strings, BrandRule rule) => switch (rule.category) {
  final category? => '${category.name} (${category.account})',
  null when _isNumberAlone(rule) => strings('brands.categoryNumber', {'number': rule.matchValue}),
  null => rule.matchValue,
};

/// A rule as the sentence it is. What it looks for is set apart: `PCP-` in an Arabic line reads as `-PCP` without it, which
/// is another prefix. One that is off brings nothing in, and says so here too: the row above it is read shut.
String _said(Strings strings, BrandRule rule) =>
    '${_does(strings, rule)}${isolated(_wanted(strings, rule))}'
    '${rule.isActive ? '' : ' (${amidLine(strings('brands.inactive'))})'}';

/// How many products have no brand, over every product as a dot in the colour of its own.
class _Lead extends StatelessWidget {
  const _Lead(this.book, {required this.grip});

  final BrandBook book;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final left = book.unassignedProducts;
    final hasProducts = left > 0 || book.brands.any((brand) => brand.productCount > 0);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: strings(left > 0 ? 'brands.unclaimed' : 'nav.products'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (left > 0)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Digits(Decimal.tryParse(left), style: FigureSize.lead.style(context)),
              )
            else
              ProseText(
                strings(hasProducts ? 'brands.allClaimed' : 'brands.noProducts'),
                style: context.type.headlineMedium,
              ),
            if (hasProducts) ...[const SizedBox(height: Space.four), _ProductField(book)],
            AboveGrip(grip),
          ],
        ),
      ),
    );
  }
}

/// Every product as a dot: first the open ones of no brand, which the figure over them counts, then brand by brand. A finger
/// on it reads out whose the dot under it is; the rows beneath say the same of each brand, so the field itself is heard as one
/// sentence.
class _ProductField extends StatefulWidget {
  const _ProductField(this.book);

  final BrandBook book;

  @override
  State<_ProductField> createState() => _ProductFieldState();
}

class _ProductFieldState extends State<_ProductField> {
  int? _at;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final shelves = <({String name, int count, Color? colour})>[
      if (widget.book.unassignedProducts > 0)
        (name: strings('brands.unclaimed'), count: widget.book.unassignedProducts, colour: null),
      for (final brand in widget.book.brands)
        if (brand.productCount > 0)
          (
            name: brand.label(strings.locale.languageCode),
            count: brand.productCount,
            colour: parseBrandColour(brand.colour) ?? context.hues.amber.hue,
          ),
    ];
    final all = shelves.fold(0, (sum, one) => sum + one.count);
    final each = math.max(1, (all / 200).ceil());
    final dots = [
      for (final (at, shelf) in shelves.indexed)
        for (var dot = 0; dot < (shelf.count / each).ceil(); dot++) at,
    ];
    final at = _at != null && _at! < shelves.length ? _at : null;
    final isRight = Directionality.of(context) == TextDirection.rtl;

    return LayoutBuilder(
      builder: (context, room) {
        var slot = 26.0;
        while (slot > 12 && (dots.length / (room.maxWidth ~/ slot)).ceil() > 7) {
          slot -= 1;
        }
        final line = room.maxWidth ~/ slot;
        final across = room.maxWidth / line;

        void touched(Offset place) {
          final x = isRight ? room.maxWidth - place.dx : place.dx;
          final dot = (place.dy ~/ slot) * line + (x ~/ across).clamp(0, line - 1);
          final next = dot < 0 || dot >= dots.length ? null : dots[dot];
          if (next != _at) setState(() => _at = next);
        }

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Semantics(
              image: true,
              label: [for (final shelf in shelves) '${shelf.name}: ${formats.count(shelf.count)}']
                  .join(strings.isArabic ? '، ' : ', '),
              child: GestureDetector(
                excludeFromSemantics: true,
                onTapDown: (touch) => touched(touch.localPosition),
                onHorizontalDragUpdate: (touch) => touched(touch.localPosition),
                child: CustomPaint(
                  size: Size(room.maxWidth, (dots.length / line).ceil() * slot),
                  painter: _Dots(
                    dots,
                    [for (final shelf in shelves) shelf.colour],
                    open: context.hues.amber.hue,
                    chosen: at,
                    slot: slot,
                    isRight: isRight,
                  ),
                ),
              ),
            ),
            if (at != null)
              Readout(shelves[at].name, Digits(Decimal.tryParse(shelves[at].count)))
            else if (each > 1)
              Text(
                strings('brands.eachDot', {'n': formats.count(each)}),
                style: context.type.bodySmall,
              ),
          ],
        );
      },
    );
  }
}

class _Dots extends CustomPainter {
  const _Dots(
    this.dots,
    this.colours, {
    required this.open,
    required this.chosen,
    required this.slot,
    required this.isRight,
  });

  final List<int> dots;
  final List<Color?> colours;
  final Color open;
  final int? chosen;
  final double slot;
  final bool isRight;

  @override
  void paint(Canvas canvas, Size size) {
    final line = size.width ~/ slot;
    final across = size.width / line;

    for (final (at, shelf) in dots.indexed) {
      final own = colours[shelf];
      final x = (at % line + 0.5) * across;
      final paint = Paint()
        ..color = (own ?? open).withValues(alpha: chosen == null || chosen == shelf ? 1 : 0.28);
      if (own == null) {
        paint
          ..style = PaintingStyle.stroke
          ..strokeWidth = math.max(1.5, slot * 0.1);
      }
      canvas.drawCircle(
        Offset(isRight ? size.width - x : x, (at ~/ line + 0.5) * slot),
        slot * (own == null ? 0.33 : 0.4),
        paint,
      );
    }
  }

  @override
  bool shouldRepaint(_Dots old) =>
      chosen != old.chosen ||
      slot != old.slot ||
      isRight != old.isRight ||
      open != old.open ||
      '$dots$colours' != '${old.dots}${old.colours}';
}

/// What a brand is known by: its first letter on its own colour, or on that of goods where it has none.
class _BrandMark extends StatelessWidget {
  const _BrandMark(this.name, this.colour);

  final String name;
  final String? colour;

  @override
  Widget build(BuildContext context) => switch (parseBrandColour(colour)) {
    final own? => WhoseMark(name, colour: own),
    null => Initial(name, hue: (hues) => hues.amber),
  };
}

class _RuleRow extends StatelessWidget {
  const _RuleRow({required this.rule, required this.onRemove});

  final BrandRule rule;

  /// Null for whoever may read it and take nothing away.
  final VoidCallback? onRemove;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ConstrainedBox(
      constraints: const BoxConstraints(minHeight: 44),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text.rich(
                  TextSpan(
                    children: [
                      TextSpan(text: _does(strings, rule), style: context.type.bodySmall),
                      TextSpan(
                        text: isolated(_wanted(strings, rule)),
                        style: context.type.titleSmall,
                      ),
                    ],
                  ),
                ),
                if (!rule.isActive) NewsMark(strings('brands.inactive'), news: News.watch),
                if (rule.needsAccount)
                  ProseText(strings('brands.needsAccount'), style: context.type.bodySmall),
              ],
            ),
          ),
          if (onRemove case final remove?)
            RoundAct(
              Signs.close,
              says: '${strings('brands.removeRule')}: ${isolated(_wanted(strings, rule))}',
              onPressed: remove,
            ),
        ],
      ),
    );
  }
}

/// `#rrggbb` as the owner stored it, or null when it is absent or malformed.
///
/// Stored data rather than a theme colour, so it does not move with the theme — a brand is
/// the same brand in the dark.
Color? parseBrandColour(String? raw) {
  final value = raw?.trim() ?? '';
  if (!RegExp(r'^#[0-9a-fA-F]{6}$').hasMatch(value)) return null;

  return Color(0xFF000000 | int.parse(value.substring(1), radix: 16));
}

/// What the brand sheet sends.
typedef _BrandDraft = ({
  String name,

  /// Null means "cleared", which the API spells as an explicit null.
  String? nameAr,
  String? colour,
  int? sortOrder,
});

/// What both sheets share: they stay with what was written in them until the server has taken it.
mixin _Sends<T extends StatefulWidget> on State<T> {
  bool isBusy = false;

  /// What is wrong, by the name the server has for the field.
  Map<String, String> wrong = const {};

  /// What was refused and belongs to no field.
  String? refused;

  Set<String> get fields;

  Future<void> sendIt(Future<void> Function() work) async {
    setState(() {
      isBusy = true;
      wrong = const {};
      refused = null;
    });
    try {
      await work();
      if (mounted) Navigator.of(context).pop(true);
    } on ApiException catch (error) {
      if (!mounted) return;
      Feel.refuse();
      setState(() {
        isBusy = false;
        wrong = {
          for (final MapEntry(:key, :value) in error.errors.entries)
            if (fields.contains(key) && value.isNotEmpty) key: value.first,
        };
        // What was wrong with something this sheet has no field for is said under them, and not dropped.
        final others = [
          for (final MapEntry(:key, :value) in error.errors.entries)
            if (!fields.contains(key) && value.isNotEmpty) value.first,
        ];
        refused = wrong.isEmpty
            ? error.message
            : others.isEmpty
            ? null
            : others.join(' ');
      });
    }
  }

  List<Widget> foot(BuildContext context, {required String act, required VoidCallback onSend}) {
    final strings = Strings.of(context);

    return [
      Act(strings('app.cancel'), onPressed: isBusy ? null : () => Navigator.of(context).pop(false)),
      Act(act, kind: ActKind.main, isUnderWay: isBusy, onPressed: onSend),
    ];
  }

  Widget? refusal(BuildContext context) => refused == null
      ? null
      : Semantics(
          liveRegion: true,
          child: Text(
            refused!,
            style: context.type.bodyMedium?.copyWith(color: context.hues.coral.ink),
          ),
        );
}

class _BrandSheet extends StatefulWidget {
  const _BrandSheet({required this.editing, required this.send});

  final Brand? editing;
  final Future<void> Function(_BrandDraft draft) send;

  @override
  State<_BrandSheet> createState() => _BrandSheetState();
}

class _BrandSheetState extends State<_BrandSheet> with _Sends {
  late final _name = TextEditingController(text: widget.editing?.name);
  late final _nameAr = TextEditingController(text: widget.editing?.nameAr);
  late final _sortOrder = TextEditingController(text: widget.editing?.sortOrder.toString());
  late String? _colour = widget.editing?.colour;

  /// The palette offered. Taken from the web form's own list so a brand created on a phone
  /// and one created in a browser cannot end up in two different sets of colours.
  static const _palette = [
    '#4F46E5',
    '#0891B2',
    '#B45309',
    '#7C3AED',
    '#047857',
    '#BE185D',
    '#1D4ED8',
    '#65A30D',
  ];

  @override
  Set<String> get fields => const {'name', 'name_ar', 'sort_order'};

  @override
  void dispose() {
    _name.dispose();
    _nameAr.dispose();
    _sortOrder.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final order = plainNumber(_sortOrder.text);
    final own = widget.editing?.colour;
    // A colour that was chosen at the desk is none of these, and stands before them.
    final choices = [
      if (parseBrandColour(own) != null && !_palette.contains(own!.toUpperCase())) own,
      ..._palette,
      null,
    ];

    return SheetFrame(
      title: strings(widget.editing == null ? 'brands.new' : 'brands.edit'),
      about: widget.editing == null
          ? null
          : isolated(widget.editing!.label(strings.locale.languageCode)),
      acts: foot(context, act: strings('app.save'), onSend: _submit),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.four,
        children: [
          _preview(context),
          NamedField(
            strings('brands.name'),
            wrong: wrong['name'],
            child: TextField(
              controller: _name,
              autofocus: widget.editing == null,
              textInputAction: TextInputAction.next,
              onChanged: (_) => setState(() {}),
            ),
          ),
          NamedField(
            strings('brands.nameAr'),
            isAsked: false,
            help: strings('brands.nameArHelp'),
            wrong: wrong['name_ar'],
            child: TextField(
              controller: _nameAr,
              textInputAction: TextInputAction.next,
              textDirection: TextDirection.rtl,
              onChanged: (_) => setState(() {}),
            ),
          ),
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: Space.two,
            children: [
              Text(strings('brands.colour'), style: context.type.labelMedium),
              Wrap(
                spacing: Space.two,
                runSpacing: Space.two,
                children: [
                  for (final choice in choices)
                    _ColourChoice(
                      colour: choice,
                      isChosen: _colour?.toUpperCase() == choice?.toUpperCase(),
                      onTap: () => setState(() => _colour = choice),
                    ),
                ],
              ),
            ],
          ),
          FoldRow(
            // What is wrong in it opens it.
            key: ValueKey(wrong['sort_order']),
            isOpen: wrong['sort_order'] != null,
            name: strings('brands.sortOrder'),
            figureText: order.isEmpty ? strings('brands.sortOrderLast') : order,
            within: (context) => NamedField(
              strings('brands.sortOrder'),
              isAsked: false,
              help: strings('brands.sortOrderHelp'),
              wrong: wrong['sort_order'],
              child: TextField(
                controller: _sortOrder,
                keyboardType: TextInputType.number,
                onChanged: (_) => setState(() {}),
              ),
            ),
          ),
          ?refusal(context),
          if (widget.editing == null)
            ProseText(strings('brands.createFollows'), style: context.type.bodySmall),
        ],
      ),
    );
  }

  /// The brand as its row will read, from the first letter on.
  Widget _preview(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = _nameAr.text.trim();
    final latin = _name.text.trim();
    final name = strings.isArabic && arabic.isNotEmpty ? arabic : latin;
    final own = parseBrandColour(_colour);

    return Tile(
      rank: Rank.lead,
      child: Builder(
        builder: (context) => ExcludeSemantics(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Row(
                spacing: Space.three,
                children: [
                  _BrandMark(name.isEmpty ? '·' : name, _colour),
                  Expanded(
                    child: name.isEmpty
                        ? Text(
                            strings('brands.name'),
                            style: context.type.titleLarge?.copyWith(color: context.shades.text3),
                          )
                        : NameText(name, style: context.type.titleLarge),
                  ),
                ],
              ),
              Row(
                spacing: Space.one,
                children: [
                  for (var dot = 0; dot < 12; dot++)
                    Expanded(
                      child: AspectRatio(
                        aspectRatio: 1,
                        child: DecoratedBox(
                          decoration: bead(context, own ?? context.hues.amber.hue),
                        ),
                      ),
                    ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }

  void _submit() {
    final strings = Strings.of(context);
    final name = _name.text.trim();
    final arabic = _nameAr.text.trim();
    final written = plainNumber(_sortOrder.text);
    final order = int.tryParse(written);
    final isOrder = written.isEmpty || (order != null && order >= 0 && order <= 999);

    if (name.isEmpty || !isOrder) {
      Feel.refuse();
      setState(
        () => wrong = {
          if (name.isEmpty) 'name': strings('brands.nameRequired'),
          if (!isOrder) 'sort_order': strings('brands.sortOrderRange'),
        },
      );

      return;
    }

    sendIt(
      () => widget.send((
        name: name,
        nameAr: arabic.isEmpty ? null : arabic,
        colour: _colour,
        sortOrder: order,
      )),
    );
  }
}

class _ColourChoice extends StatelessWidget {
  const _ColourChoice({required this.colour, required this.isChosen, required this.onTap});

  final String? colour;
  final bool isChosen;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final own = parseBrandColour(colour);

    return Semantics(
      button: true,
      selected: isChosen,
      inMutuallyExclusiveGroup: true,
      label: colour ?? Strings.of(context)('brands.noColour'),
      child: InkWell(
        onTap: onTap,
        customBorder: const CircleBorder(),
        child: Container(
          width: 48,
          height: 48,
          padding: const EdgeInsets.all(Space.one),
          decoration: isChosen ? bead(context, null, edge: context.shades.text, width: 2.5) : null,
          child: DecoratedBox(
            decoration: bead(context, own),
            child: Icon(
              own == null ? Signs.ban : Signs.check,
              size: 20,
              // White on every colour of the palette: each clears 4.5:1 against it.
              color: own == null
                  ? context.shades.text2
                  : isChosen
                  ? const Color(0xFFFFFFFF)
                  : Colors.transparent,
            ),
          ),
        ),
      ),
    );
  }
}

class _RuleSheet extends StatefulWidget {
  const _RuleSheet({required this.brand, required this.book, required this.send});

  final Brand brand;
  final BrandBook book;
  final Future<void> Function(String type, String value, int? accountId) send;

  @override
  State<_RuleSheet> createState() => _RuleSheetState();
}

class _RuleSheetState extends State<_RuleSheet> with _Sends {
  final _value = TextEditingController();
  late String _matchType = _offered.firstOrNull ?? 'sku_prefix';
  BrandCategory? _category;

  bool get _isByCategory => _matchType == 'category';

  /// `explicit` is not offered. It names one product at a time, which is the long two-pane
  /// search the web form is for; a phone offers the three rules that claim a set in one line.
  List<String> get _offered =>
      widget.book.matchTypes.where((type) => type != 'explicit').toList(growable: false);

  @override
  Set<String> get fields => {'match_value', if (_isByCategory) 'odoo_connection_id'};

  @override
  void dispose() {
    _value.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final name = widget.brand.label(strings.locale.languageCode);

    return SheetFrame(
      title: strings('brands.addRule'),
      about: isolated(name),
      acts: foot(context, act: strings('app.save'), onSend: _submit),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.four,
        children: [
          Column(
            children: [
              for (final type in _offered)
                ChoiceRow(
                  strings.or('brands.match.$type', type),
                  about: strings.or('brands.matchHelp.$type', ''),
                  isRinged: true,
                  isChosen: type == _matchType,
                  onTap: () => setState(() {
                    _matchType = type;
                    wrong = const {};
                    refused = null;
                  }),
                ),
            ],
          ),
          // The field is called by the choice, so that the two read as the rule they make.
          if (_isByCategory)
            PressField(
              key: const ValueKey('rule-category'),
              label: strings('brands.match.category'),
              isNamedOver: true,
              value: switch (_category) {
                final category? => isolated('${category.name} (${category.account})'),
                null => null,
              },
              hint: widget.book.categories.isEmpty ? strings('brands.noCategories') : null,
              error: wrong.isEmpty ? null : wrong.values.join(' '),
              onTap: widget.book.categories.isEmpty ? null : _choose,
            )
          else
            NamedField(
              strings.or('brands.match.$_matchType', _matchType),
              wrong: wrong['match_value'],
              child: TextField(
                controller: _value,
                textInputAction: TextInputAction.done,
                onSubmitted: (_) => _submit(),
              ),
            ),
          ?refusal(context),
          ProseText(
            strings('brands.addRuleLead', {'name': isolated(name)}),
            style: context.type.bodySmall,
          ),
        ],
      ),
    );
  }

  /// By the name and the account together: the same number is another category in the next account.
  Future<void> _choose() async {
    final all = widget.book.categories;
    final strings = Strings.of(context);
    String sent(BrandCategory one) => '${one.accountId}:${one.number}';
    // One account behind all of them is said once over the list.
    final isOneAccount = {for (final one in all) one.accountId}.length == 1;
    final picked = await chooseOne(
      context,
      title: strings('brands.match.category'),
      about: isOneAccount ? '${strings('odoo.which')}: ${isolated(all.first.account)}' : null,
      choices: [for (final one in all) (sent(one), one.name, isOneAccount ? null : one.account)],
      chosen: switch (_category) {
        final category? => sent(category),
        null => null,
      },
    );
    if (picked == null || !mounted) return;
    setState(() {
      _category = all.firstWhere((one) => sent(one) == picked.$1);
      wrong = const {};
    });
  }

  void _submit() {
    final category = _isByCategory ? _category : null;
    final value = _isByCategory ? category?.number ?? '' : _value.text.trim();
    if (value.isEmpty) {
      Feel.refuse();
      setState(() => wrong = {'match_value': Strings.of(context)('brands.matchValueRequired')});

      return;
    }

    sendIt(() => widget.send(_matchType, value, category?.accountId));
  }
}
