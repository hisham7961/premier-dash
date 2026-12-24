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
/// Assigning individual products to a brand by hand is not here. That is a long two-pane
/// search on the web, and a rule — `sku_prefix`, `category`, `name_contains` — is how an owner
/// expresses the same intent in one line. The explicit list stays a desk task.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/brands.dart';
import '../../models/sources.dart' show plainNumber;
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';

class BrandsScreen extends StatefulWidget {
  const BrandsScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<BrandsScreen> createState() => _BrandsScreenState();
}

class _BrandsScreenState extends State<BrandsScreen> {
  final _view = GlobalKey<AsyncViewState<BrandBook>>();

  bool get _canManage => widget.auth.user?.can('products.manage_brands') ?? false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: AppBar(title: Text(strings('brands.title'))),
      floatingActionButton: _canManage
          ? FloatingActionButton.extended(
              onPressed: _create,
              icon: const UprightIcon(Icons.add_rounded),
              label: Text(strings('brands.new')),
            )
          : null,
      body: AsyncView<BrandBook>(
        key: _view,
        load: widget.auth.brands.list,
        builder: (context, book, state) => RefreshIndicator(
          onRefresh: () async => _view.currentState?.refresh(),
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 96),
            children: [
              Padding(
                padding: const EdgeInsetsDirectional.only(bottom: 12),
                child: Text(
                  strings('brands.lead'),
                  style: Theme.of(context).textTheme.bodySmall
                      ?.copyWith(color: PremierColors.of(context).muted),
                ),
              ),
              if (book.unassignedProducts > 0)
                Padding(
                  padding: const EdgeInsetsDirectional.only(bottom: 12),
                  child: _Unassigned(count: book.unassignedProducts),
                ),
              if (book.brands.isEmpty)
                StateBlock(
                  state: LoadState.empty,
                  title: strings('brands.noneTitle'),
                  body: strings('brands.noneBody'),
                )
              else
                for (final brand in book.brands)
                  Padding(
                    padding: const EdgeInsetsDirectional.only(bottom: 12),
                    child: _BrandCard(
                      brand: brand,
                      matchTypes: book.matchTypes,
                      canManage: _canManage,
                      onEdit: () => _edit(brand),
                      onToggle: (active) => _setActive(brand, active),
                      onDelete: () => _delete(brand),
                      onAddRule: () => _addRule(brand, book.matchTypes),
                      onRemoveRule: (rule) => _removeRule(brand, rule),
                    ),
                  ),
            ],
          ),
        ),
      ),
    );
  }

  /// Runs [work], reports whatever the server said, and reloads on success.
  ///
  /// The server's own message is shown rather than a sentence of this screen's: a brand name
  /// that is already taken, or a colour that is not six hex digits, is something the API
  /// knows precisely and the handset would only paraphrase.
  Future<bool> _submit(Future<void> Function() work, {String? done}) async {
    final messenger = ScaffoldMessenger.of(context);
    final failed = PremierColors.of(context).negative;

    try {
      await work();
      if (!mounted) return false;
      if (done != null) messenger.showSnackBar(SnackBar(content: Text(done)));
      _view.currentState?.refresh();

      return true;
    } on ApiException catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(error.message), backgroundColor: failed));

      return false;
    }
  }

  Future<void> _create() async {
    final saved = await showModalBottomSheet<_BrandDraft>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (sheetContext) => const _BrandSheet(),
    );
    if (saved == null || !mounted) return;

    final strings = Strings.of(context);
    await _submit(
      () => widget.auth.brands.create(
        name: saved.name,
        nameAr: saved.nameAr,
        colour: saved.colour,
        sortOrder: saved.sortOrder,
      ),
      done: strings('brands.created'),
    );
  }

  Future<void> _edit(Brand brand) async {
    final saved = await showModalBottomSheet<_BrandDraft>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (sheetContext) => _BrandSheet(editing: brand),
    );
    if (saved == null || !mounted) return;

    final strings = Strings.of(context);
    await _submit(
      () => widget.auth.brands.update(
        brand.id,
        name: saved.name,
        nameAr: saved.nameAr,
        clearNameAr: saved.nameAr == null,
        colour: saved.colour,
        clearColour: saved.colour == null,
        sortOrder: saved.sortOrder,
      ),
      done: strings('brands.saved'),
    );
  }

  Future<void> _setActive(Brand brand, bool active) async {
    final strings = Strings.of(context);
    await _submit(
      () => widget.auth.brands.update(brand.id, isActive: active),
      done: strings(active ? 'brands.activated' : 'brands.deactivated'),
    );
  }

  /// Delete, or — when the server refuses because products carry it — offer to deactivate.
  Future<void> _delete(Brand brand) async {
    final strings = Strings.of(context);

    if (brand.productCount > 0) {
      // The server would refuse this, and it is better to say so before asking than to ask,
      // send, and come back with an error. The offer is the action that will work.
      final deactivate = await _ask(
        title: strings('brands.cannotDeleteTitle'),
        body: strings('brands.cannotDeleteBody', {'count': '${brand.productCount}'}),
        confirm: strings('brands.deactivate'),
      );
      if (deactivate && mounted) await _setActive(brand, false);

      return;
    }

    final sure = await _ask(
      title: strings('brands.deleteTitle'),
      body: strings('brands.deleteBody', {'name': brand.name}),
      confirm: strings('brands.delete'),
      destructive: true,
    );
    if (!sure || !mounted) return;

    await _submit(() => widget.auth.brands.remove(brand.id), done: strings('brands.deleted'));
  }

  Future<void> _addRule(Brand brand, List<String> matchTypes) async {
    final rule = await showModalBottomSheet<_RuleDraft>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (sheetContext) => _RuleSheet(brand: brand, matchTypes: matchTypes),
    );
    if (rule == null || !mounted) return;

    final strings = Strings.of(context);
    await _submit(
      () => widget.auth.brands.addRule(
        brand.id,
        matchType: rule.matchType,
        matchValue: rule.matchValue,
      ),
      done: strings('brands.ruleAdded'),
    );
  }

  Future<void> _removeRule(Brand brand, BrandRule rule) async {
    final strings = Strings.of(context);
    final sure = await _ask(
      title: strings('brands.removeRuleTitle'),
      body: strings('brands.removeRuleBody', {'value': rule.matchValue}),
      confirm: strings('brands.removeRule'),
      destructive: true,
    );
    if (!sure || !mounted) return;

    await _submit(
      () => widget.auth.brands.removeRule(brand.id, rule.id),
      done: strings('brands.ruleRemoved'),
    );
  }

  Future<bool> _ask({
    required String title,
    required String body,
    required String confirm,
    bool destructive = false,
  }) async {
    final strings = Strings.of(context);
    final danger = PremierColors.of(context).negative;

    final answer = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: Text(title),
        content: Text(body),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: Text(strings('app.cancel')),
          ),
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            style: destructive ? TextButton.styleFrom(foregroundColor: danger) : null,
            child: Text(confirm),
          ),
        ],
      ),
    );

    return answer ?? false;
  }
}

