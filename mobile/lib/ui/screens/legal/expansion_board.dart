/// What each place of a study answers, in short and beside each other: how much is known of it, and whether the thing can be
/// done there. A hatched field is a question nobody has looked up there, and says nothing against the place.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;
import 'area_pieces.dart' show SmallWords;
import 'expansion_words.dart';

/// The subjects that come to a yes or a no for the study at one of [places] at least.
List<Json> decidedIn(Json comparison, List<Json> places) => [
  for (final subject in subjectsIn(comparison))
    if (places.any(
      (place) => isAnswered(cellOf(subject, place)) && answerFor(cellOf(subject, place)) != null,
    ))
      subject,
];

class PlacesBoard extends StatelessWidget {
  const PlacesBoard(this.comparison, {super.key, required this.places, required this.onOpen});

  final Json comparison;
  final List<Json> places;

  /// Opens a subject whole, with every place's answer and where it was read.
  final ValueChanged<Json> onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final decided = decidedIn(comparison, places);

    return LayoutBuilder(
      builder: (context, room) {
        // Beside each other while an answer of two words has room; otherwise each field says whose it is.
        final width = room.maxWidth / places.length;
        final isEven = width >= 92 * MediaQuery.textScalerOf(context).scale(1);
        final hasGap = decided.any(
          (subject) => places.any((place) => !isAnswered(cellOf(subject, place))),
        );

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                if (isEven)
                  besideEach(places.length, [
                    for (final place in places)
                      NameText(
                        wordsOf(strings, place, 'name') ?? '',
                        style: context.type.titleMedium,
                      ),
                  ], gap: Space.three),
                Text(strings('legal.expansion.board.known'), style: context.type.bodySmall),
                besideEach(isEven ? places.length : 2, [
                  for (final place in places) _Known(comparison, place: place, isNamed: !isEven),
                ], gap: Space.three),
              ],
            ),
            for (final subject in decided) _row(context, strings, subject, isEven: isEven),
            if (hasGap)
              ProseText(strings('legal.expansion.board.empty'), style: context.type.bodySmall),
          ],
        );
      },
    );
  }

  /// A subject with the answer of each place, and under them what the answers cannot be read beside each other without.
  Widget _row(BuildContext context, Strings strings, Json subject, {required bool isEven}) {
    final under = _under(strings, subject);

    return Semantics(
      button: true,
      label: [
        subjectName(strings, subject),
        for (final place in places)
          '${wordsOf(strings, place, 'name') ?? ''}: ${answerIn(strings, cellOf(subject, place))}',
        ...under,
      ].join(strings.isArabic ? '، ' : ', '),
      excludeSemantics: true,
      onTap: () => onOpen(subject),
      child: InkWell(
        onTap: () => onOpen(subject),
        borderRadius: BorderRadius.circular(Corner.small),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            Text(subjectName(strings, subject), style: context.type.bodySmall),
            besideEach(isEven ? places.length : 2, [
              for (final place in places)
                _Answer(
                  cellOf(subject, place),
                  of: isEven ? null : wordsOf(strings, place, 'name'),
                ),
            ]),
            if (under.isNotEmpty) SmallWords(under),
          ],
        ),
      ),
    );
  }

  /// That the answers of [subject] hold under different conditions, and of each place the condition its own holds under,
  /// that no expert has looked at it, and what it comes to for each form of company the rules speak of.
  List<String> _under(Strings strings, Json subject) => [
    if (places.length > 1) ?apartFrom(strings, subject),
    for (final place in places)
      if (cellOf(subject, place) case final cell when isAnswered(cell))
        ..._underOne(strings, isolated(wordsOf(strings, place, 'name') ?? ''), cell),
  ];

  List<String> _underOne(Strings strings, String name, Json cell) {
    final says = [
      ...nearOf(strings, cell),
      if (isFound(cell) && cell['needs_expert_verification'] == true)
        strings('legal.expansion.unchecked'),
    ];

    return [
      if (says.isNotEmpty) '$name: ${together(strings, [for (final one in says) amidLine(one)])}',
      for (final form in formsIn(cell))
        '${together(strings, [name, isolated(wordsOf(strings, form, 'name') ?? '')])}: ${comesTo(strings, form)}',
      if (contestedForms(strings, cell) case final words?) '$name: $words',
    ];
  }
}

