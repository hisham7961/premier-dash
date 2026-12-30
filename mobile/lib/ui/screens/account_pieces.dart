/// What the pages about one connected Odoo account share: who may open them, which of several accounts
/// a page speaks of, and how that account is doing.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/odoo_admin.dart';
import '../../models/papers.dart';
import '../../models/records.dart' show SessionUser;
import '../kit/kit.dart';
import '../widgets/choice_menu.dart';
import '../widgets/metrics.dart' show Notice;
import '../widgets/primitives.dart';
import 'legal/act_sheet.dart';
import 'legal/compliance_pieces.dart' show Folded;

/// Both keys of each page, in the order the routes nest them.
bool mayManageAccounts(SessionUser? user) => user != null && user.opens('admin.odoo');

bool mayWatchAccounts(SessionUser? user) => user != null && user.opens('admin.sync');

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

    final names = {
      for (final account in accounts)
        idOf(account['id']): account['is_active'] == true
            ? named(account['name'])
            : strings('odoo.switchedOff', {'name': named(account['name'])}),
    };

    return NamedPick(
      label: strings('odoo.which'),
      value: names[chosen] ?? '',
      onTap: () async {
        final id = await showChoiceSheet<int>(
          context,
          title: strings('odoo.which'),
          value: chosen,
          choices: [for (final MapEntry(:key, :value) in names.entries) (key, value, null)],
        );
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

    return NewsMark(
      // A state this build has no word for reads as the state, not as a key.
      strings.or('odoo.states.${state ?? 'unknown'}', state ?? ''),
      news: switch (state) {
        'healthy' => News.good,
        'degraded' => News.watch,
        'failing' => News.critical,
        _ => News.calm,
      },
      isQuiet: state == 'healthy',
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

/// How an account talks to its Odoo, which version that is, and what each protocol said when the server
/// was asked.
///
/// What it speaks, what its server says and what somebody entered are drawn apart, because the state
/// worth seeing is the three of them disagreeing. Choosing is done on the web: it decides how this
/// installation talks to somebody else's books, and costs the password again.
class ProtocolCard extends StatelessWidget {
  const ProtocolCard(this.account, {super.key});

  final OdooAccount account;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final text = Theme.of(context).textTheme;
    final muted = text.bodySmall?.copyWith(color: colors.muted);

    String say(String key) => strings('odoo.protocol.$key');
    String nameOf(Object? protocol) => strings.or('odoo.protocol.name.$protocol', '$protocol');

    String inWords(String problem) {
      final [key, first, second, ...] = [...problem.split(':'), '', ''];
      final sentence = 'odoo.protocol.problem.$key';

      return strings.or(sentence, '').isEmpty
          ? problem
          : strings(sentence, {
              'protocol': nameOf(first),
              'series': second,
              'typed': first,
              'said': second,
            });
    }

    final facts = <(String, String)>[
      ('speaking', nameOf(account.protocol ?? 'json2')),
      ('mode', say('choice.${account.protocolMode == 'manual' ? 'manual' : 'automatic'}')),
      (
        'detectedProtocol',
        switch (account.detectedProtocol) {
          final answered? => nameOf(answered),
          null => say(account.protocolAskedAt == null ? 'neverProbed' : 'noneAnswered'),
        },
      ),
      ('detectedSeries', account.series ?? say('versionNotSaid')),
      ('configuredSeries', account.configuredSeries ?? say('noneEntered')),
      if (account.editionSaid case final edition?)
        ('editionSaid', strings.or('odoo.protocol.editionName.$edition', edition)),
      if (account.authLogin case final login? when login.isNotEmpty) ('login', login),
    ];

    return SectionCard(
      title: say('title'),
      subtitle: say('hint'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (account.protocolProblems.isNotEmpty) ...[
            Notice(
              tone: colors.warning,
              icon: Signs.info,
              title: say('warning'),
              body: {for (final problem in account.protocolProblems) inWords(problem)}.join('\n'),
            ),
            const SizedBox(height: 12),
          ],
          for (final (label, value) in facts)
            Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: 2,
                children: [
                  Text(say(label), style: muted),
                  // Isolated: a protocol name is Latin and a version is a number, and both sit inside
                  // an Arabic card. Without this the hyphen in `JSON-2` and the dot in `19.0` jump to
                  // the wrong end of the line.
                  Directionality(
                    textDirection: TextDirection.ltr,
                    child: Align(
                      alignment: AlignmentDirectional.centerStart,
                      child: Text(
                        value,
                        style: text.bodyMedium?.copyWith(
                          fontWeight: FontWeight.w500,
                          fontFeatures: const [FontFeature.tabularFigures()],
                        ),
                      ),
                    ),
                  ),
                ],
              ),
            ),
          if (saidBoth(strings, account.serverSays) case final words when words.isNotEmpty)
            ProseText(words, style: muted),
          if (account.protocolAskedAt case final at? when account.protocolAnswers.isNotEmpty) ...[
            const SizedBox(height: 14),
            ProseText(
              strings('odoo.protocol.answered', {
                'when': isolated(formatsOf(context).dateTime(at)),
              }),
              style: text.titleSmall,
            ),
            for (final answer in account.protocolAnswers)
              Padding(
                padding: const EdgeInsets.only(top: 10),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 2,
                  children: [
                    FigureRow(
                      start: Text(
                        nameOf(answer['protocol']),
                        style: text.bodyMedium?.copyWith(fontWeight: FontWeight.w500),
                      ),
                      end: StatusChip(
                        strings.or('odoo.protocol.state.${answer['state']}', '${answer['state']}'),
                        tone: switch (answer['state']) {
                          'answers' => colors.positive,
                          'refuses' => colors.negative,
                          'not_asked' => colors.warning,
                          _ => colors.muted,
                        },
                      ),
                    ),
                    for (final words in [answer['says'], answer['fix']])
                      if (saidBoth(strings, words) case final said when said.isNotEmpty)
                        ProseText(said, style: muted),
                  ],
                ),
              ),
          ],
          const SizedBox(height: 12),
          ProseText(say('changeOnTheWeb'), style: muted),
        ],
      ),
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
            style: text.bodyMedium?.copyWith(fontWeight: FontWeight.w500),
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
