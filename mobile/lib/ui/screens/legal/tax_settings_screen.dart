/// What was said about each company's tax, beside what Odoo recorded.
///
/// What Odoo recorded is read here and changed nowhere. What is said (the registration, whether the
/// reports show their tax part, and the line of a return each tax is reported on) groups figures and
/// changes none of them. Where the two disagree the server says so and settles nothing.
///
/// A change waits until somebody else who may approve it agrees, and stands here beside what holds
/// now. The rules are the web's (`TaxPage.vue`).
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/settings_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../filter_sheet.dart';
import '../../widgets/own_page.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'choosing.dart';
import 'compliance_pieces.dart' show LeadWord;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'legal_rates.dart' show percentOf;
import 'paper_pieces.dart';
import 'tax_registrations_screen.dart' show EarlierRegistration;
import 'waiting_changes.dart';

class TaxSettingsScreen extends StatelessWidget {
  const TaxSettingsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.tax,
    title: Strings.of(context)('admin.tax.title'),
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (_, _) => [
      AsyncSection<Json>(
        load: TaxSettingsRepository(auth.api).settings,
        panel: true,
        builder: (_, answer) => _Companies(answer, auth: auth, filters: filters),
      ),
    ],
  );
}

/// The answer names every company this reader may read the tax of, whatever is chosen at the top.
class _Companies extends StatefulWidget {
  const _Companies(this.answer, {required this.auth, required this.filters});

  final Json answer;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<_Companies> createState() => _CompaniesState();
}

class _CompaniesState extends State<_Companies> {
  /// A notice brings somebody here to decide on a change, so the page opens on a company that has one
  /// for them.
  late int? _chosen = switch (_all.where(
    (one) => rowsOf(one['waiting']).any((change) => change['may_decide'] == true),
  )) {
    final asking when asking.isNotEmpty => idOf(asking.first['company_id']),
    _ => null,
  };

  List<Json> get _all => rowsOf(widget.answer['data']);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final meta = mapOf(widget.answer['meta']);
    final all = _all;
    final company =
        all.where((one) => idOf(one['company_id']) == _chosen).firstOrNull ?? all.firstOrNull;

    // Companies whose tax settings are not for this reader, named beside those that are.
    final withheld = rowsOf(meta['withheld']);
    final notShown = withheld.isEmpty
        ? null
        : strings('admin.tax.notShown', {
            'companies': formats.list([for (final one in withheld) named(one['company'])]),
            'why': saidOf(strings, meta['withheld_because']) ?? '',
          });

    if (company == null) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 28),
        child: StateBlock(
          state: notShown == null ? LoadState.empty : LoadState.forbidden,
          body: notShown,
        ),
      );
    }

    String called(Json one) {
      final waiting = rowsOf(one['waiting']).length;

      return waiting == 0
          ? named(one['company'])
          : '${named(one['company'])} (${formats.count(waiting)})';
    }

    final id = idOf(company['company_id']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (all.length > 1)
          ScopeLine([
            ScopePick(
              label: strings('admin.tax.company'),
              value: called(company),
              onTap: () async {
                final picked = await chooseOne(
                  context,
                  title: strings('admin.tax.company'),
                  choices: [
                    for (final one in all) ('${idOf(one['company_id'])}', called(one), null),
                  ],
                  chosen: '$id',
                );
                if (picked != null && mounted) setState(() => _chosen = int.parse(picked.$1));
              },
            ),
          ]),
        // Another company is another page: what was done on the first is not carried over to it.
        _Company(
          company,
          key: ValueKey(id),
          meta: meta,
          auth: widget.auth,
          filters: widget.filters,
          isChosenAbove: all.length > 1,
          after: [
            widget.auth.user?.closedPart('legal.tax', 'consistency') == null
                ? _Disagreements(auth: widget.auth, filters: widget.filters)
                : ClosedSection(auth: widget.auth, page: 'legal.tax', part: 'consistency'),
            if (notShown != null)
              Aside(Tile(child: Builder(builder: (_) => SmallWords([notShown])))),
          ],
        ),
      ],
    );
  }
}

/// One company: what is said about its tax, what waits to be, what is on record, and its taxes.
class _Company extends StatelessWidget {
  const _Company(
    this.company, {
    super.key,
    required this.meta,
    required this.auth,
    required this.filters,
    required this.isChosenAbove,
    required this.after,
  });

  final Json company;
  final Json meta;

  /// It is named by the choice over the page.
  final bool isChosenAbove;

  /// What is of every company and stands beside this one.
  final List<Widget> after;
  final AuthController auth;
  final FiltersController filters;

  Json get _said => mapOf(company['settings']);
  Json get _may => mapOf(company['may']);

  /// The registration is one permission, and how the tax is divided and shown is another.
  bool get _mayRegister => _may['registrations'] == true;
  bool get _mayDivide => _may['settings'] == true;

