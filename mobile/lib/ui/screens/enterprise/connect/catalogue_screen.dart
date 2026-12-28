/// Every provider with what it can tell, what it asks, how far it is proven, and what a file brings instead.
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
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'connect_parts.dart';

class CatalogueScreen extends StatefulWidget {
  const CatalogueScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// `search` and `area`, as a link named them.
  final Map<String, String> start;

  @override
  State<CatalogueScreen> createState() => _CatalogueScreenState();
}

class _CatalogueScreenState extends State<CatalogueScreen> {
  late String _search = widget.start['search'] ?? '';
  late String? _area = widget.start['area'];

  /// The order they are looked for in: what sells, what brings buyers, where the money goes, then the rest.
  static const _areas = [
    'commerce',
    'marketing',
    'payments',
    'banking',
    'logistics',
    'technology',
    'own',
  ];

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.catalogue',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      String t(String key) => centerSay(strings, 'catalogue.$key');
      final of = ConnectRepository(subject.desk);

      return [
        ProseText(t('subtitle')),
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 10,
          load: () async {
            final [connectors, accounts] = await Future.wait([of.connectors(), of.accounts()]);

            return {
              'data': [
                for (final one in rowsOf(connectors['data']))
                  {
                    ...one,
                    'accounts': [
                      for (final its in rowsOf(accounts['data']))
                        if (mapOf(its['provider'])['key'] == one['key'] &&
                            !const {'disconnected', 'retired'}.contains(its['state']))
                          its,
                    ].length,
                  },
              ],
            };
          },
          builder: (context, now) {
            final all = rowsOf(now['data']);
            final areas = {for (final one in all) '${one['area']}'}.toList()
              ..sort((one, other) => _placeOf(one).compareTo(_placeOf(other)));
            final area = areas.contains(_area) ? _area : null;
            final seen = [
              for (final one in all)
                if ((area == null || one['area'] == area) && _fits(one)) one,
            ];

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                WordsField(
                  label: t('search'),
                  hint: t('searchHint'),
                  value: _search,
                  onChanged: (typed) => setState(() => _search = typed),
                ),
                ChoiceField(
                  label: t('area'),
                  value: area,
                  choices: [for (final one in areas) (one, t('areas.$one'), null)],
                  onChanged: (chosen) => setState(() => _area = chosen),
                ),
                if (seen.isEmpty) ProseText(t('noneFits')),
                for (final one in areas)
                  if ([
                        for (final it in seen)
                          if (it['area'] == one) it,
                      ]
                      case final its when its.isNotEmpty)
                    RowsCard(title: t('areas.$one'), rows: [for (final it in its) _row(it)]),
                RowsCard(
                  title: centerSay(strings, 'phone.otherwise'),
                  rows: [
                    for (final (name, says, to) in [
                      ('file', 'fileSays', '/enterprise/integrations/files'),
                      ('written', 'writtenSays', '/enterprise/connectors/written'),
                    ])
                      if (_open(to) case final open?)
                        RowTile(title: t(name), lines: [t(says)], onTap: open),
                  ],
                ),
              ],
            );
          },
        ),
      ];
    },
  );

  static int _placeOf(String area) {
    final at = _areas.indexOf(area);

    return at < 0 ? _areas.length : at;
  }

  bool _fits(Json one) {
    final typed = _search.trim().toLowerCase();

    return typed.isEmpty ||
        [
          one['name'],
          one['name_ar'],
          for (final set in [...rowsOf(one['datasets']), ...rowsOf(one['by_file_named'])]) ...[
            set['name'],
            set['name_ar'],
          ],
        ].any((word) => '${word ?? ''}'.toLowerCase().contains(typed));
  }

  VoidCallback? _open(String to) =>
      enterpriseLink(context, to, auth: widget.auth, filters: widget.filters);

  Widget _row(Json one) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key) => centerSay(strings, 'catalogue.$key');
    String names(Object? sets) =>
        formats.list([for (final set in rowsOf(sets)) namedOf(strings, set)]);
    final accounts = one['accounts'] as int;
    final signs = one['signs_in'];

    return RowTile(
      title: namedOf(strings, one),
      chips: [connectorChip(strings, one)],
      lines: [
        if (rowsOf(one['datasets']).isNotEmpty) '${t('tells')}: ${names(one['datasets'])}',
        if (signs != null)
          '${t('asks')}: ${one['has_consent'] == true ? t('consent') : t('signs.$signs')}',
        if (rowsOf(one['by_file_named']).isNotEmpty)
          '${t('byFile')}: ${names(one['by_file_named'])}',
        if (accounts > 0) strings.plural('enterprise.center.catalogue.connected', accounts),
      ],
      onTap: _open('/enterprise/integrations/catalogue/${one['key']}'),
    );
  }
}
