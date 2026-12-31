/// Every tax matter there is to keep an eye on, and what the approved rules say of each: covered,
/// not covered, or waiting for a record nobody keeps.
///
/// All of them stand on one board by their matter, each marked by where it stands, and a state pressed under it keeps those
/// that stand there. Not covered is not "nothing is required", and the lead says so.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/tax_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show NothingYet, openAndReturn;
import 'paper_pieces.dart';
import 'period_words.dart';
import 'presence_screen.dart';
import 'tax_alternatives_screen.dart';
import 'tax_pieces.dart';
import 'tax_register_screen.dart';
import 'tax_registrations_screen.dart' show CompanyFileLink;
import 'tax_standing_screen.dart';
import 'tax_withholding_screen.dart';
import 'treaties_screen.dart';

class TaxMattersScreen extends StatelessWidget {
  const TaxMattersScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.taxRegistrations,
    page: 'legal.taxMatters',
    title: Strings.of(context)('legal.taxRegister.tabs.matters'),
    auth: auth,
    filters: filters,
    entity: true,
    hasSides: true,
    follows: const {ViewPart.day},
    regions: (context, subject) {
      final desk = TaxDesk(auth, filters, subject);

      return [
        AsyncSection<Json>(
          rows: 8,
          panel: true,
          load: () => desk.api.registrations(subject.view),
          builder: (context, answer) => _Matters(desk, answer),
        ),
      ];
    },
  );
}

/// Where a matter is read or worked on. One that has no page of its own, or whose page this reader
/// may not open, has none here.
Widget? pageOfMatter(TaxDesk desk, Object? matter) {
  final TaxDesk(:auth, :filters) = desk;
  // One of the leading pages, or one behind it by its own id.
  Widget? behind(LegalModule module, [(String, Widget Function())? page]) =>
      auth.opensPage(page?.$1 ?? module.page) ? page?.$2() ?? module.screen(auth, filters) : null;
  Widget? register(TaxRegister register) => behind(LegalModule.taxLedger, (
    'legal.taxLedger.register',
    () => TaxRegisterScreen(auth: auth, filters: filters, register: register),
  ));

  return switch (matter) {
    'vat' || 'gst' || 'sales_tax' => behind(LegalModule.taxPosition),
    'corporate_income' ||
    'digital_services' ||
    'customs' ||
    'payroll' => behind(LegalModule.otherTaxes),
    'withholding' => behind(LegalModule.otherTaxes, (
      'legal.withholding',
      () => TaxWithholdingScreen(auth: auth, filters: filters),
    )),
    'residency' || 'economic_nexus' => behind(LegalModule.taxRegistrations, (
      'legal.taxStanding',
      () => TaxStandingScreen(auth: auth, filters: filters),
    )),
    // Two that are read in another part of the center than the taxes.
    'treaties' when auth.opensPage(auth.fromOutside ? 'legal.rules' : 'legal.treaties') =>
      TreatiesScreen(auth: auth, filters: filters),
    'permanent_establishment'
        when auth.opensPage(auth.fromOutside ? 'legal.entities' : 'legal.presence') =>
      PresenceScreen(auth: auth, filters: filters),
    'registration_monitoring' => behind(LegalModule.thresholds),
    'filing' => behind(LegalModule.filings),
    'payments' || 'refunds' || 'penalties' => behind(LegalModule.taxLedger),
    'optimization' => behind(LegalModule.taxPosition, (
      'legal.taxAlternatives',
      () => TaxAlternativesScreen(auth: auth, filters: filters),
    )),
    'credits' => register(TaxRegister.credits),
    'losses' => register(TaxRegister.results),
    'provisions' => register(TaxRegister.provisions),
    _ => null,
  };
}

String _said(Strings strings, String key, [Json? args]) =>
    strings('legal.taxRegister.matters.$key', args);
String _nameOf(Strings strings, Json one) =>
    inLanguage(strings, one['label'], one['label_ar']) ?? '';

String _stateOf(Strings strings, Object? state) =>
    strings('legal.taxRegister.matters.state.$state');

const _groups = ['taxes', 'levels', 'reliefs', 'standing', 'afterwards'];