/// How many products no rule has claimed.
class _Unassigned extends StatelessWidget {
  const _Unassigned({required this.count});

  final int count;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final colors = PremierColors.of(context);

    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: colors.info.withValues(alpha: 0.10),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: colors.info.withValues(alpha: 0.30)),
      ),
      child: Row(
        children: [
          UprightIcon(Icons.inventory_2_outlined, size: 18, color: colors.info),
          const SizedBox(width: 10),
          Expanded(
            child: Text(
              strings('brands.unassigned', {'count': formats.count(count)}),
              style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.text),
            ),
          ),
        ],
      ),
    );
  }
}

class _BrandCard extends StatelessWidget {
  const _BrandCard({
    required this.brand,
    required this.matchTypes,
    required this.canManage,
    required this.onEdit,
    required this.onToggle,
    required this.onDelete,
    required this.onAddRule,
    required this.onRemoveRule,
  });

  final Brand brand;
  final List<String> matchTypes;
  final bool canManage;
  final VoidCallback onEdit;
  final void Function(bool active) onToggle;
  final VoidCallback onDelete;
  final VoidCallback onAddRule;
  final void Function(BrandRule rule) onRemoveRule;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final colors = PremierColors.of(context);

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              _Swatch(colour: brand.colour),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      isolated(brand.label(strings.locale.languageCode)),
                      style: Theme.of(context).textTheme.titleMedium,
                    ),
                    const SizedBox(height: 2),
                    Text(
                      strings('brands.products', {'count': formats.count(brand.productCount)}),
                      style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.subtle),
                    ),
                  ],
                ),
              ),
              // The word, not only the colour: a chip that said "active" by being green alone
              // would say nothing to a reader who cannot tell it from the red one.
              if (!brand.isActive) StatusChip(strings('brands.inactive'), tone: colors.muted),
              // Deactivating and deleting live behind the overflow rather than beside Edit.
              // Four buttons per card wrapped onto two lines and took as much height as the
              // brand itself, and a permanent red "Delete" shouted from every card —
              // including the ones where it is refused, which is most of them.
              if (canManage)
                PopupMenuButton<String>(
                  tooltip: strings('brands.more'),
                  icon: UprightIcon(Icons.more_vert_rounded, size: 20, color: colors.subtle),
                  onSelected: (choice) => switch (choice) {
                    'toggle' => onToggle(!brand.isActive),
                    _ => onDelete(),
                  },
                  itemBuilder: (menuContext) => [
                    PopupMenuItem(
                      value: 'toggle',
                      child: Row(
                        children: [
                          UprightIcon(
                            brand.isActive
                                ? Icons.visibility_off_outlined
                                : Icons.visibility_outlined,
                            size: 18,
                          ),
                          const SizedBox(width: 10),
                          Text(strings(brand.isActive ? 'brands.deactivate' : 'brands.activate')),
                        ],
                      ),
                    ),
                    PopupMenuItem(
                      value: 'delete',
                      child: Row(
                        children: [
                          UprightIcon(
                            Icons.delete_outline_rounded,
                            size: 18,
                            color: colors.negative,
                          ),
                          const SizedBox(width: 10),
                          Text(strings('brands.delete'), style: TextStyle(color: colors.negative)),
                        ],
                      ),
                    ),
                  ],
                ),
            ],
          ),
          if (brand.rules.isNotEmpty) ...[
            const SizedBox(height: 14),
            Text(
              strings('brands.rules'),
              style: Theme.of(context).textTheme.labelMedium?.copyWith(color: colors.muted),
            ),
            const SizedBox(height: 6),
            for (final rule in brand.rules)
              Padding(
                padding: const EdgeInsetsDirectional.only(bottom: 6),
                child: _RuleRow(
                  rule: rule,
                  canManage: canManage,
                  onRemove: () => onRemoveRule(rule),
                ),
              ),
          ],
          // The two things an owner does often. The rest is in the overflow. A `Wrap` rather
          // than a `Row` because at a reader's 1.5x text size the two labels are wider than
          // a phone, and this app is read by people who have turned the text up.
          if (canManage) ...[
            const SizedBox(height: 6),
            Wrap(
              spacing: 8,
              runSpacing: 4,
              children: [
                TextButton.icon(
                  onPressed: onEdit,
                  icon: const UprightIcon(Icons.edit_outlined, size: 18),
                  label: Text(strings('app.edit')),
                ),
                TextButton.icon(
                  onPressed: onAddRule,
                  icon: const UprightIcon(Icons.rule_rounded, size: 18),
                  label: Text(strings('brands.addRule')),
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

class _RuleRow extends StatelessWidget {
  const _RuleRow({required this.rule, required this.canManage, required this.onRemove});

  final BrandRule rule;
  final bool canManage;
  final VoidCallback onRemove;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);

    return Row(
      children: [
        Expanded(
          child: Text.rich(
            TextSpan(
              children: [
                TextSpan(
                  text: strings.or('brands.match.${rule.matchType}', rule.matchType),
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
                ),
                const TextSpan(text: '  '),
                TextSpan(
                  // A SKU prefix is an identifier, and `PCP-` inside an Arabic line renders
                  // as `-PCP` without this: the trailing hyphen is a neutral and takes the
                  // paragraph's direction. A `TextSpan` cannot hold a `Directionality`, so
                  // the isolate goes in the string.
                  text: isolated(rule.matchValue),
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(
                    color: colors.text,
                    fontWeight: FontWeight.w600,
                    fontFeatures: const [FontFeature.tabularFigures()],
                  ),
                ),
              ],
            ),
          ),
        ),
        if (canManage)
          IconButton(
            onPressed: onRemove,
            iconSize: 18,
            visualDensity: VisualDensity.compact,
            tooltip: strings('brands.removeRule'),
            icon: UprightIcon(Icons.close_rounded, size: 18, color: colors.subtle),
          ),
      ],
    );
  }
}

/// The brand's own colour, or an outline when it has none.
class _Swatch extends StatelessWidget {
  const _Swatch({required this.colour});

  final String? colour;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);
    final parsed = parseBrandColour(colour);

    return Container(
      width: 28,
      height: 28,
      decoration: BoxDecoration(
        color: parsed,
        borderRadius: BorderRadius.circular(8),
        border: parsed == null ? Border.all(color: colors.subtle) : null,
      ),
      child: parsed == null
          ? UprightIcon(Icons.label_outline_rounded, size: 16, color: colors.subtle)
          : null,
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

/// What the brand sheet hands back.
class _BrandDraft {
  const _BrandDraft({required this.name, this.nameAr, this.colour, this.sortOrder});

  final String name;

  /// Null means "cleared", which the API spells as an explicit null.
  final String? nameAr;
  final String? colour;
  final int? sortOrder;
}

class _BrandSheet extends StatefulWidget {
  const _BrandSheet({this.editing});

  final Brand? editing;

  @override
  State<_BrandSheet> createState() => _BrandSheetState();
}

class _BrandSheetState extends State<_BrandSheet> {
  final _form = GlobalKey<FormState>();
  late final TextEditingController _name;
  late final TextEditingController _nameAr;
  late final TextEditingController _sortOrder;
  late String? _colour;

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
  void initState() {
    super.initState();
    final editing = widget.editing;
    _name = TextEditingController(text: editing?.name ?? '');
    _nameAr = TextEditingController(text: editing?.nameAr ?? '');
    _sortOrder = TextEditingController(text: editing == null ? '' : '${editing.sortOrder}');
    _colour = editing?.colour;
  }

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
    final colors = PremierColors.of(context);

    return Padding(
      padding: EdgeInsets.fromLTRB(16, 0, 16, MediaQuery.viewInsetsOf(context).bottom + 24),
      child: SingleChildScrollView(
        child: Form(
          key: _form,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                strings(widget.editing == null ? 'brands.new' : 'brands.edit'),
                style: Theme.of(context).textTheme.titleLarge,
              ),
              const SizedBox(height: 16),
              TextFormField(
                controller: _name,
                autofocus: widget.editing == null,
                textInputAction: TextInputAction.next,
                decoration: InputDecoration(labelText: strings('brands.name')),
                validator: (value) =>
                    (value ?? '').trim().isEmpty ? strings('brands.nameRequired') : null,
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _nameAr,
                textInputAction: TextInputAction.next,
                textDirection: TextDirection.rtl,
                decoration: InputDecoration(
                  labelText: strings('brands.nameAr'),
                  helperText: strings('brands.nameArHelp'),
                  helperMaxLines: 3,
                ),
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _sortOrder,
                keyboardType: TextInputType.number,
                decoration: InputDecoration(
                  labelText: strings('brands.sortOrder'),
                  helperText: strings('brands.sortOrderHelp'),
                  helperMaxLines: 3,
                ),
                validator: (value) {
                  final text = plainNumber(value);
                  if (text.isEmpty) return null;
                  final number = int.tryParse(text);

                  return number == null || number < 0 || number > 999
                      ? strings('brands.sortOrderRange')
                      : null;
                },
              ),
              const SizedBox(height: 16),
              Text(
                strings('brands.colour'),
                style: Theme.of(context).textTheme.labelMedium?.copyWith(color: colors.muted),
              ),
              const SizedBox(height: 8),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: [
                  for (final choice in _palette)
                    _ColourChoice(
                      colour: choice,
                      selected: _colour?.toUpperCase() == choice,
                      onTap: () => setState(() => _colour = choice),
                    ),
                  _ColourChoice(
                    colour: null,
                    selected: _colour == null,
                    onTap: () => setState(() => _colour = null),
                  ),
                ],
              ),
              const SizedBox(height: 24),
              SizedBox(
                width: double.infinity,
                child: FilledButton(onPressed: _submit, child: Text(strings('app.save'))),
              ),
            ],
          ),
        ),
      ),
    );
  }

  void _submit() {
    if (!(_form.currentState?.validate() ?? false)) return;

    final arabic = _nameAr.text.trim();
    final order = int.tryParse(plainNumber(_sortOrder.text));

    Navigator.of(context).pop(
      _BrandDraft(
        name: _name.text.trim(),
        nameAr: arabic.isEmpty ? null : arabic,
        colour: _colour,
        sortOrder: order,
      ),
    );
  }
}

