/// With whom the reviews of an office lie: each reviewer on a line with a bead for every review, in the order the server
/// gives them. What waits is a bright bead, the reader's own a lime one, and what was said has the hue of its verdict.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart' show isolated;
import '../academy/led_list.dart' show InFoot;
import '../parts/who.dart';
import 'quality_words.dart';
import 'review_parts.dart' show bareName;

/// What a bead can say, in the order the key names them.
enum _Told {
  waits('list.lens.waiting'),
  accepted('overview.accepted'),
  returned('overview.returned'),
  refused('overview.refused'),

  /// Another word than these three: which of two holds, what came of it, that it cannot be said.
  other('list.lens.given'),
  withdrawn('list.lens.withdrawn');

  const _Told(this.word);

  final String word;

  static _Told of(Json review) =>
      switch ((mapOf(review['state'])['code'], mapOf(review['verdict'])['code'])) {
        ('waiting', _) => waits,
        ('withdrawn', _) => withdrawn,
        (_, 'accepted' || 'this_one_holds' || 'came_true') => accepted,
        (_, 'returned' || 'both_stand' || 'partly') => returned,
        (_, 'refused' || 'the_other_holds' || 'did_not') => refused,
        _ => other,
      };

  Color hue(BuildContext context, {bool isOwn = false}) => switch (this) {
    waits => isOwn ? context.hues.lime.hue : context.shades.text,
    accepted => context.hues.teal.hue,
    returned => context.hues.amber.hue,
    refused => context.hues.coral.hue,
    other => context.hues.sky.hue,
    withdrawn => context.shades.text3,
  };
}

class WithWhom extends StatelessWidget {
  const WithWhom(this.reviews, {super.key, required this.reader, required this.onWho, this.grip});

  final List<Json> reviews;

  /// What the next piece takes out of the foot: the key keeps clear of it.
  final Cuts? grip;

  /// Whose own are told apart: `u1`. They stand first.
  final String reader;

  /// A press on a line asks for the reviews of that one alone.
  final ValueChanged<String> onWho;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final lines = <String, List<Json>>{};
    for (final one in reviews) {
      (lines['${mapOf(one['reviewer'])['id'] ?? ''}'] ??= []).add(one);
    }
    int waiting(List<Json> its) => its.where((one) => _Told.of(one) == _Told.waits).length;
    final order = lines.keys.toList()
      ..sort(
        (a, b) => a == reader || b == reader
            ? (a == reader ? -1 : 1)
            : waiting(lines[b]!).compareTo(waiting(lines[a]!)),
      );
    final told = {for (final one in reviews) _Told.of(one)};

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final id in order)
          _Line(
            lines[id]!,
            waiting: waiting(lines[id]!),
            isOwn: id == reader,
            onTap: id.isEmpty ? null : () => onWho(id),
          ),
        const SizedBox(height: Space.two),
        // What the beads say, for whoever sees them.
        InFoot(
          grip,
          child: ExcludeSemantics(
            child: Wrap(
              spacing: Space.four,
              runSpacing: Space.one,
              children: [
                for (final one in _Told.values)
                  if (told.contains(one))
                    Row(
                      mainAxisSize: MainAxisSize.min,
                      spacing: 6,
                      children: [
                        _Bead(one.hue(context)),
                        Text(qualitySay(strings, one.word), style: context.type.labelMedium),
                      ],
                    ),
              ],
            ),
          ),
        ),
      ],
    );
  }
}

class _Line extends StatelessWidget {
  const _Line(this.its, {required this.waiting, required this.isOwn, this.onTap});

  final List<Json> its;
  final int waiting;
  final bool isOwn;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final who = Somebody.from(its.first['reviewer']);
    final name = isOwn
        ? qualitySay(strings, 'list.me')
        : who != null && who.isAi
        ? who.told(strings)
        : bareName(strings, its.first['reviewer']);

    return Semantics(
      button: onTap != null,
      onTap: onTap,
      excludeSemantics: true,
      label: together(strings, [
        name,
        for (final one in _Told.values)
          if (its.where((review) => _Told.of(review) == one).length case final many when many > 0)
            '${qualitySay(strings, one.word)} $many',
      ]),
      child: RowTouch(
        onTap: onTap,
        padding: const EdgeInsets.symmetric(vertical: Space.two),
        child: Row(
          spacing: Space.three,
          children: [
            if (who != null) WhoFace(who, size: 40, hue: isOwn ? context.hues.lime : null),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 6,
                children: [
                  Row(
                    spacing: Space.two,
                    children: [
                      Expanded(child: Text(name, style: context.type.titleSmall)),
                      if (waiting > 0)
                        Text(
                          '${qualitySay(strings, 'list.lens.waiting')} ${isolated('$waiting')}',
                          style: context.type.bodySmall,
                        ),
                    ],
                  ),
                  Wrap(
                    spacing: 5,
                    runSpacing: 5,
                    children: [
                      for (final one in its) _Bead(_Told.of(one).hue(context, isOwn: isOwn)),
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

class _Bead extends StatelessWidget {
  const _Bead(this.hue);

  final Color hue;

  @override
  Widget build(BuildContext context) => SizedBox.square(
    dimension: 12,
    child: DecoratedBox(
      decoration: BoxDecoration(color: hue, shape: BoxShape.circle),
    ),
  );
}
