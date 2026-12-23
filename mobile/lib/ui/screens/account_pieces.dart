/// What the pages about one connected Odoo account share: who may open them, which of several accounts
/// a page speaks of, and how that account is doing.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/odoo_admin.dart';
import '../../models/papers.dart';
import '../../models/records.dart' show SessionUser;
import '../../theme/app_theme.dart';
import '../widgets/choice_menu.dart';
import '../widgets/primitives.dart';
import 'legal/act_sheet.dart';
import 'legal/compliance_pieces.dart' show Folded;

/// Both keys of each page, in the order the routes nest them.
bool mayManageAccounts(SessionUser? user) =>
    user != null && user.can('admin.view') && user.can('admin.manage_odoo');

bool mayWatchAccounts(SessionUser? user) =>
    user != null && user.can('admin.view') && user.can('admin.view_sync_health');

/// What the server wrote in both languages, as `{en, ar}`.
String saidBoth(Strings strings, Object? words) =>
    inLanguage(strings, mapOf(words)['en'], mapOf(words)['ar']) ?? '';

/// Which of several accounts the page is about.
class AccountChoice extends StatelessWidget {
  const AccountChoice({
    super.key,
    required this.accounts,
    required this.chosen,
    required this.onChosen,
  });

  /// As the server offers them to this reader: `{id, name, is_active}`.
  final List<Json> accounts;
  final int chosen;
  final ValueChanged<int> onChosen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ChoiceMenu<int>(
      label: strings('odoo.which'),
      value: chosen,
      choices: [
        for (final account in accounts)
          (
            idOf(account['id']),
            account['is_active'] == true
                ? named(account['name'])
                : strings('odoo.switchedOff', {'name': named(account['name'])}),
          ),
      ],
      onChanged: (id) {
        if (id != null && id != chosen) onChosen(id);
      },
    );
  }
}

/// How an account is doing, in one word.
class AccountHealthChip extends StatelessWidget {
  const AccountHealthChip(this.state, {super.key});

  /// The server's own word, or null where nobody has looked yet.
  final String? state;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);

    return StatusChip(
      // A state this build has no word for reads as the state, not as a key.
      strings.or('odoo.states.${state ?? 'unknown'}', state ?? ''),
      tone: switch (state) {
        'healthy' => colors.positive,
        'degraded' => colors.warning,
        'failing' => colors.negative,
        _ => colors.muted,
      },
    );
  }
}

/// What an account last met with, what to do about it, and until when it is left alone after failures.
///
/// Every reading writes this, so it is about the account as it is now and not as it was when somebody
/// last tested it.
class AccountHealthNote extends StatelessWidget {
  const AccountHealthNote(this.health, {super.key, this.evidence = false});

  final OdooAccountHealth health;

  /// What was answered is evidence for whoever administers the account, and for nobody else.
  final bool evidence;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final formats = formatsOf(context);
    final muted = text.bodySmall?.copyWith(color: PremierColors.of(context).muted);
    final what = saidBoth(strings, health.title);
    final at = health.checkedAt;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        if (what.isNotEmpty) ProseText(what, style: text.titleSmall),
        if (saidBoth(strings, health.fix) case final words when words.isNotEmpty)
          ProseText(words, style: text.bodySmall),
        if (health.isPaused)
          ProseText(switch (health.retryAt) {
            null => strings('odoo.pausedTrying'),
            final then => strings('odoo.pausedUntil', {'when': isolated(formats.dateTime(then))}),
          }, style: text.bodySmall),
        ProseText(
          formats.facts([
            at == null
                ? strings('odoo.healthUnchecked')
                : strings('odoo.lastAsked', {'when': isolated(formats.dateTime(at))}),
            if (health.consecutiveFailures > 0)
              strings.plural('odoo.inARow', health.consecutiveFailures),
          ]),
          style: muted,
        ),
        // Through the server's redaction, which is what makes it printable at all.
        if (health.lastError case final words? when evidence && words.isNotEmpty)
          Text('${strings('odoo.diagnosis.said')}: ${isolated(words)}', style: muted),
      ],
    );
  }
}

/// What the Odoo of an account does not record, and what is read there under another name.
///
/// The server decides it: by what the account's own Odoo described of itself, and until then by the
/// release as it is published. It is said before the account goes live, so that nobody learns from a
/// figure that is missing what their release never had.
class ReleaseDifferences extends StatelessWidget {
  const ReleaseDifferences(this.release, {super.key});

  /// `meta.release` of the account's models.
  final Json release;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final muted = text.bodySmall?.copyWith(color: PremierColors.of(context).muted);
    final unknown = listOf(release['unknown']).whereType<Map>().toList();
    final otherwise = listOf(release['otherwise']).whereType<Map>().toList();

    Widget row(Map one, {List<String> names = const []}) => Padding(
      padding: const EdgeInsets.only(top: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 2,
        children: [
          ProseText(
            saidBoth(strings, one['what']),
            style: text.bodyMedium?.copyWith(fontWeight: FontWeight.w600),
          ),
          if (names.isNotEmpty) FactsLine(names, style: muted),
          if (saidBoth(strings, one['says']) case final words when words.isNotEmpty)
            ProseText(words, style: muted),
        ],
      ),
    );

    return SectionCard(
      title: strings('odoo.release.title'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          ProseText(saidBoth(strings, release['says']), style: muted),
          if (unknown.isNotEmpty) ...[
            const SizedBox(height: 14),
            Text(strings('odoo.release.unknown'), style: text.titleSmall),
            for (final one in unknown) row(one),
          ],
          if (otherwise.isNotEmpty)
            Folded(
              title: strings.plural('odoo.release.otherwise', otherwise.length),
              children: [
                for (final one in otherwise)
                  row(one, names: [for (final name in listOf(one['names'])) '$name']),
              ],
            ),
        ],
      ),
    );
  }
}
