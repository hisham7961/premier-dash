/// A page of the Legal & Compliance Center: its title, the center's navigation, whose filings it
/// reads, and its regions. `README.md` beside this file shows how a page is put together.
library;

import 'package:flutter/foundation.dart' show setEquals;
import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../state/app_state.dart';
import '../../../state/legal_scope.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../filter_sheet.dart';
import 'legal_modules.dart';
import 'legal_nav.dart';
import 'what_it_needs.dart';

/// What a page is about: the legal entity and the filing period its reader chose.
class LegalSubject {
  const LegalSubject._(this._entity, this._period, this.directory);

  final Map<String, dynamic>? _entity;
  final FilingPeriod? _period;

  /// The chosen row of `GET /legal/entities`. For a page built with `entity: true`.
  Map<String, dynamic> get entity => _entity!;
  int get entityId => (entity['id'] as num).toInt();

  /// For a page built with `period: true`.
  FilingPeriod get period => _period!;

  /// The whole answer the entity was chosen from, for the page that counts them.
  final Map<String, dynamic> directory;
}

class LegalPage extends StatefulWidget {
  const LegalPage({
    super.key,
    required this.module,
    required this.title,
    required this.auth,
    required this.filters,
    required this.regions,
    this.entity = false,
    this.period = false,
    this.now,
    this.actions = const [],
    this.floatingAction,
  });

  final LegalModule module;
  final String title;
  final AuthController auth;
  final FiltersController filters;

  /// What the page shows, one under the other. Built anew, with nothing kept, whenever the
  /// entity, the period or the companies change.
  final List<Widget> Function(BuildContext context, LegalSubject subject) regions;

  /// The page answers for one legal entity, and shows its regions only once there is one.
  final bool entity;

  /// The page answers for one filing period.
  final bool period;

  /// The day the periods on offer are counted back from. Stated by a test; today otherwise.
  final DateTime? now;

  final List<Widget> actions;
  final Widget? floatingAction;

  @override
  State<LegalPage> createState() => _LegalPageState();
}

class _LegalPageState extends State<LegalPage> {
  late final List<FilingPeriod> _periods = FilingPeriod.around(
    widget.now ?? Formats.toBusiness(DateTime.now()),
  );

  late Set<int> _companies = {...widget.filters.companyIds};

  LegalScope get _scope => widget.filters.legal;

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(_onFilters);
    _scope.addListener(_onChoice);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_onFilters);
    _scope.removeListener(_onChoice);
    super.dispose();
  }

  void _onChoice() => setState(() {});

  /// Which companies are read decides what this page may show. The dates and the currency of the
  /// reporting screens do not.
  void _onFilters() {
    if (setEquals(_companies, widget.filters.companyIds)) return;
    setState(() => _companies = {...widget.filters.companyIds});
  }

  String get _companiesKey => (_companies.toList()..sort()).join(',');

  /// Asked here as well as by the navigation, because a page is also opened from an alert, a task or
  /// a search hit, and a role can be taken away while the page is on the screen.
  bool get _permitted {
    final reader = widget.auth.user;

    return reader != null && widget.module.permissions.every(reader.can);
  }

  /// Turned off for everything this reader can open. An alert or a link still reaches the page.
  bool get _isOff => widget.auth.user?.partsOff.contains(widget.module.name) ?? false;

  bool get _isOpen => _permitted && !_isOff;

  Future<Map<String, dynamic>> _directory() async {
    final companies = {..._companies};
    final answer = await LegalRepository(widget.auth.api).entities();
    _scope.remember(companies, answer);

    return answer;
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: ScreenTitle(widget.title),
      actions: [
        if (_isOpen) ...widget.actions,
        ScopePill(filters: widget.filters, compact: true),
      ],
    ),
    floatingActionButton: _isOpen ? widget.floatingAction : null,
    body: SectionedPage(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          LegalNav(current: widget.module, auth: widget.auth, filters: widget.filters),
          if (!_isOpen)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 28),
              child: StateBlock(state: _permitted ? LoadState.off : LoadState.forbidden),
            )
          else if (widget.entity)
            AsyncSection<Map<String, dynamic>>(
              key: ValueKey(_companiesKey),
              initial: _scope.directoryFor(_companies),
              load: _directory,
              rows: 4,
              panel: true,
              builder: _forEntity,
            )
          else
            _regions(context, null, const {}),
        ],
      ),
    ),
  );

  Widget _forEntity(BuildContext context, Map<String, dynamic> directory) {
    final strings = Strings.of(context);
    final rows = [
      for (final row in listOf(directory['data']).whereType<Map<dynamic, dynamic>>())
        row.cast<String, dynamic>(),
    ];
    final entity = _scope.entityIn(rows);

    if (entity == null) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 28),
        child: StateBlock(
          state: LoadState.empty,
          title: strings('legal.frame.noEntity'),
          body: strings('legal.frame.noEntityBody'),
        ),
      );
    }

    return _regions(context, entity, directory, entities: rows);
  }

  Widget _regions(
    BuildContext context,
    Map<String, dynamic>? entity,
    Map<String, dynamic> directory, {
    List<Map<String, dynamic>> entities = const [],
  }) {
    final period = widget.period ? _scope.periodIn(_periods) : null;
    // One company can be without a part of the center that the next one has.
    final isOff = listOf(entity?['parts_off']).contains(widget.module.name);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (entity != null || period != null) ...[
          _Choices(
            entity: entity,
            entities: entities,
            period: period,
            periods: _periods,
            scope: _scope,
          ),
          const SizedBox(height: 14),
        ],
        // Named by what the page is about, so that nothing below outlives it: one company's figures
        // never stand under another's name, even while the next ones are on their way.
        Column(
          key: ValueKey('$_companiesKey/${entity?['id']}/${period?.key}'),
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 14,
          children: isOff
              ? const [
                  Padding(
                    padding: EdgeInsets.symmetric(vertical: 28),
                    child: StateBlock(state: LoadState.off),
                  ),
                ]
              : widget.regions(context, LegalSubject._(entity, period, directory)),
        ),
        if (!isOff && !needNothing.contains(widget.module)) ...[
          const SizedBox(height: 14),
          WhatItNeeds(module: widget.module, auth: widget.auth, filters: widget.filters),
        ],
      ],
    );
  }
}

