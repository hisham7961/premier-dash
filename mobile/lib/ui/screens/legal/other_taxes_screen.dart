/// The taxes that are not the sales tax, over one filing period: withholding, payroll, customs,
/// corporate income and digital services — V4 §10.
///
/// The one that gets furthest leads, with what it is charged on as a line and the tax as the part taken out of it. What
/// waits for a word from somebody here grips into it, or else the rate it was taken at. One with no figure is a row that
/// says what it is missing, because a tax absent from a screen reads as a tax with nothing owed.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/other_taxes.dart';
import '../../../models/papers.dart' show inLanguage, nameOf;
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/figures.dart' show ExplainNotes, figureNotes;
import '../../widgets/primitives.dart' show isolated;
import '../../widgets/states.dart';
import 'area_pieces.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'legal_rates.dart';
import 'market_pieces.dart';
import 'supply_kinds_screen.dart';
import 'tax_credit_pieces.dart';
import 'tax_register_screen.dart' show registerOfCredits;
import 'tax_withholding_screen.dart';

class OtherTaxesScreen extends StatelessWidget {
  const OtherTaxesScreen({super.key, required this.auth, required this.filters, this.now});

  final AuthController auth;
  final FiltersController filters;

  /// Stated by a test and a picture, so that neither changes with the quarter it is run in.
  final DateTime? now;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.otherTaxes,
    title: Strings.of(context)('legal.otherTax.title'),
    auth: auth,
    filters: filters,
    entity: true,
    period: true,
    now: now,
    hasSides: true,
    regions: (context, subject) => [
      AsyncSection<Map<String, dynamic>>(
        rows: 3,
        panel: true,
        load: () => LegalRepository(
          auth.api,
        ).otherTaxes(entityId: subject.entityId, from: subject.period.from, to: subject.period.to),
        builder: (context, payload) => _Taxes(
          data: mapOf(payload['data']),
          meta: mapOf(payload['meta']),
          // What a sale is called abroad is where the answer to an unclassified service is kept.
          classify: auth.fromOutside
              ? null
              : () => openAndReturn(context, SupplyKindsScreen(auth: auth, filters: filters)),
          documents: () =>
              openAndReturn(context, TaxWithholdingScreen(auth: auth, filters: filters)),
          ledger: auth.opens(LegalModule.taxLedger)
              ? () => openAndReturn(context, LegalModule.taxLedger.screen(auth, filters))
              : null,
          credits: registerOfCredits(context, auth, filters),
        ),
      ),
    ],
  );
}

class _Taxes extends StatelessWidget {
  const _Taxes({
    required this.data,
    required this.meta,
    required this.classify,
    required this.documents,
    required this.ledger,
    required this.credits,
  });

  final Map<String, dynamic> data;
  final Map<String, dynamic> meta;

  /// Where somebody says what a service is, which some of these taxes wait for. Null for an adviser
  /// from outside, who reads that it waits.
  final VoidCallback? classify;

  /// What is withheld, document by document.
  final VoidCallback documents;

  /// What is owed and paid of every tax. Null for a reader it stays closed to.
  final VoidCallback? ledger;

  /// The register of credits. Null for a reader it stays closed to.
  final VoidCallback? credits;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    String said(String key) => strings('legal.otherTax.$key');

    final taxes = OtherTax.all(data);
    final lead = OtherTax.lead(taxes);
    final elsewhere = mapOf(data['sales_tax_is_elsewhere']);
    final worked = taxes.where((tax) => tax != lead && tax.isWorkedOut).toList();
    final others = taxes.where((tax) => tax != lead && !tax.isWorkedOut).toList();
    // What waits for a word from this reader stands on the signal; the row of its tax does not say it again.
    final waiting = classify == null
        ? const <OtherTax>[]
        : taxes.where((tax) => tax.waiting.isNotEmpty).toList();

    // Another silence than having nothing to apply a rate to.
    final withoutRules = [
      for (final tax in others)
        if (!tax.missing && tax.rules.isEmpty && tax.contested.isEmpty) said('tax.${tax.tax}'),
    ];
    // One that waits and has no rate to show is said whole by the signal.
    final rows = [
      for (final tax in others)
        if (!waiting.contains(tax) || tax.rules.isNotEmpty || tax.contested.isNotEmpty) tax,
    ];
    final hasRate = lead.rules.isNotEmpty;

