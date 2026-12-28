/// What is said about a company, a brand or somebody else, what it rests on, and the list of evidence.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show showSheet;
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import 'facts.dart';
import 'figures.dart' show daysNamed;
import 'said.dart';

/// One thing that is said, what it says, and what that rests on. Two sources that disagree stand under
/// one another, and neither replaces the other.
class StatementTile extends StatelessWidget {
  const StatementTile({
    super.key,
    required this.title,
    required this.says,
    this.note,
    this.onEvidence,
    this.onTap,
    this.acts = const [],
  });

  final String title;
  final String? note;

  /// A fact as [FactValue] takes it, or several that disagree, each with `standing`, and where there are
  /// such `place`, `confidence` and `evidence`, which says that there is some. Null where nothing is said.
  final Object? says;

  /// Opens what one of them rests on. Offered only where there is some.
  final void Function(Map<String, dynamic> fact)? onEvidence;

  /// Opens the statement itself.
  final VoidCallback? onTap;

  /// What may be done about it.
  final List<PageAct> acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final each = says is List && listOf(says).isNotEmpty
        ? [for (final one in listOf(says)) mapOf(one)]
        : [
            mapOrNull(says) ?? const {'standing': 'unknown'},
          ];

    return RowTile(
      title: isolated(title),
      chips: [if (each.length > 1) const StandingChip('conflicting')],
      lines: [note],
      onTap: onTap,
      acts: acts,
      children: [
        for (final (index, fact) in each.indexed) ...[
          if (index > 0) const Divider(height: 16),
          FactValue(fact),
          if (countryName(strings, fact['place']) case final place?)
            Text(place, style: Theme.of(context).textTheme.bodySmall),
          if (mapOrNull(fact['confidence']) case final sure?) ConfidenceNote(sure),
          if (onEvidence case final open? when _hasEvidence(fact['evidence']))
            LinkLine(strings('strategy.parts.evidence.open'), () => open(fact)),
        ],
      ],
    );
  }

  static bool _hasEvidence(Object? said) => said == true || said is num && said > 0;
}

/// What something rests on, asked for when somebody opens it.
Future<void> showEvidence(
  BuildContext context, {

  /// Gives `{rows, withheld}`.
  required Future<Map<String, dynamic>> Function() load,

  /// What it is that rests on it.
  required String what,
}) => showSheet<void>(
  context,
  SingleChildScrollView(
    padding: const EdgeInsets.fromLTRB(16, 0, 16, 24),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ProseText(
          Strings.of(context)('strategy.parts.evidence.openOf', {'what': isolated(what)}),
          style: Theme.of(context).textTheme.titleLarge,
        ),
        AsyncSection<Map<String, dynamic>>(
          load: load,
          builder: (context, evidence) => EvidenceList(evidence),
        ),
      ],
    ),
  ),
);

/// What something rests on, for and against. What the reader may not see is named as missing and not
/// passed over, and words of somebody else's page are a quotation.
class EvidenceList extends StatelessWidget {
  const EvidenceList(this.evidence, {super.key, this.most = 5, this.actsOf});

  /// `{rows, withheld}`, as `EvidenceAnswer` of the server sends it.
  final Map<String, dynamic>? evidence;

  /// How many of each side are in view until somebody asks for the others.
  final int most;

  /// What may be done about one of them.
  final List<PageAct> Function(Map<String, dynamic> row)? actsOf;

  static const _roles = ['supports', 'contradicts', 'context'];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => strings('strategy.parts.evidence.$key');
    final rows = [for (final row in listOf(evidence?['rows'])) mapOf(row)];
    final isWithheld = evidence?['withheld'] == true;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (rows.isEmpty && !isWithheld) ProseText(t('none')),
        for (final role in _roles)
          if ([
                for (final row in rows)
                  if (_roleOf(row) == role) row,
              ]
              case final own when own.isNotEmpty)
            RowsCard(
              title: t('roles.$role'),
              most: most,
              rows: [for (final row in own) _Evidence(row, acts: actsOf?.call(row) ?? const [])],
            ),
        if (isWithheld) ProseText(t('withheld'), style: Theme.of(context).textTheme.bodySmall),
      ],
    );
  }

  static String _roleOf(Map<String, dynamic> row) =>
      _roles.contains(row['role']) ? '${row['role']}' : 'context';
}

