/// A page of the Legal & Compliance Center: its title, the center's navigation, whose filings it
/// reads, and its regions. `README.md` beside this file shows how a page is put together.
library;

import 'package:flutter/foundation.dart' show setEquals;
import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../core/formats.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../state/app_state.dart';
import '../../../state/legal_scope.dart';
import '../../kit/kit.dart';
import '../../widgets/states.dart';
import '../center/center_frame.dart';
import '../filter_sheet.dart';
import 'legal_modules.dart';
import 'legal_nav.dart';
import 'legal_view.dart';
import 'market_pieces.dart' show Rights;
import 'register_at_rest.dart';
import 'what_it_needs.dart';
import 'whose_company.dart';

/// What a page is about: the legal entity and the filing period its reader chose, and what its
/// registers are narrowed to.
class LegalSubject {
  const LegalSubject._(
    this._entity,
    this._period,
    this.directory,
    this.view, {
    this.every = false,
    this.earlier,
  });

  final Map<String, dynamic>? _entity;
  final FilingPeriod? _period;

  /// Every company the reader may open is being read, and no one of them is chosen. Only on a page
  /// built with `several: true`, whose list then names the company of each line and opens it there.
  final bool every;

  /// The chosen row of `GET /legal/entities`. For a page built with `entity: true`, unless it is of
  /// [every] company.
  Map<String, dynamic> get entity => _entity!;
  int get entityId => (entity['id'] as num).toInt();

  /// For a page built with `period: true`.
  FilingPeriod get period => _period!;

  /// The quarter or the year before it, for a page that has nothing in the one chosen. Null where none is on offer.
  final FilingPeriod? earlier;

  /// The whole answer the entity was chosen from, for the page that counts them.
  final Map<String, dynamic> directory;

  /// The country, the activity, the day and the legal form chosen, as the parameters of a request:
  /// those the page said it `follows`. Every request behind the page's figures and lists carries them.
  final Map<String, String> view;

  /// Something is left out by it, so an empty list is not one that has nothing on record.
  bool get viewed => view.isNotEmpty;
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
    this.several = false,
    this.period = false,
    this.follows = const {},
    this.page,
    this.now,
    this.actions = const [],
    this.mainAct,
    this.foot,
    this.stillTakes = StillTakes.nothing,
    this.hasSides = false,
    this.pick,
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

  /// Its list can be read over every company the reader may open. Any other page goes on showing one
  /// company, and the frame says so.
  final bool several;

  /// The page answers for one filing period.
  final bool period;

  /// The parts of the center's view its answer can be narrowed by. The page offers no others.
  final Set<ViewPart> follows;

  /// The id the server knows this page by, where it is another than the one it is listed under.
  final String? page;

  /// The day the periods on offer are counted back from. Stated by a test; today otherwise.
  final DateTime? now;

  final List<Widget> actions;
  final Widget? mainAct;

  /// What stays in reach under the page while it is read: changes nobody has saved yet, for instance.
  final Widget? foot;

  /// What can still be written here while this register is turned off. Only the tax registers are
  /// read while they are off, and the page says that this one is.
  final StillTakes stillTakes;

  /// Its regions are laid in two columns (`Sides`) where the window has room for them: what leads and waits on one side,
  /// the rest beside it.
  final bool hasSides;

  /// What the whole page is shown for, where that is a choice of its own and neither a period nor a place.
  final Widget? pick;

  @override
  State<LegalPage> createState() => _LegalPageState();
}

class _LegalPageState extends State<LegalPage> {
  late final List<FilingPeriod> _periods = FilingPeriod.around(
    widget.now ?? Formats.toBusiness(DateTime.now()),
  );

  late Set<int> _companies = {...widget.filters.companyIds};

  /// Where this page stands, and whether every company was asked for there. A record opened out of its
  /// list is read under one company, and what is chosen there is not chosen here.
  late final int _depth;
  late bool _every;

  LegalScope get _scope => widget.filters.legal;

  @override
  void initState() {
    super.initState();
    _depth = _scope.depth;
    _every = _scope.every;
    widget.filters.addListener(_onFilters);
    _scope.addListener(_onChoice);
    _offerOne();
  }

  @override
  void dispose() {
    widget.filters.removeListener(_onFilters);
    _scope.removeListener(_onChoice);
    super.dispose();
  }

  void _onChoice() {
    if (_scope.depth != _depth) return;
    setState(() => _every = _scope.every);
    _offerOne();
  }

  /// Which companies are read decides what this page may show. The dates and the currency of the
  /// reporting screens do not.
  void _onFilters() {
    if (setEquals(_companies, widget.filters.companyIds)) return;
    setState(() => _companies = {...widget.filters.companyIds});
    _offerOne();
  }

  String get _companiesKey => (_companies.toList()..sort()).join(',');

  String get _page => widget.page ?? widget.module.page;

  bool get _isOpen => widget.auth.user?.opens(_page) ?? false;