/// The two choices the center remembers from page to page, and whose books stand behind them.
class _Choices extends StatelessWidget {
  const _Choices({
    required this.entity,
    required this.entities,
    required this.period,
    required this.periods,
    required this.scope,
  });

  final Map<String, dynamic>? entity;
  final List<Map<String, dynamic>> entities;
  final FilingPeriod? period;
  final List<FilingPeriod> periods;
  final LegalScope scope;

  /// A legal entity and an Odoo company are different things: one with no verified link has no
  /// figures at all, and a reader who is not told that takes the page for a broken one.
  static String _books(Strings strings, Map<String, dynamic> entity) {
    if (entity['kind'] == 'planned') return strings('legal.frame.planned');

    final names = booksOf(entity);
    if (names.isEmpty) {
      return strings(booksAreKept(entity) ? 'legal.frame.closedBooks' : 'legal.frame.noBooks');
    }

    return strings('legal.frame.books', {
      'companies': Formats(strings.locale.languageCode)
          .list([for (final name in names) isolated(name)]),
    });
  }

  Future<void> _chooseEntity(BuildContext context, Strings strings) async {
    final chosen = await showChoiceSheet<int>(
      context,
      title: strings('legal.frame.entity'),
      value: (entity!['id'] as num).toInt(),
      choices: [
        for (final row in entities)
          ((row['id'] as num).toInt(), legalEntityName(strings, row), _books(strings, row)),
      ],
    );
    if (chosen != null) scope.chooseEntity(chosen);
  }

  Future<void> _choosePeriod(BuildContext context, Strings strings) async {
    final chosen = await showChoiceSheet<String>(
      context,
      title: strings('legal.frame.period'),
      value: period!.key,
      choices: [for (final row in periods) (row.key, row.label(strings), null)],
    );
    if (chosen != null) scope.choosePeriod(chosen);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final stacked = MediaQuery.textScalerOf(context).scale(10) > 13;

    final cells = [
      if (entity != null)
        _Choice(
          label: strings('legal.frame.entity'),
          value: isolated(legalEntityName(strings, entity!)),
          onTap: entities.length < 2 ? null : () => _chooseEntity(context, strings),
        ),
      if (period != null)
        _Choice(
          label: strings('legal.frame.period'),
          value: period!.label(strings),
          onTap: () => _choosePeriod(context, strings),
        ),
    ];

    return Card(
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (stacked || cells.length < 2)
            for (final (index, cell) in cells.indexed) ...[if (index > 0) const Divider(), cell]
          else
            IntrinsicHeight(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Expanded(flex: 3, child: cells.first),
                  const VerticalDivider(width: 1),
                  Expanded(flex: 2, child: cells.last),
                ],
              ),
            ),
          if (entity != null) ...[
            const Divider(),
            Padding(
              padding: const EdgeInsets.fromLTRB(14, 9, 14, 10),
              child: Text(
                _books(strings, entity!),
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
            ),
          ],
        ],
      ),
    );
  }
}

class _Choice extends StatelessWidget {
  const _Choice({required this.label, required this.value, required this.onTap});

  final String label;
  final String value;

  /// Null where there is nothing else to choose.
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);

    return Semantics(
      button: onTap != null,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsetsDirectional.fromSTEB(14, 10, 8, 10),
          child: Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(label, style: theme.textTheme.bodySmall?.copyWith(color: colors.muted)),
                    const SizedBox(height: 1),
                    Text(value, style: theme.textTheme.titleMedium),
                  ],
                ),
              ),
              if (onTap != null) Icon(Icons.expand_more_rounded, size: 20, color: colors.muted),
            ],
          ),
        ),
      ),
    );
  }
}
