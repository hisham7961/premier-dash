/// What a provider asks before it can be read: the way through its own pages step by step, the rights that are given there,
/// and the one that never is.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import 'connect_parts.dart';

/// Short of this a text is read at a glance and stays as it came.
const _long = 240;

/// A stop, room after it, and then a beginning: a capital, an Arabic letter, a digit or what opens a quotation.
final _afterAStop = RegExp(
  r'(?<=[.!?\u061F\u2026])\s+(?=[\p{Lu}\p{Lo}\d"\u201C\u00AB(])',
  unicode: true,
);

/// "Co.", "Ltd." and "No." end with a stop and end no sentence.
final _shortened = RegExp(r'(?:^|\s)\p{Lu}\p{Ll}{1,2}\.$', unicode: true);

/// A long text as its sentences, each whole.
List<String> stepsIn(String text) {
  final whole = text.trim();
  if (whole.length <= _long) return [if (whole.isNotEmpty) whole];
  final steps = <String>[];
  for (final piece in whole.split(_afterAStop)) {
    if (steps.isNotEmpty && _shortened.hasMatch(steps.last)) {
      steps.last += ' $piece';
    } else {
      steps.add(piece);
    }
  }

  return steps;
}

class WhatItAsks extends StatelessWidget {
  const WhatItAsks(this.connector, {super.key, this.withNeeds = false});

  final Json connector;

  /// Beside the form that asks for them what will be asked for is not said again.
  final bool withNeeds;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key) => centerSay(strings, 'provider.$key');
    final connect = mapOf(connector['connect']);
    final reads = listOf(connect['reads']);
    final steps = stepsIn(wordOf(strings, connect, 'how') ?? '');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.five,
      children: [
        if (steps.isNotEmpty)
          _Named(
            t('how'),
            steps.length == 1
                ? ProseText(inParts(context, steps.single))
                : Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      for (final (at, step) in steps.indexed)
                        _Step(at + 1, step, isLast: at == steps.length - 1),
                    ],
                  ),
          ),
        if (reads.isNotEmpty)
          _Named(
            t('tick'),
            Wrap(
              spacing: Space.two,
              runSpacing: Space.two,
              children: [
                for (final one in reads)
                  DecoratedBox(
                    decoration: bead(context, Ground.raised(context)),
                    child: Padding(
                      padding: const EdgeInsets.symmetric(
                        horizontal: Space.three,
                        vertical: Space.one + 2,
                      ),
                      child: Text(
                        inParts(context, '$one'),
                        textDirection: TextDirection.ltr,
                        style: context.type.bodySmall?.copyWith(color: context.shades.text),
                      ),
                    ),
                  ),
              ],
            ),
          ),
        _Named(t('never'), ProseText(wordOf(strings, connect, 'wide') ?? t('neverAll'))),
        if (withNeeds)
          if ([...rowsOf(connect['settings']), ...rowsOf(connect['secrets'])] case final needs
              when needs.isNotEmpty)
            _Named(
              t('needs'),
              ProseText(formats.list([for (final one in needs) namedOf(strings, one)])),
            ),
      ],
    );
  }
}

class _Named extends StatelessWidget {
  const _Named(this.name, this.child);

  final String name;
  final Widget child;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      Text(name, style: context.type.labelLarge),
      child,
    ],
  );
}

/// One step: its number in a ring, on the line that leads to the next.
class _Step extends StatelessWidget {
  const _Step(this.at, this.words, {required this.isLast});

  final int at;
  final String words;
  final bool isLast;

  @override
  Widget build(BuildContext context) => IntrinsicHeight(
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        Column(
          children: [
            Container(
              width: Space.five,
              height: Space.five,
              alignment: Alignment.center,
              decoration: bead(context, null),
              child: Text(
                '$at',
                textScaler: TextScaler.noScaling,
                style: context.type.labelSmall?.copyWith(color: context.shades.text),
              ),
            ),
            if (!isLast)
              Expanded(
                child: SizedBox(width: 1, child: ColoredBox(color: context.shades.text3)),
              ),
          ],
        ),
        Expanded(
          child: Padding(
            padding: EdgeInsets.only(bottom: isLast ? 0 : Space.four),
            child: ProseText(inParts(context, words)),
          ),
        ),
      ],
    ),
  );
}