class _ColourChoice extends StatelessWidget {
  const _ColourChoice({required this.colour, required this.selected, required this.onTap});

  final String? colour;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final parsed = parseBrandColour(colour);

    return Semantics(
      selected: selected,
      label: colour ?? strings('brands.noColour'),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(10),
        // 44 is the smallest a thumb should have to find, and a colour swatch is a target
        // like any other.
        child: Container(
          width: 44,
          height: 44,
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: parsed,
            borderRadius: BorderRadius.circular(10),
            border: Border.all(
              color: selected ? colors.text : colors.subtle,
              width: selected ? 2.4 : 1,
            ),
          ),
          child: parsed == null
              ? UprightIcon(Icons.block_rounded, size: 18, color: colors.subtle)
              : selected
              // White on every colour in the palette: each clears 4.5:1 against it, which is
              // why the palette is the product's series ramp rather than a lighter set.
              ? const UprightIcon(Icons.check_rounded, size: 20, color: Color(0xFFFFFFFF))
              : null,
        ),
      ),
    );
  }
}

class _RuleDraft {
  const _RuleDraft({required this.matchType, required this.matchValue});

  final String matchType;
  final String matchValue;
}

class _RuleSheet extends StatefulWidget {
  const _RuleSheet({required this.brand, required this.matchTypes});

