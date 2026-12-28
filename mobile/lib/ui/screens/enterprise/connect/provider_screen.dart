/// One provider: what it can tell, what it asks, what it does not tell, and the beginning of the way to connect it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/connect_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'connect_parts.dart';

class ProviderScreen extends StatelessWidget {
  const ProviderScreen(this.provider, {super.key, required this.auth, required this.filters});

  final String provider;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.provider',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final of = ConnectRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}$provider'),
          rows: 8,
          load: () async {
            final connector = await of.connector(provider);

            return {
              'connector': connector,
              'accounts': [
                for (final one in rowsOf((await of.accounts())['data']))
                  if (mapOf(one['provider'])['key'] == provider) one,
              ],
            };
          },
          builder: (context, now) => _told(
            context,
            of,
            mapOf(now['connector']),
            rowsOf(now['accounts']),
            inLanguage(
                  Strings.of(context),
                  subject.companies.single['name'],
                  subject.companies.single['name_ar'],
                ) ??
                '',
          ),
        ),
      ];
    },
  );

  Widget _told(
    BuildContext context,
    ConnectRepository of,
    Json one,
    List<Json> accounts,
    String company,
  ) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'provider.$key', args);
    VoidCallback? link(String to) => enterpriseLink(context, to, auth: auth, filters: filters);
    final connect = mapOf(one['connect']);
    final gaps = strings.isArabic && listOf(connect['gaps_ar']).isNotEmpty
        ? listOf(connect['gaps_ar'])
        : listOf(connect['gaps']);
    final canBe = one['can_be_connected'] == true;
    final mayConnect = auth.user?.can('enterprise.connect') ?? false;
    Json? begun;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: namedOf(strings, one),
          note: centerSay(strings, 'catalogue.areas.${one['area']}'),
          head: [
            Align(alignment: AlignmentDirectional.centerStart, child: connectorChip(strings, one)),
            if (!canBe) ProseText(centerSay(strings, 'catalogue.cannot')),
            if (wordOf(strings, one, 'why') case final why?) ProseText(why),
          ],
        ),
        if (accounts.isNotEmpty)
          RowsCard(
            title: t('have'),
            rows: [
              for (final its in accounts)
                RowTile(
                  title: isolated('${its['name']}'),
                  chips: [accountChip(strings, its)],
                  onTap: link('/enterprise/integrations/accounts/${its['id']}'),
                ),
            ],
          ),
        if (canBe) ...[
          RowsCard(
            title: t('tellsTitle'),
            rows: [
              for (final set in rowsOf(one['datasets']))
                RowTile(
                  title: namedOf(strings, set),
                  lines: [
                    '${t('every')}: ${t('newBy.${set['new_by']}')}',
                    '${t('back')}: ${set['days_back'] == null ? t('noEnd') : strings.plural('enterprise.center.provider.days', idOf(set['days_back']))}',
                  ],
                ),
            ],
          ),
          if (gaps.isNotEmpty)
            RowsCard(title: t('gaps'), head: [for (final gap in gaps) ProseText('$gap')]),
          RowsCard(
            title: t('asksTitle'),
            head: [
              WhatItAsks(one, withNeeds: true),
              FactRow(
                centerSay(strings, 'catalogue.cost'),
                value:
                    inLanguage(strings, mapOf(one['costs'])['en'], mapOf(one['costs'])['ar']) ??
                    centerSay(strings, 'catalogue.noCost'),
              ),
            ],
          ),
          RowsCard(
            title: t('beginTitle'),
            head: [
              ProseText(mayConnect ? t('beginSays') : t('mayNot')),
              if (mayConnect) ProseText('${t('whose')}: ${isolated(company)}. ${t('whoseHint')}'),
            ],
            foot: [
              if (mayConnect)
                ActBar(
                  first: askAct(
                    t('begin'),
                    title: t('beginTitle'),
                    asks: () async =>
                        (_) => [
                          FormAsk.words('name', t('name'), hint: t('nameHint'), required: true),
                          ...settingAsks(strings, one),
                        ],
                    send: (answers) async =>
                        begun = await of.begin('${one['key']}', '${answers['name']}'.trim(), {
                          for (final MapEntry(:key, :value) in settingsIn(one, answers).entries)
                            if (value != '') key: value,
                        }),
                    done: t('begun'),
                    after: () =>
                        link('/enterprise/integrations/accounts/${begun?['id']}/connect')?.call(),
                  ),
                ),
            ],
          ),
        ],
        if (rowsOf(one['by_file_named']).isNotEmpty)
          RowsCard(
            title: centerSay(strings, 'catalogue.byFile'),
            rows: [
              RowTile(
                title: centerSay(strings, 'catalogue.file'),
                lines: [
                  formats.list([
                    for (final set in rowsOf(one['by_file_named'])) namedOf(strings, set),
                  ]),
                ],
                onTap: link('/enterprise/integrations/files'),
              ),
            ],
          ),
      ],
    );
  }
}