/// Only an address of the web is one, whatever a page said its address is.
String? webAddress(Object? address) =>
    address is String && RegExp(r'^https?://', caseSensitive: false).hasMatch(address)
    ? address
    : null;

/// An address somebody can copy. It runs from left to right in either language.
class AddressLine extends StatelessWidget {
  const AddressLine(this.address, {super.key});

  final String address;

  @override
  Widget build(BuildContext context) => Directionality(
    textDirection: TextDirection.ltr,
    child: SelectableText(
      address,
      style: Theme.of(context).textTheme.bodySmall
          ?.copyWith(color: PremierColors.of(context).muted),
    ),
  );
}

/// One piece of evidence as a form offers it: what it says, or whose it is, and its day.
(String, String, String?) evidenceChoice(Strings strings, Map<String, dynamic> row) {
  final said =
      sentenceOf(strings, row['said']) ??
      row['quote'] as String? ??
      sentenceOf(strings, row['source']) ??
      strings('strategy.parts.evidence.kinds.${row['kind']}');
  final day = row['happened_to'] ?? row['published_on'] ?? row['observed_at'];

  return (
    '${row['id']}',
    said,
    day == null ? null : Formats(strings.locale.languageCode).date('$day'),
  );
}

class _Evidence extends StatelessWidget {
  const _Evidence(this.row, {required this.acts});

  final Map<String, dynamic> row;
  final List<PageAct> acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    String t(String key, [Map<String, Object?>? args]) =>
        strings('strategy.parts.evidence.$key', args);

    final address = webAddress(row['address']);
    final kind = t('kinds.${row['kind']}');
    final said = sentenceOf(strings, row['said']);
    final from =
        sentenceOf(strings, row['source']) ??
        (address == null ? null : Uri.tryParse(address)?.host);
    final days = row['happened_from'] == null
        ? null
        : daysNamed(strings, {
            'start': row['happened_from'],
            'end': row['happened_to'] ?? row['happened_from'],
          });

    return RowTile(
      title: isolated(said ?? from ?? kind),
      chips: [if (row['standing'] case final String standing) StandingChip(standing)],
      acts: acts,
      lines: [
        if (said != null || from != null) kind,
        if (said != null && from != null) isolated(from),
        if (row['page'] != null) t('page', {'n': row['page']}),
        countryName(strings, row['place']),
        if (days != null) t('about', {'days': days}),
        if (row['published_on'] case final String day) t('published', {'day': formats.date(day)}),
      ],
      children: [
        if (row['value'] case final Object value) _value(context, value, row['currency']),
        for (final part in listOf(row['parts']).map(mapOf))
          // One that is not known is named under the limitations, with the reason.
          if (part['value'] case final Object value)
            FigureRow(
              start: Text(isolated('${part['name']}')),
              end: _value(context, value, part['currency']),
            ),
        if (row['quote'] case final String quote) QuoteText(quote),
        Freshness(asOf: row['observed_at'] as String?, stale: row['stale']),
        SaidLines(row['limitations'], isQuiet: true),
        if (mapOrNull(row['confidence']) case final sure?) ConfidenceNote(sure),
        if (address != null) AddressLine(address),
      ],
    );
  }

  Widget _value(BuildContext context, Object value, Object? currency) {
    final style = Theme.of(context).textTheme.titleSmall;

    return Align(
      alignment: AlignmentDirectional.centerStart,
      widthFactor: 1,
      child: currency is String
          ? MoneyText(value, currency: currency, decimals: placesOf(value), style: style)
          : Text(
              valueText(Strings.of(context), value, row['unit']) ?? isolated('$value'),
              style: style,
            ),
    );
  }
}

/// What the center could not look into, or what the profile leaves open: `[{said: {text, text_ar}}]` or the
/// sentences themselves.
class GapsNote extends StatelessWidget {
  const GapsNote(this.gaps, {super.key});

  final Object? gaps;

  @override
  Widget build(BuildContext context) => sentencesOf(Strings.of(context), gaps).isEmpty
      ? const SizedBox.shrink()
      : SectionCard(title: Strings.of(context)('strategy.parts.gaps'), child: SaidLines(gaps));
}