/// From what is answered for to what nobody has said anything of, each with its mark. A ring is what no rule answers.
final _states = <String, HueStep Function(Spectrum hues)?>{
  'rule_in_force': (hues) => hues.sky,
  'on_record': (hues) => hues.teal,
  'no_source': (hues) => hues.amber,
  'nothing_recorded': (hues) => hues.mute,
  'not_covered': null,
};

class _Matters extends StatefulWidget {
  const _Matters(this.desk, this.answer);

  final TaxDesk desk;
  final Json answer;

  @override
  State<_Matters> createState() => _MattersState();
}

class _MattersState extends State<_Matters> {
  /// The one state whose matters are listed. All of them where none is chosen.
  String? _kept;

  @override
  Widget build(BuildContext context) {
    final desk = widget.desk;
    final (data, meta) = (mapOf(widget.answer['data']), mapOf(widget.answer['meta']));
    final matters = rowsOf(data['domains']);
    final lacking = matters.where((one) => one['state'] == 'no_source').toList();
    // Kept until the page is asked again and nothing stands there any more.
    final kept = matters.any((one) => one['state'] == _kept) ? _kept : null;
    final shown = [
      for (final one in matters)
        if (kept == null || one['state'] == kept) one,
    ];
    final american = meta['asks_us_classification'] == true
        ? mapOrNull(data['us_classification']) ?? const <String, dynamic>{}
        : null;
    Widget us(Cuts? grip) => _American(desk, american!, grip: grip);

    return Sides([
      ...gripped(
        context,
        above: (grip) => _Lead(
          matters,
          meta,
          kept: kept,
          onKeep: (state) => setState(() => _kept = state == kept ? null : state),
          grip: grip,
        ),
        below: lacking.isNotEmpty
            ? (grip) => _Lacking(desk, lacking, grip: grip)
            : american != null
            ? us
            : null,
      ),
      if (lacking.isNotEmpty && american != null) Aside(us(null)),
      for (final group in _groups)
        if (shown.where((one) => one['group'] == group).toList() case final rows
            when rows.isNotEmpty)
          _Group(desk, group, rows, told: lacking.firstOrNull?['domain']),
      Aside(_Forms(rowsOf(data['forms']), viewed: desk.subject.viewed)),
    ]);
  }
}

/// How many of the matters an approved rule answers for, over the board of all of them.
class _Lead extends StatelessWidget {
  const _Lead(this.matters, this.meta, {required this.kept, required this.onKeep, this.grip});

  final List<Json> matters;
  final Json meta;
  final String? kept;
  final ValueChanged<String> onKeep;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    int count(String state) => matters.where((one) => one['state'] == state).length;
    final asOf = isolated(formats.date('${meta['as_of']}'));

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Headline(_said(strings, 'lead'), about: '${strings('legal.shared.asOf')} $asOf'),
            // The count leads, and what it is of stands beside it in the same line.
            LeadCount(
              count('rule_in_force'),
              of: _said(strings, 'some', {
                'n': '',
                'all': isolated(formats.count(matters.length)),
              }).trim(),
            ),
            _Board(matters, kept: kept),
            LeadPress.line(context, [
              for (final MapEntry(key: state, value: hue) in _states.entries)
                if (count(state) case final n when n > 0)
                  LeadPress(
                    _stateOf(strings, state),
                    formats.count(n),
                    hue: hue,
                    isChosen: state == kept,
                    onTap: () => onKeep(state),
                  ),
            ]),
            SmallWords([inLanguage(strings, meta['coverage_note'], meta['coverage_note_ar'])]),
            AboveGrip(grip),
          ],
        ),
      ),
    );
  }
}

/// Every matter as a field beside the others of its kind. Where one state is kept the fields of the others go out. The
/// presses under it say the same in words.
class _Board extends StatelessWidget {
  const _Board(this.matters, {this.kept});

  final List<Json> matters;
  final String? kept;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final groups = {
      for (final group in _groups) group: matters.where((one) => one['group'] == group).toList(),
    }..removeWhere((_, rows) => rows.isEmpty);
    final most = groups.values.fold(1, (most, rows) => rows.length > most ? rows.length : most);
    final isOver = MediaQuery.textScalerOf(context).scale(1) > 1.3;

