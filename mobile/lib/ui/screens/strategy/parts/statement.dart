/// A statement about the company or somebody else with what it rests on, and the list of evidence.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import 'said.dart';

/// One value with its standing: from the company's own records, seen in public, concluded, not known.
/// Two of them that disagree are drawn beside one another, and neither replaces the other.
class StatementTile extends StatelessWidget {
  const StatementTile({
    super.key,
    required this.title,
    required this.standing,
    this.value,
    this.on,
    this.confidence,
    this.onEvidence,
  });

  final String title;
  final String standing;

  /// In words. Null where it is not known, which the standing says.
  final String? value;

  /// The day it was stated or seen.
  final String? on;
  final Map<String, dynamic>? confidence;

  /// Opens what it rests on. Null where nothing is kept, or the reader may not see it.
  final VoidCallback? onEvidence;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RowTile(
      title: title,
      chips: [StandingChip(standing)],
      lines: [?value],
      action: onEvidence == null ? null : (strings('strategy.parts.evidence.open'), onEvidence!),
      children: [
        if (on != null) Freshness(asOf: on),
        if (confidence case final sure?) ConfidenceNote(sure),
      ],
    );
  }
}

/// What something rests on, for and against. What the reader may not see is named as missing and not
/// passed over, and a picture, a price and a text of somebody else's page keep their place and their day.
class EvidenceList extends StatelessWidget {
  const EvidenceList({super.key, required this.rows, this.isWithheld = false, this.onOpen});

  /// As the server reads them: kind, source, standing, said, value, unit, currency, place, published_on,
  /// observed_at, limitations, role and stale.
  final List<Map<String, dynamic>> rows;

  /// Some of it is not open to this reader.
  final bool isWithheld;

  /// Opens the source of a row that has an address. Null where it cannot be opened from here.
  final void Function(Map<String, dynamic> row)? onOpen;

  static const _roles = ['supports', 'contradicts', 'context'];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => strings('strategy.parts.evidence.$key');
    final small = Theme.of(context).textTheme.bodySmall;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        if (rows.isEmpty && !isWithheld) ProseText(t('none')),
        for (final role in _roles)
          if ([for (final row in rows) if (_roleOf(row) == role) row] case final own
              when own.isNotEmpty)
            RowsCard(
              title: t('roles.$role'),
              most: 5,
              rows: [for (final row in own) _row(strings, row)],
            ),
        if (isWithheld) ProseText(t('withheld'), style: small),
      ],
    );
  }

  static String _roleOf(Map<String, dynamic> row) =>
      _roles.contains(row['role']) ? '${row['role']}' : 'context';

  Widget _row(Strings strings, Map<String, dynamic> row) {
    final formats = Formats(strings.locale.languageCode);
    final open = onOpen;
    final value = [
      if (row['value'] != null) isolated('${row['value']}'),
      if (row['currency'] ?? row['unit'] case final Object of) isolated('$of'),
    ].join(' ');
    final said = switch (row['said']) {
      final Map<dynamic, dynamic> words => sentenceOf(strings, words),
      final String words => isolated(words),
      _ => null,
    };

    return RowTile(
      title: said ?? isolated('${row['source'] ?? ''}'),
      chips: [
        if (row['standing'] case final String standing) StandingChip(standing),
      ],
      lines: [
        if (value.isNotEmpty) value,
        if (said != null && row['source'] != null) isolated('${row['source']}'),
        ?countryName(strings, row['place']),
        if (row['published_on'] case final String day)
          strings('strategy.parts.evidence.published', {'day': formats.date(day)}),
        ...sentencesOf(strings, row['limitations']),
      ],
      onTap: open == null ? null : () => open(row),
      children: [
        Freshness(asOf: row['observed_at'] as String?, isStale: row['stale'] == true),
      ],
    );
  }
}

/// What the center could not look into, or what the profile leaves open: `[{said: {text, text_ar}}]` or the
/// sentences themselves.
class GapsNote extends StatelessWidget {
  const GapsNote(this.gaps, {super.key});

  final Object? gaps;

  @override
  Widget build(BuildContext context) {
    final said = [
      for (final gap in listOf(gaps))
        if (gap is Map) gap['said'] ?? gap,
    ];
    if (said.isEmpty) return const SizedBox.shrink();

    return SectionCard(
      title: Strings.of(context)('strategy.parts.gaps'),
      child: SaidLines(said),
    );
  }
}
