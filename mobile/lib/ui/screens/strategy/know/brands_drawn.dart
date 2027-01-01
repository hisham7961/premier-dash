/// What the pages about the brands and what is sold under them draw: the products in the hue of our role, the
/// roles nobody proves, the first thing that waits for a yes, and what is needed of a record once a year.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../parts/figures.dart';
import '../parts/said.dart';
import '../parts/words.dart';
import '../parts/statement.dart';
import 'know_parts.dart';
import 'know_words.dart';

String phoneSays(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('strategy.phone.know.$key', args);

/// What the company is to a brand has one hue on every page: what is its own, what it alone may sell, what it
/// sells for somebody, what it buys and sells again, and what nobody has said.
HueStep Function(Spectrum hues) hueOfRole(Object? role) => switch (role) {
  'owner' || 'own_label' || 'licensee' => (hues) => hues.violet,
  'exclusive_distributor' => (hues) => hues.azure,
  'agent' => (hues) => hues.teal,
  'distributor' => (hues) => hues.sky,
  'reseller' => (hues) => hues.amber,
  _ => (hues) => hues.mute,
};

Object? _firstRole(Json brand) => rowsOf(brand['roles']).firstOrNull?['role'];

/// A role holds without doubt only where a document proves it, in every country it was said for.
bool isUnproven(Json brand) =>
    rowsOf(brand['roles']).isEmpty ||
    rowsOf(brand['roles']).any((role) => role['is_proven'] != true);

int _offersOf(Json brand) => (shareOf(brand['offers']) ?? 0).toInt();

/// A state is said where it is not the usual one.
NewsMark? stateMark(KnowWords words, Json one) => one['state'] == 'confirmed'
    ? null
    : NewsMark(
        words.nameOf('states', one['state']) ?? '',
        news: one['state'] == 'proposed' ? News.watch : News.calm,
      );

/// Every product as a dot in the hue of our role in its brand, a ring where no document proves that role.
class CarriedLead extends StatelessWidget {
  const CarriedLead(this.brands, {super.key, required this.words, this.grip});

  final List<Json> brands;
  final KnowWords words;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = words.strings;
    final byRole = <(Object?, bool), int>{};
    for (final one in brands) {
      if (_offersOf(one) == 0) continue;
      final key = (_firstRole(one), isUnproven(one));
      byRole[key] = (byRole[key] ?? 0) + _offersOf(one);
    }
    final parts = byRole.entries.toList()..sort((a, b) => b.value.compareTo(a.value));
    final all = parts.fold(0, (sum, one) => sum + one.value);
    String nameOf((Object?, bool) key) =>
        words.nameOf('roles', key.$1) ?? strings('strategy.know.brands.noRole');

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: phoneSays(strings, 'carried'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Wrap(
              crossAxisAlignment: WrapCrossAlignment.end,
              spacing: Space.two,
              children: [
                Digits(Decimal.tryParse(all), style: FigureSize.lead.style(context)),
                Text(
                  strings.plural('strategy.phone.know.under', all, {
                    'brands': strings.plural('strategy.phone.know.brands', brands.length),
                  }),
                  style: context.type.bodyMedium,
                ),
              ],
            ),
            CountDots(
              [for (final one in parts) (nameOf(one.key), one.value, hueOfRole(one.key.$1))],
              says: [for (final one in parts) '${nameOf(one.key)}: ${one.value}']
                  .join(strings.isArabic ? '، ' : ', '),
              unsure: {
                for (final (at, one) in parts.indexed)
                  if (one.key.$2) at,
              },
            ),
            AboveGrip(
              grip,
              child: Wrap(
                spacing: Space.four,
                runSpacing: Space.one,
                children: [
                  for (final one in parts)
                    Row(
                      mainAxisSize: MainAxisSize.min,
                      spacing: Space.one,
                      children: [
                        HueMark(hueOfRole(one.key.$1)),
                        Flexible(child: Text(nameOf(one.key), style: context.type.bodySmall)),
                        Digits(Decimal.tryParse(one.value), style: context.type.labelLarge),
                      ],
                    ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// The brands in which our role rests on nobody's paper, on one block: each by its name with what is said of it.
class UnprovenRoles extends StatelessWidget {
  const UnprovenRoles(
    this.brands, {
    super.key,
    required this.desk,
    this.isEvery = false,
    this.grip,
  });

  /// None of the brands of the company has its document.
  final bool isEvery;

  final List<Json> brands;
  final KnowDesk desk;
  final Cuts? grip;

  static const int _atOnce = 3;

  @override
  Widget build(BuildContext context) {
    final (strings, words) = (desk.strings, desk.words);
    Widget row(Json one) => EntryRow(
      name: words.named(one) ?? '',
      about: words.nameOf('roles', _firstRole(one)) ?? strings('strategy.know.brands.noRole'),
      goesOn: true,
      onTap: desk.tap(context, '/strategy/brands/${one['id']}'),
    );
    // What nobody has said stands by its name; where every brand lacks its document, that is one sentence and
    // no second list of the same names.
    final unsaid = [
      for (final one in brands)
        if (rowsOf(one['roles']).isEmpty) one,
    ];
    final all = isEvery ? unsaid : [...unsaid, ...brands.where((one) => !unsaid.contains(one))];

    return Tile(
      block: (hues) => hues.amber,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.one, [
          BesideGrip(
            grip,
            child: isEvery
                ? Text(strings('strategy.know.brand.notProven'), style: context.type.titleSmall)
                : NameAndFigure(
                    least: 120,
                    way: Directionality.of(context),
                    children: [
                      Text(phoneSays(strings, 'unproven'), style: context.type.titleMedium),
                      Digits(
                        Decimal.tryParse(brands.length),
                        style: FigureSize.head.style(context),
                      ),
                    ],
                  ),
          ),
          // Of all of them it is one sentence: how many there are stands in the lead.
          if (isEvery) Text(phoneSays(strings, 'unprovenAll'), style: context.type.titleLarge),
          for (final one in all.take(_atOnce)) row(one),
          if (all.length > _atOnce)
            FoldRow(
              name: strings('legal.document.showAll'),
              figureText: '+${all.length - _atOnce}',
              within: (_) => PartsBelow([for (final one in all.skip(_atOnce)) row(one)]),
            ),
        ]),
      ),
    );
  }
}

/// The first of a list that waits for a yes, on the signal: what it is, why it was found, and both answers under
/// the thumb. An answered one leaves and the next stands here.
class FirstAsked extends StatelessWidget {
  const FirstAsked({
    super.key,
    required this.desk,
    required this.register,
    required this.asks,
    this.name,
    required this.waiting,
    this.about,
    this.grip,
  });

  final KnowDesk desk;
  final String register;
  final String asks;
  final String? Function(Json one)? name;
  final String? Function(Json one)? about;
  final List<Json> waiting;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = desk.strings;
    final one = waiting.first;
    final line = about?.call(one) ?? '';

    return Tile(
      rank: Rank.signal,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          BesideGrip(grip, child: Text(asks, style: context.type.titleSmall)),
          // On its own record the piece above has said its name.
          if (name?.call(one) case final called?)
            MediaQuery.withClampedTextScaling(
              maxScaleFactor: 1.25,
              child: ProseText(isolated(called), style: context.type.titleLarge),
            ),
          if (line.isNotEmpty) ProseText(line, style: context.type.bodySmall),
          SaidLines(one['why']),
          IsItSo(
            desk: desk,
            register: register,
            id: idOf(one['id']),
            isEven: true,
            asksWhy: name == null,
            name: register == 'assets' ? desk.words.nameOfAsset(one) : desk.words.named(one),
          ),
          if (waiting.length > 1)
            Text(
              strings.plural('strategy.phone.know.moreWait', waiting.length - 1),
              style: context.type.bodySmall,
            ),
        ]),
      ),
    );
  }
}

/// Why a record stands in its register, where the piece that asks for a yes does not say it: to whoever may not
/// answer, and once it was answered.
Widget whyOf(KnowDesk desk, String register, Json one) =>
    one['state'] == 'proposed' && desk.words.mayDecide(register)
    ? const SizedBox.shrink()
    : Builder(
        builder: (context) =>
            SaidLines(one['why'], title: desk.strings('strategy.know.record.why')),
      );

/// A piece that leads with the one that answers it: gripping on a phone, side by side in a window.
Widget leading(
  BuildContext context,
  Widget Function(Cuts? grip) lead,
  Widget Function(Cuts? grip)? next, {
  List<Widget> beneath = const [],
}) => next == null && beneath.isEmpty
    ? lead(null)
    : Gripping.isFor(context)
    ? Gripping(above: lead, below: next, beneath: beneath)
    : Sides.led([lead(null), ?next?.call(null), ...beneath]);

/// Where our role holds: whole where a document proves it, an empty outline where none does.
class CountryMarks extends StatelessWidget {
  const CountryMarks(this.rights, {super.key, required this.words});

  final List<Json> rights;
  final KnowWords words;

  @override
  Widget build(BuildContext context) {
    final strings = words.strings;

    return Wrap(
      spacing: Space.two,
      runSpacing: Space.two,
      children: [
        for (final one in rights)
          if (hueOfRole(one['role'])(context.hues) case final hue)
            Semantics(
              label:
                  '${countryName(strings, one['country']) ?? strings('strategy.know.brand.everywhere')}: '
                  '${strings('strategy.know.brand.${one['is_proven'] == true ? 'isProven' : 'notProven'}')}',
              excludeSemantics: true,
              child: DecoratedBox(
                decoration: bead(
                  context,
                  one['is_proven'] == true ? hue.hue : null,
                  edge: hue.hue,
                  width: 2,
                ),
                child: Padding(
                  padding: const EdgeInsets.symmetric(horizontal: Space.three, vertical: Space.one),
                  child: Text(
                    countryName(strings, one['country']) ??
                        strings('strategy.know.brand.everywhere'),
                    style: context.type.titleSmall?.copyWith(
                      color: one['is_proven'] == true ? hue.ink : null,
                    ),
                  ),
                ),
              ),
            ),
      ],
    );
  }
}

/// What is needed of a record once a year, each folded with how much lies in it: the facts, what it rests on and
/// what became of it.
class RestOfRecord extends StatelessWidget {
  const RestOfRecord(
    this.one, {
    super.key,
    required this.words,
    required this.title,
    required this.facts,
    this.foot,
  });

  final Json one;
  final KnowWords words;
  final String title;
  final List<(String, String?)> facts;

  /// What is to be said of all of it, under its rows.
  final Widget? foot;

  @override
  Widget build(BuildContext context) {
    final strings = words.strings;
    final known = [
      for (final (label, value) in facts)
        if (value != null && value.isNotEmpty) (label, value as Object),
    ];
    String count(Object? rows) => formatsOf(context).count(rowsOf(rows).length);

    return RowPanel(
      children: [
        FoldRow(
          name: title,
          figureText: formatsOf(context).count(known.length),
          within: (_) => Pairs(known),
        ),
        FoldRow(
          name: strings('strategy.parts.evidence.open'),
          figureText: count(mapOf(one['evidence'])['rows']),
          within: (_) => EvidenceList(mapOrNull(one['evidence'])),
        ),
        FoldRow(
          name: strings('strategy.know.history.title'),
          figureText: count(one['history']),
          within: (_) => ChangeHistory(one['history'], words: words),
        ),
        if (foot case final said?)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.three),
            child: said,
          ),
      ],
    );
  }
}

