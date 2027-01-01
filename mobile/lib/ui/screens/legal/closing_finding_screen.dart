/// What the checks made of a set of books and, of one that found something, the records behind it and who
/// has answered for it.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'closing_acts.dart';
import 'closing_found.dart';
import 'legal_links.dart';
import 'market_pieces.dart' show PlainPage;
import 'paper_pieces.dart';

/// What the records found come to, where they are all in one currency.
String? findingWorth(Strings strings, Json finding) {
  final amount = Decimal.tryParse(finding['amount']);
  if (amount == null || finding['currency'] == null) return null;
  final written = const MoneyFormat().format(
    amount,
    decimals: (finding['decimals'] as num?)?.toInt(),
  );

  return strings('legal.closing.checks.worth', {
    'amount': isolated('$written ${finding['currency']}'),
  });
}

String? findingAnswer(Strings strings, Formats formats, Json finding) {
  if (mapOrNull(finding['explanation']) case final given?) {
    return strings('legal.closing.checks.explainedBy', {
      'name': named(given['explained_by']),
      'date': isolated(formats.date('${given['explained_at'] ?? ''}')),
    });
  }

  final before = mapOrNull(finding['explained_before']);

  return before == null
      ? null
      : strings('legal.closing.checks.before', {'what': written('${before['explanation']}')});
}

/// What a check found in a company's own books, as the page behind it read it. Nobody answers for it
/// here: that is done where a period is closed.
class OwnFindingScreen extends StatelessWidget {
  const OwnFindingScreen(this.finding, {super.key});

  final Json finding;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final toDo = inLanguage(strings, finding['remediation'], finding['remediation_ar']);
    Widget doing(Cuts? grip) => Tile(
      grip: grip,
      block: (hues) => hues.sky,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.audit.check.toDo'))),
            ProseText(toDo!, style: context.type.bodyLarge),
          ],
        ),
      ),
    );

    return PlainPage(
      title: strings('legal.closing.checks.title'),
      hasSides: true,
      regions: (context) => [
        if (toDo == null)
          FoundLead(finding)
        else
          Gripping(
            above: (grip) => FoundLead(finding, grip: grip),
            below: doing,
          ),
        FoundRecords(finding, foot: HowChecked(finding)),
      ],
    );
  }
}

class ClosingFindingScreen extends StatelessWidget {
  const ClosingFindingScreen({
    super.key,
    required this.desk,
    required this.period,
    required this.check,
  });

  final Desk desk;
  final int period;

  /// The key of the check that found it.
  final String check;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return PlainPage(
      title: strings('legal.closing.checks.title'),
      hasSides: true,
      regions: (context) => [
        AsyncSection<Json>(
          load: () => desk.closing.period(period),
          panel: true,
          rows: 4,
          builder: (context, one) {
            final findings = rowsOf(mapOf(mapOf(one['readiness'])['reconciliation'])['findings']);
            final finding = findings
                .where((row) => row['key'] == check && row['status'] != 'clean')
                .firstOrNull;

            // It was put right in the books while somebody was reading about it.
            return finding == null
                ? Tile(
                    rank: Rank.lead,
                    child: Blank(title: strings('legal.closing.checks.clean'), sign: Signs.check),
                  )
                : _Finding(finding, desk: desk, one: one);
          },
        ),
      ],
    );
  }
}

class _Finding extends StatelessWidget {
  const _Finding(this.finding, {required this.desk, required this.one});

  final Json finding;
  final Desk desk;
  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final acts = ClosingActs(context, desk, one);
    final given = mapOrNull(finding['explanation']);
    final may = mapOf(one['may'])['work'] == true && finding['finding_digest'] != null;
    // The same check in the audit of these books, which keeps what was found before and what came of it.
    // A company's own books are checked there over the days a reader chooses.
    final audit = legalLink(
      context,
      one['company_id'] == null
          ? '/legal/audit?entity=${one['legal_entity_id']}'
          : '/legal/audit/checks/${finding['key']}?company=${one['company_id']}'
                '&year=${'${one['period_end']}'.split('-').first}',
      auth: desk.auth,
      filters: desk.filters,
    );
    String said(String key) => strings('legal.closing.checks.$key');

    final answer = findingAnswer(strings, formatsOf(context), finding);
    final toDo = inLanguage(strings, finding['remediation'], finding['remediation_ar']);
    final isOpen = given == null;

    // What was found holds the signature until it is put right in the books or answered for here.
    Widget answering(Cuts? grip) => Tile(
      rank: isOpen && may ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Headline(isOpen ? strings('legal.audit.check.toDo') : said('explained')),
            ),
            if (isOpen) ...[
              Text(said('holds'), style: FigureSize.head.words(context)),
              if (toDo != null) ProseText(toDo, style: context.type.bodyMedium),
              ProseText(said('explainBody'), style: context.type.bodySmall),
            ] else
              QuoteText('${given['explanation']}'),
            if (answer != null) ProseText(answer, style: context.type.bodySmall),
            if (may)
              ActRow([
                isOpen ? acts.explain(finding).leading : acts.explain(finding),
                if (!isOpen) acts.withdraw(finding),
              ], done: (_) => SectionedPage.refresh(context)),
          ],
        ),
      ),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Gripping(
          above: (grip) => FoundLead(finding, grip: grip),
          below: answering,
        ),
        FoundRecords(
          finding,
          foot: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              HowChecked(finding),
              if (audit != null) EntryRow(name: said('inTheAudit'), goesOn: true, onTap: audit),
            ],
          ),
        ),
      ],
    );
  }
}

/// The checks that found nothing: how many records each of them read, on one scale. Pressed, a check says how it is made.
class ClosingCleanChecksScreen extends StatelessWidget {
  const ClosingCleanChecksScreen({super.key, required this.checks});

  final List<Json> checks;

  static int _read(Json check) => (check['examined'] as num?)?.toInt() ?? 0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final most = checks.map(_read).fold(0, math.max);

    return PlainPage(
      title: strings('legal.closing.checks.title'),
      regions: (context) => [
        Tile(
          title: strings('legal.closing.checks.clean'),
          rank: Rank.lead,
          child: InHue(
            (hues) => hues.teal,
            child: Builder(
              builder: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.three,
                children: [
                  CountInWords(strings.plural('legal.closing.checks.counted', checks.length)),
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      for (final check in checks)
                        FoldRow(
                          name: inLanguage(strings, check['label'], check['label_ar']) ?? '',
                          about: strings.plural('legal.closing.checks.examined', _read(check)),
                          beneath: most == 0
                              ? null
                              : ExcludeSemantics(
                                  child: Bullet(
                                    value: _read(check).toDouble(),
                                    of: most.toDouble(),
                                    high: Space.two,
                                  ),
                                ),
                          within: (context) => ProseText(
                            inLanguage(strings, check['method'], check['method_ar']) ?? '',
                            style: context.type.bodyMedium,
                          ),
                        ),
                    ],
                  ),
                ],
              ),
            ),
          ),
        ),
      ],
    );
  }
}
