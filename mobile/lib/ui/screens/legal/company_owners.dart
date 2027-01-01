/// How much of a company its recorded owners account for, class by class.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'company_words.dart';

class HoldingsPanel extends StatelessWidget {
  const HoldingsPanel(
    this.register, {
    super.key,
    this.rows = const [],
    this.title,
    this.unknown,
    this.rank = Rank.usual,
    this.block,
    this.grip,
    this.onOpen,
    this.foot,
  });

  /// The answer of `/legal/entities/{id}/ownership`.
  final Json register;

  /// Under the bands: the owners by name with what stands behind each, where the page has no list of them of its own.
  final List<Widget> rows;

  /// What it is called, and what it says where nobody recorded an owner, on a page of an earlier day.
  final String? title;
  final String? unknown;

  final Rank rank;
  final HueStep Function(Spectrum hues)? block;
  final Cuts? grip;
  final void Function(BuildContext tile)? onOpen;

  /// What stands last on it. Where a lower piece grips in, it keeps to the half that is left.
  final WidgetBuilder? foot;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final classes = rowsOf(register['classes']);
    final instead = register['withheld'] == true
        ? strings('legal.owners.withheld')
        : register['state'] == 'unknown' || classes.isEmpty
        ? unknown ?? strings('legal.owners.unknown')
        : null;

    return Tile(
      rank: rank,
      block: block,
      grip: grip,
      onOpen: onOpen,
      child: InHue(
        (hues) => hues.orchid,
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              ConstrainedBox(
                // The act in the corner cuts deeper than one line of words, and the band keeps clear of it.
                constraints: BoxConstraints(minHeight: onOpen == null ? 0 : 36),
                child: BesideGrip(grip, child: Headline(title ?? strings('legal.owners.title'))),
              ),
              if (instead != null)
                ProseText(
                  instead,
                  style: context.type.bodyMedium?.copyWith(color: context.shades.text3),
                )
              else
                for (final one in classes)
                  _Holding(one, isNamed: classes.length > 1, isListed: rows.isEmpty),
              ...rows,
              if (foot case final last?) Builder(builder: last),
            ],
          ),
        ),
      ),
    );
  }
}

class _Holding extends StatelessWidget {
  const _Holding(this.one, {required this.isNamed, required this.isListed});

  final Json one;
  final bool isNamed;

  /// Whether the owners are named under their band. Where the page has them as rows of their own it is not said twice.
  final bool isListed;

  static num _share(Object? share) => num.tryParse('${share ?? ''}') ?? 0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final holders = [
      for (final fact in bySize(rowsOf(one['holders'])))
        if (_share(mapOf(fact['value'])['percentage']) > 0) fact,
    ];
    final isOpen = one['state'] == 'incomplete';
    // One owner of the whole is a full band: where a row says who and how much, it would say it once more.
    final isOneAlone = !isListed && holders.length == 1 && one['state'] == 'complete';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (isNamed)
          Text(
            isolated('${one['class'] ?? strings('legal.owners.noClass')}'),
            style: context.type.titleSmall,
          ),
        if (!isOneAlone)
          ShareBand(
            [for (final fact in holders) _share(mapOf(fact['value'])['percentage'])],
            unknown: isOpen ? _share(one['unknown']) : 0,
            isWrong: one['state'] == 'over_one_hundred',
          ),
        if (isListed)
          for (final (name, share) in [
            for (final fact in holders)
              (
                fact['masked'] == true || isWithheld(mapOf(fact['value'])['name'])
                    ? strings('legal.record.nameWithheld')
                    : isolated('${mapOf(fact['value'])['name'] ?? ''}'),
                shareText(mapOf(fact['value'])['percentage']),
              ),
            if (isOpen) (strings('legal.twin.state.unknown'), shareText(one['unknown'])),
          ])
            EntryRow(name: name, figureText: share),
        ProseText(
          strings('legal.owners.${one['state']}', {
            'known': shareText(one['total']),
            'rest': shareText(one['unknown']),
          }),
          style: context.type.bodyMedium?.copyWith(color: context.shades.text3),
        ),
      ],
    );
  }
}