/// Our role in one brand, on black: what we are to it, where that holds and whether a document proves it, and what
/// can be done with the brand.
class RoleLead extends StatelessWidget {
  const RoleLead(this.one, {super.key, required this.desk, this.grip});

  final Json one;
  final KnowDesk desk;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final (strings, words) = (desk.strings, desk.words);
    final inForce = [
      for (final right in rowsOf(one['rights']))
        if (right['withdrawn_at'] == null) right,
    ];

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: strings('strategy.know.brand.roleIs'),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          MediaQuery.withClampedTextScaling(
            maxScaleFactor: 1.25,
            child: PartsBelow(spacing: 0, [
              ProseText(
                words.nameOf('roles', one['role']) ?? strings('strategy.know.brand.noRole'),
                style: context.type.headlineMedium,
              ),
              ProseText(isolated(words.named(one) ?? ''), style: context.type.titleMedium),
            ]),
          ),
          if (inForce.isNotEmpty) CountryMarks(inForce, words: words),
          if (one['state'] != 'confirmed') ?stateMark(words, one),
          whyOf(desk, 'brands', one),
          if (one['state'] != 'proposed') registerActs(desk, 'brands', one),
          if (grip != null) AboveGrip(grip),
        ]),
      ),
    );
  }
}

/// What we ask for it: each amount with where it holds, since when and who says so. What we were paid is [PaidFor].
class PriceLead extends StatelessWidget {
  const PriceLead(this.one, {super.key, required this.desk, this.grip});

