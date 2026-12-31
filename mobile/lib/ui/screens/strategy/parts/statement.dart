/// What is said about a company, a brand or somebody else, what it rests on, and the list of evidence.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import 'facts.dart';
import 'figures.dart' show daysNamed;
import 'lights.dart';
import 'said.dart';
import 'words.dart' show PartsBelow, beside;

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
}) => openSheet<void>(
  context,
  title: Strings.of(context)('strategy.parts.evidence.openOf', {'what': isolated(what)}),
  builder: (context) => AsyncSection<Map<String, dynamic>>(
    rows: 3,
    load: load,
    builder: (context, evidence) => EvidenceList(evidence),
  ),
);

/// What something rests on, for and against, a row for each: how it is known as a light and in a word, what it says, and
/// its figure. Where all of a side are known in the same way that is said once over them, and no row repeats it. What it
/// is, from when and what limits it opens under the row. What the reader may not see is named as missing and not passed
/// over, and words of somebody else's page are a quotation.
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
            RowPanel(
              title: t('roles.$role'),
              about: switch (_agreed(own)) {
                final standing? => strings('strategy.parts.standing.$standing'),
                null => null,
              },
              children: [
                ShortList([
                  for (final row in own)
                    _Evidence(
                      row,
                      acts: actsOf?.call(row) ?? const [],
                      isAlone: rows.length == 1,
                      isAgreed: _agreed(own) != null,
                    ),
                ], first: most),
              ],
            ),
        if (isWithheld) NewsMark(t('withheld'), sign: Signs.lock, size: TypeStep.one),
      ],
    );
  }

  /// How all of several are known, where that is the same.
  static Object? _agreed(List<Map<String, dynamic>> own) {
    final ways = {for (final row in own) row['standing']};

    return own.length > 1 && ways.length == 1 && ways.single is String ? ways.single : null;
  }

  static String _roleOf(Map<String, dynamic> row) =>
      _roles.contains(row['role']) ? '${row['role']}' : 'context';
}

/// Only an address of the web is one, whatever a page said its address is.
String? webAddress(Object? address) =>
    address is String && RegExp(r'^https?://', caseSensitive: false).hasMatch(address)
    ? address
    : null;

/// An address somebody can copy. It runs from left to right in either language and stands at the edge the reader begins at.
class AddressLine extends StatelessWidget {
  const AddressLine(this.address, {super.key});

  final String address;

  @override
  Widget build(BuildContext context) => SelectableText(
    address,
    textDirection: TextDirection.ltr,
    textAlign: Directionality.of(context) == TextDirection.rtl ? TextAlign.right : TextAlign.left,
    style: context.type.bodySmall?.copyWith(color: context.shades.text2),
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

/// Words of somebody else between the marks of the script they are written in.
String _quoted(String words) =>
    isolated(directionOf(words) == TextDirection.rtl ? '«$words»' : '“$words”');

class _Evidence extends StatelessWidget {
  const _Evidence(this.row, {required this.acts, required this.isAlone, required this.isAgreed});

  final Map<String, dynamic> row;
  final List<PageAct> acts;

  /// Where nothing else stands beside it, it is open from the start.
  final bool isAlone;

  /// How it is known stands over all of them already.
  final bool isAgreed;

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

    // What was written there says more than whose it is, as long as it is one line or two.
    final quote = switch (row['quote']) {
      final String words when words.trim().isNotEmpty => words,
      _ => null,
    };
    final isQuoted = said == null && quote != null && quote.length <= 80;
    final standing = row['standing'] is String ? '${row['standing']}' : null;
    final isOld = row['stale'] != null && row['stale'] != false;
    final asOf = Freshness(asOf: row['observed_at'] as String?, stale: row['stale']);

    return FoldRow(
      isOpen: isAlone,
      name: isQuoted ? _quoted(quote) : isolated(said ?? from ?? kind),
      lead: isAgreed ? null : PointLight(hueOfGround(standing, context.hues)),
      about: beside(strings, [
        if (standing != null && !isAgreed) strings('strategy.parts.standing.$standing'),
        if ((said != null || isQuoted) && from != null) isolated(from),
      ]),
      figure: switch (row['value']) {
        final Object value => _value(context, value, row['currency']),
        _ => null,
      },
      beneath: isOld || quote != null && !isQuoted
          ? Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.one,
              children: [if (quote != null && !isQuoted) QuoteText(quote), if (isOld) asOf],
            )
          : null,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          quietly(context, [
            if (said != null || from != null || isQuoted) kind,
            if (row['page'] != null) t('page', {'n': row['page']}),
            countryName(strings, row['place']),
            if (days != null) t('about', {'days': days}),
            if (row['published_on'] case final String day)
              t('published', {'day': formats.date(day)}),
          ]),
          for (final part in listOf(row['parts']).map(mapOf))
            // One that is not known is named under the limitations, with the reason.
            if (part['value'] case final Object value)
              FigureRow(
                start: Text(isolated('${part['name']}')),
                end: _value(context, value, part['currency']),
              ),
          if (!isOld) asOf,
          SaidLines(row['limitations'], isQuiet: true),
          if (mapOrNull(row['confidence']) case final sure?) ConfidenceNote(sure),
          if (address != null) AddressLine(address),
          if (acts.isNotEmpty) ActBar(others: acts, firm: false),
        ],
      ),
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
/// sentences themselves. One line says how much that is, a ring for each, and opens on the sentences.
class GapsNote extends StatelessWidget {
  const GapsNote(this.gaps, {super.key, this.note, this.way});

  final Object? gaps;

  /// What follows from them for this page, over them.
  final String? note;

  /// Where they are written.
  final Widget? way;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final open = sentencesOf(strings, gaps);
    if (open.isEmpty) return const SizedBox.shrink();

    return Tile(
      padding: const EdgeInsets.symmetric(horizontal: Space.four, vertical: Space.one),
      child: FoldRow(
        name: strings('strategy.parts.gaps'),
        figureText: Formats(strings.locale.languageCode).count(open.length),
        beneath: lightsOf([for (final _ in open) null]),
        // What this page rests on is said before anybody relies on it.
        isOpen: open.length == 1 || note != null,
        within: (_) => PartsBelow(spacing: Space.two, [
          if (note case final words?) ProseText(words),
          SaidLines(open),
          ?way,
        ]),
      ),
    );
  }
}