  /// The lines of a return, by name.
  List<Choice> _lines(Strings strings) => [
    for (final one in rowsOf(meta['categories']))
      ('${one['id']}', inLanguage(strings, one['label'], one['label_ar']) ?? '${one['id']}', null),
  ];

  String _lineNamed(Strings strings, Object? id) =>
      _lines(strings).where((one) => one.$1 == id).firstOrNull?.$2 ?? '$id';

  /// Both forms answer with everything the page shows, or with whose agreement the change waits for.
  Future<void> _ask(BuildContext context, Widget sheet) async {
    final answer = await showSheet<Object>(context, sheet);
    if (answer == null || !context.mounted) return;

    final strings = Strings.of(context);
    sayDone(context, waitingFor(strings, answer) ?? strings('app.saved'));
    await SectionedPage.refresh(context);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String said(String key) => strings('admin.tax.$key');
    String? day(Object? on) => on == null ? null : isolated(formats.date('$on'));

    final state = '${_said['registration_state'] ?? 'unknown'}';
    final kind = mapOf(company['registration_kind']);
    final held = mapOrNull(company['on_record']);
    final earlier = rowsOf(company['earlier_registrations']);
    final waiting = rowsOf(company['waiting']);
    final taxes = rowsOf(company['taxes']);
    // A tax nobody has decided about is why this page exists, so it stands before the others and is counted aloud.
    final undecided = taxes.where((tax) => tax['category'] == null).toList();
    final decided = taxes.where((tax) => tax['category'] != null).toList();
    final isUnstated = state == 'unknown' && _mayRegister;
    final mayChange = _mayRegister || _mayDivide;
    // One piece of lime: the changes that wait for this reader are decided first.
    final isAsked = waiting.any((change) => change['may_decide'] == true);
    void edit() => _ask(context, _settingsForm(strings));

    Widget next(Cuts? grip) => Tile(
      rank: (undecided.isEmpty || _mayDivide) && !isAsked ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Headline(undecided.isEmpty ? said('registration') : said('unassigned')),
            ),
            if (undecided.isEmpty)
              Text(said('notConfigured'), style: context.type.titleLarge)
            else ...[
              Text(
                strings.plural('admin.tax.uncategorisedCount', undecided.length),
                style: context.type.titleLarge,
              ),
              SmallWords([said('uncategorisedWarning')]),
            ],
            if (undecided.isEmpty)
              Act(strings('app.edit'), kind: ActKind.main, onPressed: edit)
            else if (_mayDivide)
              Act(
                '${said('assign')}: ${named(undecided.first['name'])}',
                kind: ActKind.main,
                onPressed: () => _ask(context, _lineForm(strings, undecided.first)),
              ),
          ],
        ),
      ),
    );

    final facts = [
      (said('kept.kind'), inLanguage(strings, kind['label'], kind['label_ar'])),
      (
        said('registrationNumber'),
        switch (_said['registration_number']) {
          null => null,
          final number => named(number),
        },
      ),
      (said('registeredFrom'), day(_said['registered_from'])),
      (said('registeredUntil'), day(_said['registered_until'])),
    ];
    final missing = [
      for (final (label, value) in facts)
        if (value == null) label,
    ];
    final used = listOf(_said['enabled_categories']);

    return Sides([
      ...gripped(
        context,
        above: (grip) => Tile(
          title: said('registration'),
          rank: Rank.lead,
          grip: grip,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              LeadWord(said('states.$state')),
              // Where there is a choice of companies it names this one over the piece.
              if (!isChosenAbove) Builder(builder: (_) => SmallWords([named(company['company'])])),
              if (_said['configured'] != true && !(isUnstated && undecided.isEmpty))
                Builder(builder: (_) => SmallWords([said('notConfigured')])),
              InHue(
                (hues) => hues.sky,
                child: Builder(
                  builder: (_) => _LinesOfReturn(
                    name: said('enabledCategories'),
                    lines: [for (final line in _lines(strings)) line.$1],
                    used: {for (final one in used) '$one'},
                    taxes: decided,
                  ),
                ),
              ),
              if (mayChange && !(isUnstated && undecided.isEmpty))
                AboveGrip(
                  grip,
                  child: Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: Act(strings('app.edit'), onPressed: edit),
                  ),
                )
              else
                AboveGrip(grip),
            ],
          ),
        ),
        below: undecided.isNotEmpty || isUnstated ? next : null,
      ),
      if (waiting.isNotEmpty)
        WaitingChanges(
          waiting,
          at: TaxSettingsRepository.changes,
          desk: Desk(auth: auth, filters: filters, entity: const {}),
          onDecided: () => SectionedPage.refresh(context),
        ),
      if (taxes.isEmpty)
        Tile(
          title: said('taxes'),
          child: Builder(
            builder: (_) => SmallWords([
              strings('state.empty'),
              inLanguage(strings, meta['note'], meta['note_ar']),
            ]),
          ),
        )
      else
        RowPanel(
          title: said('taxes'),
          foot: SmallWords.foot([inLanguage(strings, meta['note'], meta['note_ar'])]),
          children: [
            for (final tax in [...undecided, ...decided]) _tax(context, tax),
          ],
        ),
      Tile(
        title: said('registration'),
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Pairs([
                for (final (label, value) in facts)
                  if (value != null) (label, value),
                (
                  said('reportsVisible'),
                  strings(_said['reports_visible'] == true ? 'app.yes' : 'app.no'),
                ),
                (said('companyCurrency'), isolated('${company['currency'] ?? ''}')),
                if (_said['note'] case final note?) (said('note'), named(note)),
              ]),
              if (missing.isNotEmpty)
                SmallWords([
                  '${strings('legal.shared.notRecorded')}: ${together(strings, missing)}',
                ]),
            ],
          ),
        ),
      ),
      if (used.isNotEmpty)
        Tile(
          child: FoldRow(
            name: said('enabledCategories'),
            figureText: formats.count(used.length),
            within: (context) => Text(
              formats.list([for (final id in used) _lineNamed(strings, id)]),
              style: context.type.bodyMedium,
            ),
          ),
        ),
      if (held != null)
        Aside(
          Tile(
            title: said('kept.title'),
            child: Builder(
              builder: (_) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.three,
                children: [
                  Pairs([
                    (
                      said('kept.inTheBooks'),
                      strings(held['in_the_books'] == true ? 'app.yes' : 'app.no'),
                    ),
                    for (final (key, words) in const [
                      ('returns', 'kept.returns'),
                      ('payments', 'kept.payments'),
                      ('claims', 'kept.claims'),
                      ('other_events', 'kept.events'),
                    ])
                      (said(words), formats.count(held[key] as num?)),
                  ]),
                  SmallWords([inLanguage(strings, held['text'], held['text_ar'])]),
                ],
              ),
            ),
          ),
        ),
      if (earlier.isNotEmpty)
        Aside(
          RowPanel(
            title: strings('legal.taxRegister.before.title'),
            about: strings('legal.taxRegister.before.note'),
            children: [for (final one in earlier) EarlierRegistration(one)],
          ),
        ),
      ...after,
    ]);
  }

  /// A tax as Odoo has it, and the line it is reported on. Whoever may decide does it from its row.
  Widget _tax(BuildContext context, Json tax) {
    final strings = Strings.of(context);
    String said(String key) => strings('admin.tax.$key');
    final line = tax['category'];
    final proven = inLanguage(strings, tax['classification_label'], tax['classification_label_ar']);

    final row = EntryRow(
      name: '${tax['name'] ?? ''}',
      state: line == null ? NewsMark(said('unassigned'), news: News.watch) : null,
      about: together(
        strings,
        amidLines([
          said(switch (tax['type_tax_use']) {
            'sale' => 'sales',
            'purchase' => 'purchase',
            _ => 'none',
          }),
          if (proven != null) '${said('odooSays')}: $proven',
          if (line != null) '${said('category')}: ${_lineNamed(strings, line)}',
          if (tax['active'] != true) said('archived'),
        ]),
      ),
      figureText: tax['amount_type'] == 'percent' ? percentOf(tax['rate']) : null,
      under: _mayDivide && line == null ? said('assign') : null,
      goesOn: _mayDivide,
      onTap: _mayDivide ? () => _ask(context, _lineForm(strings, tax)) : null,
    );

    // The row is the press that decides, also once a line was given: whoever hears the page is told so.
    return _mayDivide
        ? MergeSemantics(
            child: Semantics(button: true, label: said('assign'), child: row),
          )
        : row;
  }

  Widget _settingsForm(Strings strings) {
    String said(String key) => strings('admin.tax.$key');
    final lines = _lines(strings);
    final used = listOf(_said['enabled_categories']);
    // Both are always asked for, and the one that is not theirs goes back as it is.
    final (state, shown) = (
      _said['registration_state'] ?? 'unknown',
      _said['reports_visible'] ?? true,
    );

    return AskSheet(
      title: said('title'),
      about: named(company['company']),
      follows: said('waitsFor'),
      action: strings('app.save'),
      folds: [
        if (_mayRegister && _mayDivide)
          (
            name: strings('legal.tax.reports.title'),
            asks: {'enabled_categories', 'reports_visible'},
          ),
      ],
      mayWait: const {'note'},
      held: {
        ..._said,
        'registration_state': state,
        'reports_visible': shown,
        'enabled_categories': [
          for (final line in lines)
            if (used.contains(line.$1)) line,
        ],
      },
      asks: (_) => [
        if (_mayRegister) ...[
          FormAsk.choice('registration_state', said('registration'), [
            for (final one in listOf(meta['states'])) ('$one', said('states.$one'), null),
          ], required: true),
          FormAsk.words('registration_number', said('registrationNumber')),
          FormAsk.day('registered_from', said('registeredFrom')),
          FormAsk.day('registered_until', said('registeredUntil')),
        ],
        if (_mayDivide) ...[
          severalAsk('enabled_categories', said('enabledCategories'), lines),
          yesNoAsk(strings, 'reports_visible', said('reportsVisible'), required: true),
        ],
        FormAsk.words('note', said('note'), hint: said('notePlaceholder'), lines: 3),
      ],
      send: (body) => TaxSettingsRepository(auth.api).change(idOf(company['company_id']), {
        'registration_state': state,
        'reports_visible': shown,
        ...body,
      }),
    );
  }

  /// Only the lines that Odoo's own record leaves open: the server works them out, and holds the
  /// answer to them.
  Widget _lineForm(Strings strings, Json tax) {
    String said(String key) => strings('admin.tax.$key');

    return AskSheet(
      title: said('assignTitle'),
      about: named(tax['name']),
      body: said('assignHint'),
      follows: said('waitsFor'),
      action: strings('app.save'),
      held: {'category': tax['category']},
      asks: (_) => [
        FormAsk.choice('category', said('category'), [
          for (final id in listOf(tax['category_candidates']))
            ('$id', _lineNamed(strings, id), null),
        ]),
        FormAsk.words('note', said('assignNote')),
      ],
      // No line is an answer as well: the decision is taken back.
      send: (body) =>
          TaxSettingsRepository(auth.api).decide(idOf(tax['id']), {'category': null, ...body}),
    );
  }
}