  final Json one;
  final KnowDesk desk;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final (strings, words) = (desk.strings, desk.words);
    String t(String key, [Map<String, Object?>? args]) =>
        strings('strategy.know.offers.$key', args);
    final asked = [
      for (final price in rowsOf(one['published']))
        if (price['state'] == 'confirmed' || price['state'] == 'proposed') price,
    ];

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          MediaQuery.withClampedTextScaling(
            maxScaleFactor: 1.25,
            child: PartsBelow(spacing: Space.one, [
              Text(
                words.together([
                  words.nameOf('offer_kinds', one['kind']),
                  words.named(one['brand']),
                ]),
                style: context.type.bodySmall,
              ),
              ProseText(isolated(words.named(one) ?? ''), style: context.type.titleLarge),
              // Whoever can answer it is asked on the piece under this one.
              if (one['state'] != 'proposed' || !words.mayDecide('offers')) ?stateMark(words, one),
            ]),
          ),
          Text(t('asked'), style: context.type.titleSmall),
          if (asked.isEmpty) ProseText(t('noneAsked'), style: context.type.titleMedium),
          for (final (at, price) in asked.indexed)
            InkWell(
              onTap: desk.tap(context, '/strategy/knowledge?fact=${price['id']}'),
              child: PartsBelow(spacing: Space.one, [
                Row(
                  spacing: Space.two,
                  children: [
                    Expanded(
                      child: Text(
                        words.price(price['value'], price['market']) ??
                            strings('strategy.parts.notKnown'),
                        style: at == 0 ? context.type.headlineMedium : context.type.titleMedium,
                      ),
                    ),
                    // What the price rests on lies behind it.
                    Icon(Signs.onward, size: 18, color: context.shades.text3),
                  ],
                ),
                Wrap(
                  spacing: Space.two,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    StandingChip(
                      price['is_disputed'] == true ? 'conflicting' : '${price['standing']}',
                    ),
                    if (price['state'] == 'proposed')
                      NewsMark(words.nameOf('fact_states', price['state']) ?? '', news: News.watch),
                    if (price['said_on'] case final String day)
                      Text(formatsOf(context).date(day), style: context.type.bodySmall),
                  ],
                ),
              ]),
            ),
          whyOf(desk, 'offers', one),
          if (one['state'] != 'proposed') registerActs(desk, 'offers', one),
          if (grip != null) AboveGrip(grip),
        ]),
      ),
    );
  }
}