  /// An adviser from outside reads for the one business that engaged them: they choose among no
  /// companies, and what the center needs from its own staff is not theirs to put right.
  bool get _fromOutside => widget.auth.fromOutside;

  /// Several companies at once are a permission of their own, and somebody from outside reads for one
  /// business at a time. Neither is asked for here, and the server refuses it whatever is asked.
  bool get _mayReadSeveral =>
      !_fromOutside && (widget.auth.user?.can('reports.view_combined') ?? false);

  /// The page is being read over every company, and not over the chosen one.
  bool get _ofEvery => widget.several && _every && _mayReadSeveral;

  /// What the page can be narrowed by. The choices are asked for with every business in view, so
  /// an adviser reads the whole of what the page has on the one of theirs. A legal form chooses among
  /// companies, so there is none to choose where one is read.
  Set<ViewPart> get _follows => _fromOutside
      ? const {}
      : {
          for (final part in widget.follows)
            if (part != ViewPart.form || !widget.entity || _ofEvery) part,
        };

  Future<Map<String, dynamic>> _directory() async {
    final companies = {..._companies};
    final answer = await LegalRepository(widget.auth.api).entities();
    _scope.remember(companies, answer);
    // The head says whose records these are, and whether something new can be begun here is known only once the entity is.
    if (mounted) setState(() {});

    return answer;
  }

  Set<int>? _askedFor;

  /// The companies to choose one of again, on a page that is of all of them and waits for none. Where
  /// they cannot be read, the page is not held up by it.
  Future<void> _offerOne() async {
    if (!_ofEvery || !_isOpen || _scope.directoryFor(_companies) != null) return;
    if (setEquals(_askedFor, _companies)) return;
    _askedFor = {..._companies};
    try {
      await _directory();
      if (mounted) setState(() {});
    } on ApiException {
      _askedFor = null;
    }
  }

  /// The companies to choose among, as far as they are known by now.
  List<Map<String, dynamic>> get _entities => _entitiesIn(_scope.directoryFor(_companies));

  /// Whose records the page reads, once that is known. A page that is of no company has nobody's.
  WhoseCompany? get _whose {
    if (!_isOpen || !widget.entity && !_ofEvery) return null;
    final entities = _entities;
    final entity = _ofEvery ? null : _scope.entityIn(entities);
    if (entity == null && !_ofEvery) return null;

    return WhoseCompany(
      entity: entity,
      entities: entities,
      several: (
        every: _ofEvery,
        here: widget.several,
        offered: _mayReadSeveral && (_every || _scope.mayOpen(_companies) > 1),
        asked: _every,
      ),
      scope: _scope,
    );
  }

  /// This register is turned off for the entity being read: it is read, and nothing new is begun.
  /// Nothing is begun over every company either, because what is written belongs to one, nor where there is none.
  bool get _rests {
    if (_ofEvery) return true;
    if (!widget.entity) return false;
    final entity = _scope.entityIn(_entities);

    return entity == null
        ? _scope.directoryFor(_companies) != null
        : restsFor(entity, widget.module);
  }

  @override
  Widget build(BuildContext context) => CenterFrame(
    title: widget.title,
    auth: widget.auth,
    page: _page,
    whose: _whose?.inHead(context),
    nav: _isOpen ? _line() : _nav(),
    actions: widget.actions,
    scope: _fromOutside ? null : ScopePill(filters: widget.filters, compact: true),
    foot: widget.foot ?? (_rests ? null : widget.mainAct),
    hasSides: widget.hasSides,
    body: _body,
  );

  Widget _nav([Widget? scope]) =>
      LegalNav(current: widget.module, auth: widget.auth, filters: widget.filters, scope: scope);