    return Sides([
      ...gripped(
        context,
        above: (grip) => _Lead(lead, grip: grip, documents: documents),
        below: waiting.isNotEmpty
            ? (grip) => _Waits(waiting, grip: grip, classify: classify!)
            : hasRate
            ? (grip) => _RatesOfLead(lead, grip: grip)
            : null,
      ),
      if (lead.contested.isNotEmpty) ContestedRules(lead.contested),
      if (hasRate && waiting.isNotEmpty) _RatesOfLead(lead),
      if (lead.credits case final held?) CreditsHeld(held, open: credits),
      for (final tax in worked) ...[
        Aside(_WorkedOut(tax, isSaid: waiting.contains(tax))),
        if (tax.credits case final held?)
          Aside(CreditsHeld(held, tax: said('tax.${tax.tax}'), open: credits)),
      ],
      if (rows.isNotEmpty || withoutRules.isNotEmpty)
        Aside(
          RowPanel(
            title: said('others'),
            about: said('othersNote'),
            foot: withoutRules.isEmpty
                ? null
                : SmallWords([
                    strings('legal.otherTax.noRulesFor', {'taxes': formats.list(withoutRules)}),
                  ]),
            children: [for (final tax in rows) _OtherTax(tax, isSaid: waiting.contains(tax))],
          ),
        ),
      if (elsewhere.isNotEmpty || ledger != null)
        Aside(
          RowPanel(
            title: said('tax.sales_tax'),
            about: inLanguage(strings, elsewhere['note'], elsewhere['note_ar']),
            children: [
              if (ledger case final open?)
                EntryRow(name: strings('legal.taxWork.openLedger'), goesOn: true, onTap: open),
            ],
          ),
        ),
      ExplainNotes([
        // What the two figures of the lead rest on; why one is missing stands on the lead.
        for (final metric in [lead.estimated, lead.base])
          if (metric.isEstimate && metric.basis != null)
            metric.basisText(strings.isArabic, strings.or, strings('metric.estimateNote')),
        meta['withholding_note'],
        meta['estimate_note'],
        meta['unmeasured_note'],
      ]),
    ]);
  }
}

/// Why figures are missing, each sentence once. What an estimate rests on is none of them.
Set<String> _refusals(Strings strings, Iterable<Metric> metrics) => {
  for (final note in figureNotes([for (final one in metrics) ('', one)], strings)) note.text,
};

double _sized(Metric metric) => double.tryParse('${metric.raw}') ?? 0;

/// What a tax is charged on as one line, and the tax as the part of it that is taken, hatched where it is an estimate.
class _TakenOf extends StatelessWidget {
  const _TakenOf(this.base, this.tax, {this.high = 12});

  final Metric base;
  final Metric tax;
  final double high;

  static bool isDrawn(Metric base, Metric tax) =>
      base.isAvailable &&
      tax.isAvailable &&
      base.currency == tax.currency &&
      _sized(base) > 0 &&
      _sized(tax) >= 0 &&
      _sized(tax) <= _sized(base);

  @override
  Widget build(BuildContext context) => Bullet(
    value: _sized(tax),
    of: _sized(base),
    color: context.hues.coral.hue,
    high: high,
    isNotYet: tax.isEstimate,
  );
}

/// The tax that gets furthest.
class _Lead extends StatelessWidget {
  const _Lead(this.tax, {required this.grip, required this.documents});

  final OtherTax tax;
  final Cuts? grip;
  final VoidCallback documents;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final excluded = tax.excluded;

    return Tile(
      title: strings('legal.otherTax.tax.${tax.tax}'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Figure(tax.estimated, size: FigureSize.lead),
            if (_TakenOf.isDrawn(tax.base, tax.estimated))
              _TakenOf(tax.base, tax.estimated, high: 28),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                EntryRow(name: strings('legal.otherTax.base'), figure: Figure(tax.base)),
                if (excluded != null)
                  EntryRow(
                    name: strings.plural('legal.otherTax.excludedDocuments', excluded.documents),
                    about: inLanguage(strings, excluded.reason, excluded.reasonAr),
                    figure: Figure(excluded.amount),
                  ),
              ],
            ),
            if (_refusals(strings, [tax.estimated, tax.base, ?excluded?.amount]) case final why
                when why.isNotEmpty || tax.rules.isEmpty)
              SmallWords([...why, if (tax.rules.isEmpty) strings('legal.otherTax.noRules')]),
            AboveGrip(grip, child: LeadsOn(strings('legal.taxWork.tabs.withholding'), documents)),
          ],
        ),
      ),
    );
  }
}

/// The rate the tax was taken at, on the hue of what is outside.
class _RatesOfLead extends StatelessWidget {
  const _RatesOfLead(this.tax, {this.grip});

  final OtherTax tax;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final changed = [for (final date in tax.changedOn) isolated(formats.date(date))];

