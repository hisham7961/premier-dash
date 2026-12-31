/// The places the studies ask about, drawn: which of them can be compared at all, and which nobody has reviewed. Whole is
/// reviewed, hatched is not.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'expansion_words.dart';

/// A place, and the studies that ask about it.
typedef AskedPlace = ({int id, Json place, List<Json> studies});

/// The places of [studies], the one most of them ask about first.
List<AskedPlace> placesAskedIn(List<Json> studies) {
  final asked = <int, AskedPlace>{};
  for (final study in studies) {
    for (final place in rowsOf(study['places'])) {
      final id = idOf(place['id']);
      (asked[id] ??= (id: id, place: place, studies: [])).studies.add(study);
    }
  }
  final all = asked.values.toList();
  // A sort of this language keeps no order among equals, so where each stood goes into it.
  final stood = {for (final (at, one) in all.indexed) one.id: at};

  return all..sort(
    (a, b) => switch (b.studies.length - a.studies.length) {
      0 => stood[a.id]! - stood[b.id]!,
      final more => more,
    },
  );
}

bool isReviewed(Json place) => place['is_covered'] == true;

/// A line for each place and on it a block for each study that asks about it, the most asked about over the whole of its line.
/// A line narrows the studies beneath, and the others step back.
class PlacesAsked extends StatelessWidget {
  const PlacesAsked(this.places, {super.key, required this.chosen, required this.onChoose});

  final List<AskedPlace> places;

  final int? chosen;

  /// Null where there is but one place and nothing to choose.
  final ValueChanged<int?>? onChoose;

  VoidCallback? _choosing(int id) => switch (onChoose) {
    final choose? => () {
      Feel.choose();
      choose(id == chosen ? null : id);
    },
    null => null,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final isLarge = MediaQuery.textScalerOf(context).scale(1) > 1.3;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final one in places)
          Semantics(
            button: onChoose != null,
            selected: one.id == chosen,
            label:
                '${wordsOf(strings, one.place, 'name') ?? ''}: '
                '${strings.plural('legal.expansion.askedBy', one.studies.length)}'
                '${strings.isArabic ? '، ' : ', '}'
                '${strings(isReviewed(one.place) ? 'legal.expansion.onFile' : 'legal.expansion.wants')}',
            excludeSemantics: true,
            onTap: _choosing(one.id),
            child: InkWell(
              onTap: _choosing(one.id),
              borderRadius: BorderRadius.circular(Corner.small),
              child: Container(
                constraints: const BoxConstraints(minHeight: 48),
                padding: const EdgeInsets.symmetric(vertical: Space.one),
                alignment: Alignment.center,
                child: Flex(
                  direction: isLarge ? Axis.vertical : Axis.horizontal,
                  mainAxisSize: isLarge ? MainAxisSize.min : MainAxisSize.max,
                  spacing: isLarge ? Space.one : Space.three,
                  children: [
                    if (isLarge)
                      SizedBox(width: double.infinity, child: _name(context, one))
                    else
                      Expanded(flex: 2, child: _name(context, one)),
                    if (isLarge)
                      _blocks(context, one)
                    else
                      Expanded(flex: 3, child: _blocks(context, one)),
                  ],
                ),
              ),
            ),
          ),
      ],
    );
  }

  /// How many studies ask about it stands under its name, for the blocks beside it are those studies.
  Widget _name(BuildContext context, AskedPlace one) {
    final strings = Strings.of(context);
    final isFaint = chosen != null && chosen != one.id;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        NameText(
          wordsOf(strings, one.place, 'name') ?? '',
          style: context.type.titleSmall?.copyWith(color: isFaint ? context.shades.text3 : null),
        ),
        Text(
          strings.plural('legal.expansion.askedBy', one.studies.length),
          style: context.type.bodySmall?.copyWith(
            color: isFaint ? context.shades.text3 : context.shades.text2,
          ),
        ),
      ],
    );
  }

  Widget _blocks(BuildContext context, AskedPlace one) => SizedBox(
    height: 32,
    child: Row(
      spacing: 3,
      children: [
        for (var at = 0; at < places.first.studies.length; at++)
          Expanded(
            child: at < one.studies.length
                ? PlaceBlock(
                    isReviewed: isReviewed(one.place),
                    isFaint: chosen != null && chosen != one.id,
                  )
                : const SizedBox.shrink(),
          ),
      ],
    ),
  );
}

/// One place in one study: whole in the hue of places where its rules were reviewed, hatched where they were not.
class PlaceBlock extends StatelessWidget {
  const PlaceBlock({
    super.key,
    required this.isReviewed,
    this.isFaint = false,
    this.corner = Corner.small,
  });

  final bool isReviewed;
  final bool isFaint;
  final double corner;

  @override
  Widget build(BuildContext context) => SizedBox.expand(
    child: isReviewed
        ? DecoratedBox(
            decoration: bead(
              context,
              isFaint ? context.hues.sky.deep : context.hues.sky.hue,
              corner: corner,
            ),
          )
        : Hatched(
            radius: BorderRadius.circular(corner),
            step: corner < Corner.small ? 4 : 6,
            color: isFaint ? context.shades.edge : context.shades.text2,
          ),
  );
}

/// The places of one study on a line, each by its name and the mark it has in the drawing over the list.
class PlacesOf extends StatelessWidget {
  const PlacesOf(this.study, {super.key});

  final Json study;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final places = rowsOf(study['places']);
    final without = places.where((place) => !isReviewed(place)).length;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        Semantics(
          label: namesOf(strings, [for (final place in places) wordsOf(strings, place, 'name')]),
          excludeSemantics: true,
          child: Wrap(
            spacing: Space.four,
            runSpacing: Space.one,
            children: [
              for (final place in places)
                Row(
                  mainAxisSize: MainAxisSize.min,
                  spacing: Space.two,
                  children: [
                    SizedBox.square(
                      dimension: 14,
                      child: PlaceBlock(isReviewed: isReviewed(place), corner: Corner.mark),
                    ),
                    Flexible(
                      child: NameText(
                        wordsOf(strings, place, 'name') ?? '',
                        style: context.type.bodyMedium,
                      ),
                    ),
                  ],
                ),
            ],
          ),
        ),
        if (without == places.length)
          ProseText(strings('legal.expansion.noneCovered'), style: context.type.bodySmall)
        else if (without > 0)
          ProseText(
            strings.plural('legal.expansion.placesWithout', without),
            style: context.type.bodySmall,
          ),
      ],
    );
  }
}
