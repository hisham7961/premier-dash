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
import '../../../models/compliance.dart' show Signal;
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../filter_sheet.dart';
import '../../widgets/own_page.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'compliance_pieces.dart' show RowTile, RowsCard, StateChip;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'legal_rates.dart' show percentOf;
import 'market_pieces.dart' show StandingLead, onRecord;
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

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (all.length > 1)
          ChoiceMenu<int>(
            label: strings('admin.tax.company'),
            value: idOf(company['company_id']),
            choices: [for (final one in all) (idOf(one['company_id']), called(one))],
            onChanged: (id) => setState(() => _chosen = id),
          ),
        // Another company is another page: what was done on the first is not carried over to it.
        _Company(
          company,
          key: ValueKey(idOf(company['company_id'])),
          meta: meta,
          auth: widget.auth,
          filters: widget.filters,
        ),
        if (notShown != null) ProseText(notShown, style: Theme.of(context).textTheme.bodySmall),
        widget.auth.user?.closedPart('legal.tax', 'consistency') == null
            ? _Disagreements(auth: widget.auth, filters: widget.filters)
            : ClosedSection(auth: widget.auth, page: 'legal.tax', part: 'consistency'),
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
  });

  final Json company;
  final Json meta;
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
    // A tax nobody has decided about is why this page exists, so it is counted aloud.
    final undecided = taxes.where((tax) => tax['category'] == null).length;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        StandingLead(
          label: named(company['company']),
          standing: said('states.$state'),
          signal: switch (state) {
            'registered' => Signal.positive,
            'unknown' => Signal.warning,
            _ => Signal.none,
          },
          notes: [if (_said['configured'] != true) said('notConfigured')],
          facts: [
            ...onRecord(strings, [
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
            ]),
            Fact(
              said('enabledCategories'),
              formats.list([
                for (final id in listOf(_said['enabled_categories'])) _lineNamed(strings, id),
              ]),
            ),
            Fact(
              said('reportsVisible'),
              strings(_said['reports_visible'] == true ? 'app.yes' : 'app.no'),
            ),
            Fact(said('companyCurrency'), isolated('${company['currency'] ?? ''}')),
            if (_said['note'] case final note?) Fact(said('note'), named(note)),
            if (_mayRegister || _mayDivide) ...[
              const SizedBox(height: 4),
              FilledButton(
                onPressed: () => _ask(context, _settingsForm(strings)),
                child: Text(strings('app.edit')),
              ),
            ],
          ],
        ),
        if (waiting.isNotEmpty)
          WaitingChanges(
            waiting,
            at: TaxSettingsRepository.changes,
            desk: Desk(auth: auth, filters: filters, entity: const {}),
            onDecided: () => SectionedPage.refresh(context),
          ),
        if (held != null)
          Panel(
            title: said('kept.title'),
            note: inLanguage(strings, held['text'], held['text_ar']),
            rows: [
              PanelRow(
                children: [
                  Fact(
                    said('kept.inTheBooks'),
                    strings(held['in_the_books'] == true ? 'app.yes' : 'app.no'),
                  ),
                  for (final (key, words) in const [
                    ('returns', 'kept.returns'),
                    ('payments', 'kept.payments'),
                    ('claims', 'kept.claims'),
                    ('other_events', 'kept.events'),
                  ])
                    Fact(said(words), formats.count(held[key] as num?)),
                ],
              ),
            ],
          ),
        if (earlier.isNotEmpty)
          Panel(
            title: strings('legal.taxRegister.before.title'),
            note: strings('legal.taxRegister.before.note'),
            rows: [for (final one in earlier) EarlierRegistration(one)],
          ),
        if (undecided > 0)
          NoteBox(
            tone: Urgency.warning,
            title: strings.plural('admin.tax.uncategorisedCount', undecided),
            lines: [said('uncategorisedWarning')],
          ),
        RowsCard(
          title: said('taxes'),
          note: inLanguage(strings, meta['note'], meta['note_ar']),
          rows: [for (final tax in taxes) _tax(context, tax)],
          empty: strings('state.empty'),
        ),
      ],
    );
  }

  Widget _tax(BuildContext context, Json tax) {
    final strings = Strings.of(context);
    String said(String key) => strings('admin.tax.$key');
    final line = tax['category'];
    final proven = inLanguage(strings, tax['classification_label'], tax['classification_label_ar']);

    return RowTile(
      title: named(tax['name']),
      figure: tax['amount_type'] == 'percent'
          ? Text(percentOf(tax['rate']), style: Theme.of(context).textTheme.bodyLarge)
          : null,
      chips: [if (line == null) StateChip(said('unassigned'), Signal.warning)],
      lines: [
        together(strings, [
          said(switch (tax['type_tax_use']) {
            'sale' => 'sales',
            'purchase' => 'purchase',
            _ => 'none',
          }),
          if (proven != null) '${said('odooSays')}: $proven',
        ]),
        if (line != null) '${said('category')}: ${_lineNamed(strings, line)}',
        if (tax['active'] != true) said('archived'),
      ],
      action: _mayDivide ? (said('assign'), () => _ask(context, _lineForm(strings, tax))) : null,
    );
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
      body: '${named(company['company'])}. ${said('waitsFor')}',
      action: strings('app.save'),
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
      body: '${named(tax['name'])}. ${said('assignHint')} ${said('waitsFor')}',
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

      return RowsCard(
        title: strings('admin.tax.consistency'),
        action: (strings('range.${filters.preset}'), () => showFilterSheet(context, filters)),
        rows: [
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
        PanelRow(
          children: [
            if (found.isEmpty)
              ProseText(
                strings('admin.tax.consistencyAgrees'),
                style: Theme.of(context).textTheme.bodyMedium,
              ),
            if (inLanguage(strings, meta['note'], meta['note_ar']) case final note?)
              ProseText(note, style: Theme.of(context).textTheme.bodySmall),
          ],
        ),
        for (final one in found) ...[
          const Divider(),
          RowTile(
            title: titleOf(strings, one) ?? '',
            chips: [
              StateChip(named(one['company']), switch (one['severity']) {
                'high' => Signal.danger,
                'low' => Signal.info,
                _ => Signal.warning,
              }),
            ],
            lines: [inLanguage(strings, one['detail'], one['detail_ar'])],
          ),
        ],
      ],
    );
  }
}