/// [across] of them on a line, equally wide and equally high.
Widget besideEach(int across, List<Widget> these, {double gap = Space.one}) => Column(
  spacing: Space.one,
  children: [
    for (var from = 0; from < these.length; from += across)
      IntrinsicHeight(
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: gap,
          children: [
            for (var at = from; at < from + across; at++)
              Expanded(child: at < these.length ? these[at] : const SizedBox.shrink()),
          ],
        ),
      ),
  ],
);

/// The hue of what a place answers for the study, and none where that is neither a yes nor a no. An audit is owed or
/// not: nothing is refused by one.
HueStep? hueOfAnswer(BuildContext context, Json cell) {
  final isAudit = cell['dimension'] == 'audit_requirements';

  return switch (mapOf(cell['for_this_study'])['outcome']) {
    _ when !isAnswered(cell) => null,
    'not_permitted' => isAudit ? context.hues.amber : context.hues.coral,
    'capped' => context.hues.amber,
    'permitted' when !isAudit => context.hues.teal,
    _ => null,
  };
}

/// A place, and a mark for every subject: whole where something is on file, hatched where nothing is.
class _Known extends StatelessWidget {
  const _Known(this.comparison, {required this.place, required this.isNamed});

  final Json comparison;
  final Json place;

  /// Whether its name stands with it, where none stands over the column.
  final bool isNamed;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final known = [
      for (final subject in subjectsIn(comparison)) isAnswered(cellOf(subject, place)),
    ];
    final formats = formatsOf(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.one,
      children: [
        if (isNamed)
          NameText(wordsOf(strings, place, 'name') ?? '', style: context.type.titleMedium),
        SizedBox(
          height: 14,
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 1.5,
            children: [
              for (final one in known)
                Expanded(
                  child: one
                      ? DecoratedBox(decoration: bead(context, context.hues.sky.hue, corner: 1.5))
                      : Hatched(
                          radius: BorderRadius.circular(1.5),
                          step: 3,
                          color: context.shades.text3,
                        ),
                ),
            ],
          ),
        ),
        ProseText(
          strings('legal.expansion.board.of', {
            'n': isolated(formats.count(known.where((one) => one).length)),
            'all': isolated(formats.count(known.length)),
          }),
          style: context.type.bodySmall,
        ),
      ],
    );
  }
}

/// What one place answers, in a word on the hue of it. An audit is owed or not: nothing is refused by one.
class _Answer extends StatelessWidget {
  const _Answer(this.cell, {this.of});

  final Json cell;

  /// Whose it is, where no name stands over it.
  final String? of;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final isKnown = isAnswered(cell);
    final hue = hueOfAnswer(context, cell);
    final radius = BorderRadius.circular(Corner.small);

    return Container(
      constraints: const BoxConstraints(minHeight: 48),
      decoration: isKnown
          ? bead(context, hue?.hue ?? Ground.raised(context), corner: Corner.small)
          : null,
      child: Stack(
        children: [
          if (!isKnown)
            Positioned.fill(
              child: Hatched(radius: radius, step: 6, color: context.shades.text3),
            ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: Space.two, vertical: Space.one),
            child: Align(
              alignment: AlignmentDirectional.centerStart,
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (of case final name?)
                    Text(
                      isolated(name),
                      style: context.type.bodySmall?.copyWith(
                        color: hue?.on ?? context.shades.text,
                      ),
                    ),
                  if (isKnown)
                    Text(
                      answerIn(strings, cell),
                      style: context.type.labelLarge?.copyWith(
                        color: hue?.on ?? context.shades.text,
                      ),
                    ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}
