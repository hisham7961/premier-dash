/// What each creative is about, in a word of the company. The platforms neither tell it nor see it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/advertising_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../../strategy/parts/listing.dart' show CenterList;
import '../enterprise_page.dart';

class ThemesScreen extends StatefulWidget {
  const ThemesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<ThemesScreen> createState() => _ThemesScreenState();
}

class _ThemesScreenState extends State<ThemesScreen> {
  List<(String, String)> _known = const [];

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.creative_themes',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final desk = AdvertisingRepository(subject.desk);
      final mayWrite = widget.auth.user?.can('enterprise.improve') ?? false;
      String t(String key) => strings('enterprise.marketing.themes.$key');
      PageAct say(Json one) => askAct(
        t(one['theme'] == null ? 'say' : 'changeIt'),
        title: t('say'),
        body: t('means'),
        action: strings('app.save'),
        about: one['key'],
        held: {'theme': one['theme']},
        asks: () async =>
            (_) => [FormAsk.words('theme', t('theme'), hint: t('hint'), offers: _known)],
        send: (answers) => desk.say(one, '${answers['theme'] ?? ''}'.trim()),
        done: t('kept'),
      );

      return [
        ProseText(t('subtitle')),
        CenterList(
          title: strings('enterprise.marketing.pages.themes'),
          search: t('search'),
          filters: [
            FormAsk.choice('without', t('theme'), [('1', t('without'), null)]),
          ],
          ask: (narrowed, page) async {
            final answer = await desk.themes({
              for (final MapEntry(:key, :value) in narrowed.entries)
                key == 'q' ? 'search' : key: value,
            }, page);
            final said = [
              for (final one in answer['themes'] as List? ?? const []) ('$one', '$one'),
            ];
            if (mounted) setState(() => _known = said);

            return answer;
          },
          none: (_, {required isNarrowed}) => t(isNarrowed ? 'noneFits' : 'nothing'),
          row: (one) => RowTile(
            title: isolated('${one['headline'] ?? one['key']}'),
            lines: [
              one['theme'] == null ? t('notSaid') : '${t('theme')}: ${isolated('${one['theme']}')}',
              together(strings, [
                isolated('${one['account']}'),
                t('formats.${one['format'] ?? 'unknown'}'),
              ]),
            ],
            children: [
              if (mayWrite) ActBar(others: [say(one)]),
            ],
          ),
        ),
      ];
    },
  );
}