  /// The row of the pages, with what the page is shown for in it: the period it answers for, else what its registers are
  /// narrowed to. Long words, and the second of two choices, take the line under it.
  Widget _line() {
    final period = widget.period ? PeriodPick(scope: _scope, periods: _periods) : null;
    if (_follows.isEmpty) return _nav(period ?? widget.pick);

    return ViewPicker(
      auth: widget.auth,
      filters: widget.filters,
      follows: _follows,
      within: (pick) => period == null && (pick.onClear == null || pick.value.length < _short)
          ? _nav(pick)
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                _nav(period),
                Padding(
                  padding: const EdgeInsets.only(bottom: Space.two),
                  child: ScopeLine([pick]),
                ),
              ],
            ),
    );
  }

  /// As many letters as stand beside the names of the pages in a phone.
  static const _short = 12;

  Widget _body(BuildContext context) {
    // Not of the companies chosen at the top, so it stands while they change: a record opened out of
    // it can bring another one into view.
    if (_ofEvery) {
      return _regions(context, null, _scope.directoryFor(_companies) ?? const {});
    }
    if (!widget.entity) return _regions(context, null, const {});

    return AsyncSection<Map<String, dynamic>>(
      isFrame: true,
      key: ValueKey(_companiesKey),
      initial: _scope.directoryFor(_companies),
      load: _directory,
      rows: 4,
      panel: true,
      builder: _forEntity,
    );
  }

  List<Map<String, dynamic>> _entitiesIn(Map<String, dynamic>? directory) => [
    for (final row in listOf(directory?['data']).whereType<Map<dynamic, dynamic>>())
      // An adviser turns to another business that engaged them on their own page, not here: what
      // the one opened to them is not open in the next.
      if (!_fromOutside || idOf(row['id']) == widget.auth.user?.engagedBy)
        row.cast<String, dynamic>(),
  ];

  Widget _forEntity(BuildContext context, Map<String, dynamic> directory) {
    final strings = Strings.of(context);
    final entity = _scope.entityIn(_entitiesIn(directory));

    if (entity == null) {
      return NoEntityYet(
        auth: widget.auth,
        filters: widget.filters,
        isTheRegister: widget.module == LegalModule.entities,
      );
    }

    return _regions(context, entity, directory);
  }

  Widget _regions(
    BuildContext context,
    Map<String, dynamic>? entity,
    Map<String, dynamic> directory,
  ) {
    final strings = Strings.of(context);
    final whose = _whose;
    final period = widget.period ? _scope.periodIn(_periods) : null;
    final view = _scope.viewFor(_follows);
    // One company can be without a part of the center that the next one has.
    final isOff = listOf(entity?['parts_off']).contains(widget.module.name);
    final rests = entity != null && restsFor(entity, widget.module);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (whose?.before(strings) case final said?)
          Padding(
            padding: const EdgeInsets.only(bottom: Space.three),
            child: ScopeLine(const [], notes: [said]),
          ),
        // Named by what the page is about, so that nothing below outlives it: one company's figures
        // never stand under another's name, even while the next ones are on their way.
        Column(
          key: ValueKey(
            '${_ofEvery ? 'all' : '$_companiesKey/${entity?['id']}'}/${period?.key}/$view',
          ),
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: isOff
              ? const [
                  Padding(
                    padding: EdgeInsets.symmetric(vertical: 28),
                    child: StateBlock(state: LoadState.off),
                  ),
                ]
              : [
                  // It is read from the tax figures of the whole entity.
                  if (rests && (widget.auth.user?.opensWhole('tax_position') ?? false))
                    RegisterAtRest(
                      widget.module,
                      auth: widget.auth,
                      entity: (entity['id'] as num).toInt(),
                      takes: widget.stillTakes,
                    ),
                  ...widget.regions(
                    context,
                    LegalSubject._(
                      entity,
                      period,
                      directory,
                      view,
                      every: _ofEvery,
                      earlier: period?.before(_periods),
                    ),
                  ),
                ],
        ),
        if (!isOff && !_fromOutside && !needNothing.contains(widget.module)) ...[
          const SizedBox(height: 14),
          WhatItNeeds(module: widget.module, auth: widget.auth, filters: widget.filters),
        ],
        // Whose books it was read from is said last.
        if (whose?.after(strings) case final said?)
          Padding(
            padding: const EdgeInsets.only(top: Space.one),
            child: ScopeLine(const [], notes: [said]),
          ),
      ],
    );
  }
}

/// What a page says where no company of the law is on record: whoever may record one begins there, and whoever may not is told who does.
class NoEntityYet extends StatelessWidget {
  const NoEntityYet({
    super.key,
    required this.auth,
    required this.filters,
    this.isTheRegister = false,
    this.title,
  });

  final AuthController auth;
  final FiltersController filters;

  /// Whether this is the register of the companies itself, to which no way leads from here.
  final bool isTheRegister;

  /// What is missing, where that is not every company of the law.
  final String? title;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final mayRecord = auth.opens(LegalModule.onboarding);

    return Tile(
      rank: Rank.lead,
      child: Blank(
        sign: Signs.building,
        title: title ?? strings('legal.frame.noEntity'),
        body: strings(mayRecord ? 'legal.frame.noEntityBegin' : 'legal.frame.noEntityAsk'),
        act: mayRecord
            ? Act(
                strings('legal.entities.add'),
                kind: ActKind.main,
                onPressed: () async {
                  await openPage<void>(context, LegalModule.onboarding.screen(auth, filters));
                  if (context.mounted) await SectionedPage.refresh(context);
                },
              )
            : isTheRegister
            ? null
            : toEntities(context, auth, filters),
      ),
    );
  }
}

/// The way to the register of the companies, where a page has none to read. It reads again on the way back.
Widget? toEntities(BuildContext context, AuthController auth, FiltersController filters) =>
    auth.opensPage(LegalModule.entities.page)
    ? Act(
        Strings.of(context)(LegalModule.entities.label),
        kind: ActKind.main,
        onPressed: () async {
          await openPage<void>(context, LegalModule.entities.screen(auth, filters));
          if (context.mounted) await SectionedPage.refresh(context);
        },
      )
    : null;
