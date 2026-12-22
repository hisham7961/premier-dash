/// What a page needs from outside before what it says can be relied on, folded until somebody asks.
///
/// That a page exists says nothing about the law of a place. The server keeps one list of what each
/// part of the center waits for, and the web and the documents read the same one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'compliance_pieces.dart' show StateChip;
import 'legal_modules.dart';

/// The parts that need nothing from outside. The web's list, which the server's register holds.
const needNothing = {LegalModule.overview, LegalModule.inbox, LegalModule.approvals};

class WhatItNeeds extends StatelessWidget {
  const WhatItNeeds({super.key, required this.module, required this.auth, required this.filters});

  final LegalModule module;
  final AuthController auth;
  final FiltersController filters;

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
        style: Theme.of(context).textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w600),
      ),
      // Built when it is opened, and so asked for then: one answer for every page of the center.
      children: [
        AsyncSection<Map<String, dynamic>>(
          initial: filters.legal.parts,
          load: () async => filters.legal.parts = await LegalRepository(auth.api).parts(),
          builder: (context, answer) => _Needs(
            rowsOf(answer['data']).where((part) => part['key'] == module.name).firstOrNull,
          ),
        ),
      ],
    ),
  );
}

class _Needs extends StatelessWidget {
  const _Needs(this.part);

  final Map<String, dynamic>? part;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        for (final need in rowsOf(part?['needs']))
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 4,
            children: [
              FigureRow(
                start: ProseText(_said(strings, need['name']), style: theme.textTheme.titleSmall),
                end: StateChip(_said(strings, need['standing']), switch (mapOf(
                  need['standing'],
                )['code']) {
                  'there' => Signal.positive,
                  // It asks somebody to act. What a person gives every time does not.
                  'missing' => Signal.warning,
                  _ => Signal.none,
                }),
              ),
              for (final line in [
                strings('legal.needs.who', {'who': _said(strings, need['who'])}),
                if (mapOf(need['standing'])['code'] != 'there')
                  strings('legal.needs.untilThen', {'what': _said(strings, need['until_then'])}),
              ])
                ProseText(line, style: theme.textTheme.bodySmall),
            ],
          ),
      ],
    );
  }

  String _said(Strings strings, Object? words) {
    final pair = mapOf(words);

    return inLanguage(strings, pair['en'], pair['ar']) ?? '';
  }
}