    return ExcludeSemantics(
      child: LayoutBuilder(
        builder: (context, room) {
          final names = isOver ? 0.0 : room.maxWidth * 0.38;
          final field = ((room.maxWidth - names - (most - 1) * Space.one) / most)
              .clamp(8.0, 34.0)
              .toDouble();
          Widget fields(List<Json> rows) => Row(
            spacing: Space.one,
            children: [
              for (final one in rows)
                Opacity(
                  opacity: kept == null || one['state'] == kept ? 1 : 0.2,
                  child: Container(
                    width: field,
                    height: 24,
                    decoration: bead(
                      context,
                      _states['${one['state']}']?.call(context.hues).hue,
                      corner: Corner.mark,
                      edge: context.shades.text2,
                      width: 1.5,
                    ),
                  ),
                ),
            ],
          );

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              for (final MapEntry(key: group, value: rows) in groups.entries)
                if (Text(
                      _said(strings, 'group.$group'),
                      style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                    )
                    case final name)
                  isOver
                      ? Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          spacing: Space.one,
                          children: [name, fields(rows)],
                        )
                      : Row(
                          children: [
                            SizedBox(
                              width: names,
                              child: Padding(
                                padding: const EdgeInsetsDirectional.only(end: Space.two),
                                child: name,
                              ),
                            ),
                            fields(rows),
                          ],
                        ),
            ],
          );
        },
      ),
    );
  }
}

/// What no rule can answer because nobody keeps the record it is read from: the first with its reason and the way to its
/// page, the others by name.
class _Lacking extends StatelessWidget {
  const _Lacking(this.desk, this.lacking, {this.grip});

  final TaxDesk desk;
  final List<Json> lacking;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      rank: desk.mayRecord && pageOfMatter(desk, lacking.first['domain']) != null
          ? Rank.signal
          : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            BesideGrip(grip, child: Headline(_stateOf(strings, 'no_source'))),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final (index, one) in lacking.indexed)
                  if (pageOfMatter(desk, one['domain']) case final page)
                    EntryRow(
                      name: _nameOf(strings, one),
                      about: index == 0 ? inLanguage(strings, one['why'], one['why_ar']) : null,
                      goesOn: page != null,
                      onTap: page == null ? null : () => openAndReturn(context, page),
                    ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

/// The matters of one kind. A state all of them have is said once, under its name.
class _Group extends StatelessWidget {
  const _Group(this.desk, this.group, this.rows, {this.told});

  final TaxDesk desk;
  final String group;
  final List<Json> rows;

  /// The matter whose reason was given over the rows.
  final Object? told;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final shared = sharedState(rows, (one) => one['state']);

    return RowPanel(
      title: _said(strings, 'group.$group'),
      about: shared == null ? null : _stateOf(strings, shared),
      children: [
        for (final matter in rows)
          _Matter(
            desk,
            matter,
            key: ValueKey(matter['domain']),
            saysState: shared == null,
            saysWhy: matter['domain'] != told,
          ),
      ],
    );
  }
}

/// A matter, where it stands and the page it is read on. The rules that answer for it open under it.
class _Matter extends StatefulWidget {
  const _Matter(
    this.desk,
    this.matter, {
    super.key,
    required this.saysState,
    required this.saysWhy,
  });

  final TaxDesk desk;
  final Json matter;
  final bool saysState;

  /// False for the one whose reason stands in the piece over the rows.
  final bool saysWhy;

  @override
  State<_Matter> createState() => _MatterState();
}

class _MatterState extends State<_Matter> {
  bool _isOpen = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final matter = widget.matter;
    final rules = rowsOf(matter['rules']);
    final page = pageOfMatter(widget.desk, matter['domain']);
    final why = widget.saysWhy ? inLanguage(strings, matter['why'], matter['why_ar']) : null;
    final hue = _states['${matter['state']}']?.call(context.hues).hue;

