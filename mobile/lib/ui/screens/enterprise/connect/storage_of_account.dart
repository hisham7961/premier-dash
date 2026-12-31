/// The storages a provider puts the reports of one account in, each with its whole name, and what a person says of
/// it. Nothing stands here where the provider names none.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/enterprise_desk.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import 'connect_parts.dart' show Ways;

/// The one that waits for a yes, those that were decided, or both.
enum StorageShown { all, waiting, others }

class StorageOfAccount extends StatelessWidget {
  const StorageOfAccount({
    super.key,
    required this.desk,
    required this.account,
    required this.life,
    this.decided,
    this.part = StorageShown.all,
    this.grip,
  });

  final StorageShown part;
  final Cuts? grip;

  final EnterpriseDesk desk;
  final int account;

  /// `GET accounts/{account}/life` of it.
  final Json life;
  final VoidCallback? decided;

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

    Widget waits(Json one) => Tile(
      rank: mayDecide ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(t('waits'))),
            ProseText(t('waitsSays', {'host': isolated('${one['host']}')})),
            if (mayDecide)
              ActBar(
                first: act(one, 'approve', 'approved'),
                others: [act(one, 'refuse', 'refused')],
              ),
          ],
        ),
      ),
    );
    // The one that waits and is decided by this reader stands above, where it is asked for.
    final rest = [
      for (final one in storages)
        if (one != waiting || part == StorageShown.all) one,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (waiting != null && part != StorageShown.others) waits(waiting),
        if (part != StorageShown.waiting && rest.isNotEmpty)
          RowPanel(
            title: t('title'),
            about: t('says'),
            children: [
              for (final one in rest)
                EntryRow(
                  name: isolated('${one['host']}'),
                  state: NewsMark(
                    inLanguage(strings, one['says'], one['says_ar']) ?? '',
                    news: switch (one['state']) {
                      'asked' => News.watch,
                      'approved' => News.good,
                      _ => News.calm,
                    },
                  ),
                  about: [
                    if (one['seen_at'] != null)
                      t('met', {'at': isolated(formats.dateTime('${one['seen_at']}'))}),
                    if (one['decided_by'] != null)
                      t('decided', {
                        'name': isolated('${one['decided_by']}'),
                        'at': isolated(formats.dateTime('${one['decided_at']}')),
                      }),
                  ].join('\n'),
                  beneath: mayDecide && one != waiting
                      ? Ways([
                          one['state'] == 'approved'
                              ? act(one, 'takeBack', 'takenBack')
                              : act(one, 'approve', 'approved'),
                        ])
                      : null,
                ),
            ],
          ),
      ],
    );
  }
}
