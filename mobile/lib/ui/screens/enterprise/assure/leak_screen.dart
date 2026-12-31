/// Money that seems to be missing: what was expected and what is there, what makes it right, who follows it, and what
/// may be done.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/improvements_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../../legal/legal_links.dart' show legalLink;
import '../../strategy/parts/asked_acts.dart';
import '../enterprise_page.dart';
import '../keep/keep_parts.dart' show saidIn;
import '../links/match_parts.dart' show saidBy;
import '../views/figures.dart' show ViewFigure;
import 'assure_parts.dart';

class LeakScreen extends StatelessWidget {
  const LeakScreen(this.leak, {super.key, required this.auth, required this.filters});

  final int leak;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.leak',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final repository = ImprovementsRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}$leak'),
          rows: 6,
          load: () => repository.leak(leak),
          builder: (context, told) => _Leak(
            told,
            repository: repository,
            opens: (link) => legalLink(context, link, auth: auth, filters: filters),
          ),
        ),
      ];
    },
  );
}

class _Leak extends StatelessWidget {
  const _Leak(this.one, {required this.repository, required this.opens});

  final Json one;
  final ImprovementsRepository repository;
  final VoidCallback? Function(String? link) opens;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => assureSay(strings, key, args);
    final about = mapOf(one['about']);
    final followed = mapOrNull(one['followed']);
    final may = [for (final act in listOf(one['may'])) '$act'];
    final state = one['state'];
    final isSuspected = state == 'open' && one['reason'] == 'suspected';
    final standing = state == 'open' || state == 'explained'
        ? t('reasons.${one['reason']}')
        : t('leakStates.$state');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: saidBy(strings, one['title']) ?? '',
          note: isSuspected ? t('leakSays') : null,
          head: [
            StateChip(
              standing,
              isSuspected
                  ? Signal.warning
                  : state == 'settled'
                  ? Signal.positive
                  : Signal.none,
            ),
            if (state == 'accepted')
              ProseText(
                t('letGoBy', {
                  'name': isolated('${one['accepted_by'] ?? t('somebody')}'),
                  'why': isolated('${one['why'] ?? ''}'),
                }),
              ),
            if (one['waits'] != null) ProseText(t('acceptWaits')),
            for (final key in const ['expected', 'observed', 'exposure', 'suspected', 'recovered'])
              if (one[key] != null) FactRow(t(key), child: ViewFigure(Metric.from(one[key]))),
            FactRow(t('place'), value: t('places.${one['place']}')),
            if (about['source'] != null) FactRow(t('source'), value: '${about['source']}'),
            if (about['period'] != null) FactRow(t('period'), value: '${about['period']}'),
            FactRow(t('theDay'), value: dayIn(strings, one['on_day'])),
            if (one['due_on'] != null) FactRow(t('dueOn'), value: dayIn(strings, one['due_on'])),
          ],
          rows: [
            if (one['waits'] != null && opens('${one['waits']}') != null)
              RowTile(title: t('openRequest'), onTap: opens('${one['waits']}')),
          ],
          foot: [
            ProseText(t('nothingOwed')),
            ActBar(
              first: may.contains('follow') ? _follow(t) : null,
              others: [if (may.contains('accept')) _letGo(strings, t)],
            ),
          ],
        ),
        if (rowsOf(one['evidence']) case final evidence when evidence.isNotEmpty)
          RowsCard(
            title: t('evidence'),
            head: [
              for (final its in evidence)
                FactRow(
                  saidBy(strings, its['label']) ?? '',
                  value: saidBy(strings, its['value']),
                  child: mapOf(its['value'])['state'] == null
                      ? null
                      : ViewFigure(Metric.from(its['value'])),
                ),
            ],
          ),
        if (followed != null)
          RowsCard(
            title: t('followedBy'),
            head: [if (followed['link'] == null) ProseText(t('followedHidden'))],
            rows: [
              if (followed['link'] != null)
                RowTile(
                  title: saidBy(strings, followed['title']) ?? '',
                  chips: [StateChip(t('stages.${followed['stage']}'), Signal.info)],
                  onTap: opens('${followed['link']}'),
                ),
            ],
          ),
      ],
    );
  }

  PageAct _follow(String Function(String, [Map<String, Object?>?]) t) => askAct(
    t('followDo'),
    body: t('followSays'),
    about: one['id'],
    asks: () async =>
        (_) => const <FormAsk>[],
    send: (_) => repository.follow('leak', idOf(one['id'])),
    done: t('saved'),
  );

  PageAct _letGo(Strings strings, String Function(String, [Map<String, Object?>?]) t) => askAct(
    t('acceptDo'),
    record: saidBy(strings, one['title']),
    body: t('acceptMeans'),
    danger: true,
    about: one['id'],
    asks: () async =>
        (_) => [noteAsk('why', t('why'))],
    send: (answers) => repository.letGo(one, saidIn(answers)),
    done: t('asked_let_go'),
  );
}