/// Where the books and these settings disagree: the one part of the page that reads a period, which is
/// the period of every other screen, for the companies that are chosen there.
class _Disagreements extends StatelessWidget {
  const _Disagreements({required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => ListenableBuilder(
    listenable: filters,
    builder: (context, _) {
      final strings = Strings.of(context);

      return RowPanel(
        title: strings('admin.tax.consistency'),
        beside: Act(
          strings('range.${filters.preset}'),
          onPressed: () => showFilterSheet(context, filters),
        ),
        children: [
          AsyncSection<Json>(
            key: ValueKey(filters.signature),
            load: () => TaxSettingsRepository(auth.api).disagreements(filters.analyticsQuery),
            rows: 2,
            builder: (context, answer) => _found(context, strings, answer),
          ),
        ],
      );
    },
  );

  Widget _found(BuildContext context, Strings strings, Json answer) {
    final found = rowsOf(answer['data']);
    final meta = mapOf(answer['meta']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (found.isEmpty)
          Text(strings('admin.tax.consistencyAgrees'), style: context.type.bodyMedium),
        for (final one in found)
          EntryRow(
            name: titleOf(strings, one) ?? '',
            state: NewsMark(
              named(one['company']),
              news: switch (one['severity']) {
                'high' => News.critical,
                'low' => News.calm,
                _ => News.watch,
              },
            ),
            about: inLanguage(strings, one['detail'], one['detail_ar']),
          ),
        SmallWords([inLanguage(strings, meta['note'], meta['note_ar'])]),
      ],
    );
  }
}

/// The lines of a return, a post to each: standing on a whole foot where the company uses it and on an outline where it
/// does not, with a bead for every tax that falls on it. The names are in the fold beneath.
class _LinesOfReturn extends StatelessWidget {
  const _LinesOfReturn({
    required this.name,
    required this.lines,
    required this.used,
    required this.taxes,
  });

  final String name;
  final List<String> lines;
  final Set<String> used;
  final List<Json> taxes;

  @override
  Widget build(BuildContext context) {
    final formats = formatsOf(context);
    final small = context.type.bodySmall;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (lines.isNotEmpty)
          ExcludeSemantics(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.end,
              spacing: Space.one,
              children: [
                for (final line in lines)
                  Expanded(
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      spacing: Space.one,
                      children: [
                        for (final _ in taxes.where((tax) => '${tax['category']}' == line).take(6))
                          Container(
                            width: 12,
                            height: 12,
                            decoration: bead(context, context.shades.text),
                          ),
                        Container(
                          height: 32,
                          decoration: bead(
                            context,
                            used.contains(line) ? context.hues.sky.hue : null,
                            corner: Corner.mark,
                            edge: context.shades.text2,
                            width: 1.5,
                          ),
                        ),
                      ],
                    ),
                  ),
              ],
            ),
          ),
        Text(
          '$name: ${isolated('${formats.count(used.length)} / ${formats.count(lines.length)}')}',
          style: small,
        ),
      ],
    );
  }
}