    return EntryRow(
      name: _nameOf(strings, matter),
      figure: widget.saysState
          ? Row(
              mainAxisSize: MainAxisSize.min,
              spacing: Space.two,
              children: [
                Flexible(
                  child: Text(
                    _stateOf(strings, matter['state']),
                    style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                  ),
                ),
                Container(
                  width: 12,
                  height: 12,
                  decoration: bead(
                    context,
                    hue,
                    corner: Corner.mark,
                    edge: context.shades.text3,
                    width: 1.5,
                  ),
                ),
              ],
            )
          : null,
      goesOn: page != null,
      onTap: page == null ? null : () => openAndReturn(context, page),
      beneath: rules.isEmpty && why == null
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (why != null) SmallWords([why]),
                if (rules.isNotEmpty)
                  WordLink.folds(
                    strings.plural('legal.taxRegister.matters.rules', rules.length),
                    isOpen: _isOpen,
                    onPressed: () => setState(() => _isOpen = !_isOpen),
                  ),
                // Two countries may have a rule of one name, so each says where it is from.
                if (_isOpen)
                  SmallWords([
                    for (final rule in rules)
                      together(strings, [
                        _said(strings, 'rule', {
                          'title': named(titleOf(strings, rule)),
                          'place': inLanguage(strings, rule['place'], rule['place_ar']),
                        }),
                        if (rule['contested'] == true) _said(strings, 'contested'),
                      ]),
                  ]),
              ],
            ),
    );
  }
}

/// The forms an approved rule asks for, and whether it asks this company for them. Those that do not apply are folded.
class _Forms extends StatelessWidget {
  const _Forms(this.forms, {required this.viewed});

  final List<Json> forms;
  final bool viewed;

  /// So many that apply stand in sight. More of them are one line that opens.
  static const _inSight = 3;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    List<Json> of(String applies) => forms.where((one) => one['applies'] == applies).toList();
    Widget line(String applies, List<Json> rows) => CalmLine(
      _said(strings, 'applies.$applies'),
      [for (final form in rows) _title(strings, form)],
      [for (final form in rows) _row(context, form, saysState: false)],
    );
    final (asked, others) = (of('yes'), of('no'));

    return RowPanel(
      title: _said(strings, 'forms'),
      children: [
        if (forms.isEmpty)
          NothingYet(viewed ? strings('legal.view.nothing') : _said(strings, 'formsNone')),
        // What somebody has to record first goes before what is settled.
        for (final form in forms)
          if (form['applies'] != 'yes' && form['applies'] != 'no')
            _row(context, form, saysState: rowsOf(form['needs']).isEmpty),
        if (asked.length > _inSight)
          line('yes', asked)
        else
          for (final form in asked) _row(context, form, saysState: true),
        if (others.isNotEmpty) line('no', others),
      ],
    );
  }

  static String _title(Strings strings, Json form) => titleOf(strings, form) ?? named(form['form']);

  Widget _row(BuildContext context, Json form, {required bool saysState}) {
    final strings = Strings.of(context);
    final needs = [
      for (final gap in rowsOf(form['needs'])) ?inLanguage(strings, gap['label'], gap['label_ar']),
    ];

    return EntryRow(
      name: _title(strings, form),
      about: _said(strings, 'form', {
        'form': named(form['form']),
        'place': inLanguage(strings, form['place'], form['place_ar']),
        'frequency': oftenText(strings, form['frequency']),
      }),
      figure: saysState
          ? Text(
              _said(strings, 'applies.${form['applies']}'),
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            )
          : null,
      beneath: needs.isEmpty
          ? null
          : ProseText(
              _said(strings, 'waitsFor', {'what': formatsOf(context).list(needs)}),
              style: context.type.bodySmall?.copyWith(color: context.hues.amber.ink),
            ),
    );
  }
}

/// How the United States classifies the company, which its legal form does not say.
class _American extends StatelessWidget {
  const _American(this.desk, this.held, {this.grip});

  final TaxDesk desk;

  /// Empty where nobody recorded it.
  final Json held;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(_said(strings, 'us'))),
            Text(
              held.isEmpty
                  ? strings('legal.shared.notRecorded')
                  : inLanguage(strings, held['label'], held['label_ar']) ?? '',
              style: context.type.titleLarge,
            ),
            SmallWords(
              held.isEmpty
                  ? [desk.subject.viewed ? strings('legal.view.nothing') : _said(strings, 'usNone')]
                  : [
                      _said(strings, 'usSince', {
                        'on': isolated(formatsOf(context).date('${held['since']}')),
                      }),
                      if (held['verified'] != true) _said(strings, 'usUnchecked'),
                    ],
            ),
            if (held['basis'] case final basis?) QuoteText('$basis'),
            if (!desk.auth.fromOutside) CompanyFileLink(desk, 'tax'),
          ],
        ),
      ),
    );
  }
}
