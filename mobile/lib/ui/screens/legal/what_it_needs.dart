/// What a page needs from outside before what it says can be relied on, folded until somebody asks.
///
/// That a page exists says nothing about the law of a place. The server keeps one list of what each
/// part of the center waits for, and the web and the documents read the same one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'compliance_pieces.dart' show StateChip;
import 'legal_modules.dart';

/// The parts that need nothing from outside. The web's list, which the server's register holds.
const needNothing = {
  LegalModule.overview,
  LegalModule.inbox,
  LegalModule.approvals,
  LegalModule.settings,
};

class WhatItNeeds extends StatelessWidget {
  const WhatItNeeds({super.key, required this.module, required this.auth, required this.filters});

  final LegalModule module;
  final AuthController auth;
  final FiltersController filters;

  Json? _partIn(Json? answer) =>
      rowsOf(answer?['data']).where((part) => part['key'] == module.name).firstOrNull;

  /// The answer in hand, unless something this page needs was missing in it. That may have come since:
  /// an entry was typed, a rule was approved.
  Json? get _kept {
    final kept = filters.legal.parts;
    final lacks = rowsOf(_partIn(kept)?['needs'])
        .any((need) => mapOf(need['standing'])['code'] == 'missing');

    return lacks ? null : kept;
  }

  @override
  Widget build(BuildContext context) => Card(
    clipBehavior: Clip.antiAlias,
    child: ExpansionTile(
      shape: const Border(),
      collapsedShape: const Border(),
      tilePadding: const EdgeInsets.symmetric(horizontal: 16),
      childrenPadding: const EdgeInsets.fromLTRB(16, 0, 16, 14),
      expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
      title: Text(
        Strings.of(context)('legal.needs.title'),
        style: Theme.of(context).textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w500),
      ),
      // Built when it is opened, and so asked for then: one answer for every page of the center.
      children: [
        AsyncSection<Json>(
          initial: _kept,
          load: () async => filters.legal.parts = await LegalRepository(auth.api).parts(),
          builder: (context, answer) => _Needs(_partIn(answer)),
        ),
      ],
    ),
  );
}

class _Needs extends StatelessWidget {
  const _Needs(this.part);

  final Json? part;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final need in rowsOf(part?['needs']))
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 4,
            children: [
              FigureRow(
                start: ProseText(
                  saidOf(strings, need['name']) ?? '',
                  style: theme.textTheme.titleSmall,
                ),
                end: NeedStanding(need),
              ),
              for (final line in needSentences(strings, need))
                ProseText(line, style: theme.textTheme.bodySmall),
            ],
          ),
      ],
    );
  }
}

/// Whether something the center needs from outside is here.
class NeedStanding extends StatelessWidget {
  const NeedStanding(this.need, {super.key});

  final Map<String, dynamic> need;

  @override
  Widget build(BuildContext context) => StateChip(
    saidOf(Strings.of(context), need['standing']) ?? '',
    switch (mapOf(need['standing'])['code']) {
      'there' => Signal.positive,
      // It asks somebody to act. What a person gives every time does not.
      'missing' => Signal.warning,
      _ => Signal.none,
    },
  );
}

/// Who can supply it, and what is so until they do.
List<String> needSentences(Strings strings, Map<String, dynamic> need) => [
  strings('legal.needs.who', {'who': saidOf(strings, need['who']) ?? ''}),
  if (mapOf(need['standing'])['code'] != 'there')
    strings('legal.needs.untilThen', {'what': saidOf(strings, need['until_then']) ?? ''}),
];