/// What we were paid for it, beside what we ask: a thing of its own, violet where the books know it.
class PaidFor extends StatelessWidget {
  const PaidFor(this.one, {super.key, required this.desk, this.grip});

  final Json one;
  final KnowDesk desk;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = desk.strings;
    String t(String key, [Map<String, Object?>? args]) =>
        strings('strategy.know.offers.$key', args);
    final realized = mapOrNull(one['realized']);
    final books = rowsOf(realized?['books']);
    final days = realized == null ? null : daysNamed(strings, realized['days']);

    return Tile(
      block: books.isEmpty ? null : (hues) => hues.violet,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          BesideGrip(grip, child: Text(t('paid'), style: context.type.titleSmall)),
          if (days != null) Text(t('paidDays', {'days': days}), style: context.type.bodySmall),
          if (books.isEmpty) ProseText(t('notInBooks'), style: context.type.titleMedium),
          // The one company that sold it stands under its amount, several beside theirs.
          if (books case [final only]) ...[
            Figure(Metric.from(only['average']), size: FigureSize.head),
            Text(isolated('${only['name'] ?? ''}'), style: context.type.bodySmall),
            for (final note in figureNotes(
              [('${only['name'] ?? ''}', Metric.from(only['average']))],
              strings,
              basis: true,
            ))
              ProseText(note.text, style: context.type.bodySmall),
          ] else
            for (final book in books)
              CenterFigure(
                label: isolated('${book['name'] ?? ''}'),
                figure: {'metric': book['average']},
                kind: MetricKind.money,
              ),
          // Why the two stand apart and are never set against each other.
          ProseText(t('pricesNote'), style: context.type.bodySmall),
        ]),
      ),
    );
  }
}