  final Brand brand;
  final List<String> matchTypes;

  @override
  State<_RuleSheet> createState() => _RuleSheetState();
}

class _RuleSheetState extends State<_RuleSheet> {
  final _form = GlobalKey<FormState>();
  final _value = TextEditingController();
  late String _matchType;

  /// `explicit` is not offered. It names one product at a time, which is the long two-pane
  /// search the web form is for; a phone offers the three rules that claim a set in one line.
  List<String> get _offered =>
      widget.matchTypes.where((type) => type != 'explicit').toList(growable: false);

  @override
  void initState() {
    super.initState();
    _matchType = _offered.isEmpty ? 'sku_prefix' : _offered.first;
  }

  @override
  void dispose() {
    _value.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);

    return Padding(
      padding: EdgeInsets.fromLTRB(16, 0, 16, MediaQuery.viewInsetsOf(context).bottom + 24),
      child: SingleChildScrollView(
        child: Form(
          key: _form,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(strings('brands.addRule'), style: Theme.of(context).textTheme.titleLarge),
              const SizedBox(height: 4),
              Text(
                strings('brands.addRuleLead', {'name': widget.brand.name}),
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
              const SizedBox(height: 16),
              RadioGroup<String>(
                groupValue: _matchType,
                onChanged: (chosen) => setState(() => _matchType = chosen ?? _matchType),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    for (final type in _offered)
                      RadioListTile<String>(
                        value: type,
                        contentPadding: EdgeInsets.zero,
                        title: Text(strings.or('brands.match.$type', type)),
                        subtitle: Text(
                          strings.or('brands.matchHelp.$type', ''),
                          style: Theme.of(context).textTheme.bodySmall
                              ?.copyWith(color: colors.subtle),
                        ),
                      ),
                  ],
                ),
              ),
              const SizedBox(height: 8),
              TextFormField(
                controller: _value,
                autofocus: true,
                decoration: InputDecoration(labelText: strings('brands.matchValue')),
                validator: (value) =>
                    (value ?? '').trim().isEmpty ? strings('brands.matchValueRequired') : null,
              ),
              const SizedBox(height: 24),
              SizedBox(
                width: double.infinity,
                child: FilledButton(onPressed: _submit, child: Text(strings('app.save'))),
              ),
            ],
          ),
        ),
      ),
    );
  }

  void _submit() {
    if (!(_form.currentState?.validate() ?? false)) return;

    Navigator.of(context).pop(_RuleDraft(matchType: _matchType, matchValue: _value.text.trim()));
  }
}
