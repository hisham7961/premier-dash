/// The storages a provider puts the reports of one account in, each with its whole name, and what a person says of
/// it. Nothing stands here where the provider names none.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/enterprise_desk.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/signs.dart';
import '../../../widgets/metrics.dart' show Notice;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';

class StorageOfAccount extends StatelessWidget {
  const StorageOfAccount({
    super.key,
    required this.desk,
    required this.account,
    required this.life,
    this.decided,
  });

  final EnterpriseDesk desk;
  final int account;

  /// `GET accounts/{account}/life` of it.
  final Json life;
  final VoidCallback? decided;

  static const _look = {'asked': Signal.warning, 'approved': Signal.positive};

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final storages = rowsOf(life['storages']);
    if (storages.isEmpty) return const SizedBox.shrink();

    String t(String key, [Map<String, Object?>? args]) => strings('enterprise.reports.$key', args);
    final waiting = storages.where((one) => one['state'] == 'asked').firstOrNull;
    final mayDecide = listOf(life['may']).contains('decide_storage');

    // The name goes along: nobody says yes to another one than they saw.
    PageAct act(Json one, String how, String done) => askAct(
      t(how),
      title: t('${how}Title'),
      body: t('${how}Says', {'host': isolated('${one['host']}')}),
      danger: how == 'takeBack',
      about: '$how${one['id']}',
      asks: () async =>
          (_) => const <FormAsk>[],
      send: (_) => desk.put('accounts/$account/storages/${one['id']}', {
        'approve': how == 'approve',
        'host': one['host'],
      }),
      done: t(done),
      after: decided,
    );

    return RowsCard(
      title: t('title'),
      note: t('says'),
      head: [
        if (waiting != null) ...[
          Notice(
            tone: PremierColors.of(context).warning,
            icon: Signs.warning,
            title: t('waits'),
            body: t('waitsSays', {'host': isolated('${waiting['host']}')}),
          ),
          if (mayDecide)
            ActBar(
              first: act(waiting, 'approve', 'approved'),
              others: [act(waiting, 'refuse', 'refused')],
            ),
        ],
      ],
      rows: [
        for (final one in storages)
          RowTile(
            title: isolated('${one['host']}'),
            chips: [
              StateChip(
                inLanguage(strings, one['says'], one['says_ar']) ?? '',
                _look['${one['state']}'] ?? Signal.none,
              ),
            ],
            lines: [
              if (one['seen_at'] != null)
                t('met', {'at': isolated(formats.dateTime('${one['seen_at']}'))}),
              if (one['decided_by'] != null)
                t('decided', {
                  'name': isolated('${one['decided_by']}'),
                  'at': isolated(formats.dateTime('${one['decided_at']}')),
                }),
            ],
            acts: [
              // The one that waits is decided above, where it is asked for.
              if (mayDecide && one != waiting)
                one['state'] == 'approved'
                    ? act(one, 'takeBack', 'takenBack')
                    : act(one, 'approve', 'approved'),
            ],
          ),
      ],
    );
  }
}