    return Tile(
      grip: grip,
      block: (hues) => hues.sky,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Text(strings('legal.tax.ratesInForce'), style: context.type.titleMedium),
            ),
            if (changed.isNotEmpty)
              SmallWords([
                strings('legal.otherTax.rateChanged', {'dates': formats.list(changed)}),
              ]),
            RatesInForce(tax.rules),
          ],
        ),
      ),
    );
  }
}

/// What was left out of a tax until somebody here says what was supplied.
class _Waits extends StatelessWidget {
  const _Waits(this.taxes, {required this.grip, required this.classify});

  final List<OtherTax> taxes;
  final Cuts? grip;
  final VoidCallback classify;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String nameOfTax(OtherTax tax) => strings('legal.otherTax.tax.${tax.tax}');

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Text(nameOfTax(taxes.first), style: context.type.titleMedium)),
            for (final (index, tax) in taxes.indexed) ...[
              if (index > 0) Text(nameOfTax(tax), style: context.type.titleMedium),
              for (final one in tax.waiting)
                Text(
                  inLanguage(strings, one['text'], one['text_ar']) ?? '',
                  style: context.type.bodyLarge,
                ),
            ],
            Act(strings('legal.otherTax.classify'), kind: ActKind.main, onPressed: classify),
          ],
        ),
      ),
    );
  }
}

/// Another tax that comes to something: country by country where each works out its own, and never
/// added together.
class _WorkedOut extends StatelessWidget {
  const _WorkedOut(this.row, {required this.isSaid});

  final OtherTax row;

  /// What it waits for stands on the signal already.
  final bool isSaid;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.otherTax.$key');

    List<Widget> figures(String name, Metric base, Metric estimated, [Metric? after]) => [
      EntryRow(
        name: name,
        figure: Figure(estimated),
        beneath: _TakenOf.isDrawn(base, estimated) ? _TakenOf(base, estimated) : null,
      ),
      EntryRow(
        name: said('base'),
        figure: Figure(base, size: FigureSize.dense),
      ),
      if (after != null)
        EntryRow(
          name: said('afterCredits'),
          figure: Figure(after, size: FigureSize.dense),
        ),
      if (figureNotes([('', base), ('', estimated)], strings, basis: true) case final notes
          when notes.isNotEmpty)
        SmallWords([for (final note in notes) note.text]),
    ];

    return RowPanel(
      title: said('tax.${row.tax}'),
      about: row.places.length > 1 ? said('onlyByPlace') : null,
      children: [
        if (row.places.isEmpty) ...figures(said('estimated'), row.base, row.estimated),
        for (final one in row.places)
          ...figures(nameOf(strings, one.place) ?? '', one.base, one.estimated, one.afterCredits),
        if (row.contested.isNotEmpty) ContestedRules(row.contested),
        if (row.rules.isNotEmpty) RatesInForce(row.rules),
        if (!isSaid && row.waiting.isNotEmpty) SmallWords(_waitsFor(strings, row)),
      ],
    );
  }
}

List<String?> _waitsFor(Strings strings, OtherTax tax) => [
  for (final one in tax.waiting) inLanguage(strings, one['text'], one['text_ar']),
];

/// A tax with no figure of its own here, and why. Its rates stand at its end, and open under it with the rule and the
/// days of each.
class _OtherTax extends StatelessWidget {
  const _OtherTax(this.row, {required this.isSaid});

  final OtherTax row;

  /// What it waits for stands on the signal already.
  final bool isSaid;

  /// In one sentence about this tax.
  String? _whyNone(Strings strings) {
    if (row.missing) return strings('legal.otherTax.missing');
    if (row.base.reason == 'base_not_mirrored') {
      return strings('legal.otherTax.chargedOn.${row.tax}');
    }

    final metric = row.base.isAvailable ? row.estimated : row.base;

    return metric.refusalText(strings.isArabic, strings.or, strings('metric.unavailable'));
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final name = strings('legal.otherTax.tax.${row.tax}');
    final why = _whyNone(strings);
    final rates = {
      for (final rate in row.rules.whereType<Map<dynamic, dynamic>>()) percentOf(rate['rate']),
    };

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (row.rules.isEmpty)
          EntryRow(name: name, about: why)
        else
          FoldRow(
            name: name,
            about: why,
            figureText: rates.join(' · '),
            within: (context) => RatesInForce(row.rules),
          ),
        if (row.contested.isNotEmpty) ContestedRules(row.contested),
        // An adviser from outside reads that it waits, where the reason has not said it.
        if (!isSaid)
          if (_waitsFor(strings, row).where((one) => one != why).toList() case final waits
              when waits.isNotEmpty)
            SmallWords(waits),
      ],
    );
  }
}
