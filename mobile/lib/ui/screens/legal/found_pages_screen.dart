/// The pages of public bodies that were found by themselves, apart from the sources on record.
///
/// Each says that it is only observed, and nothing is decided from a line of this list: whoever takes one
/// up or sets it aside opens it first. A place the center is narrowed to narrows this list as well.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/law_search_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show LinkLine, RowTile;
import 'law_search_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'searched_list.dart';
import 'source_pieces.dart';
import 'source_screen.dart';

/// Whoever decided on one, and when.
String foundBy(BuildContext context, String key, Object? by, Object? at) {
  final strings = Strings.of(context);

  return strings('legal.lawSearch.one.$key', {
    'name': by == null ? strings('legal.source.somebody') : named(by),
    'when': isolated(formatsOf(context).dateTime(at as String?)),
  });
}

class FoundPagesScreen extends StatefulWidget {
  const FoundPagesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<FoundPagesScreen> createState() => _FoundPagesScreenState();
}

class _FoundPagesScreenState extends State<FoundPagesScreen> {
  static const _states = ['observed', 'taken_up', 'set_aside'];

  String _state = _states.first;
  String? _topic;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String w(String key) => strings('legal.lawSearch.$key');
    final desk = Desk(auth: widget.auth, filters: widget.filters, entity: const {});
    final api = LawSearchRepository(widget.auth.api);

    return LegalPage(
      module: LegalModule.sources,
      title: w('found.title'),
      auth: widget.auth,
      filters: widget.filters,
      follows: const {ViewPart.place},
      regions: (context, subject) => [
        // None of it is among what an engagement opens, whatever led somebody here.
        if (desk.fromOutside)
          StateBlock(state: LoadState.empty, title: strings('legal.source.notHere'))
        else ...[
          ProseText(w('found.note'), style: Theme.of(context).textTheme.bodySmall),
          Pick(
            label: w('found.stateLabel'),
            value: _state,
            choices: [for (final state in _states) (state, w('found.states.$state'))],
            onChanged: (state) => setState(() => _state = state),
          ),
          AsyncSection<Json>(
            // An answer to what was asked before is dropped with the part that asked for it.
            key: ValueKey((_state, _topic, '${subject.view}')),
            rows: 6,
            panel: true,
            load: () => api.found(state: _state, topic: _topic, view: subject.view),
            builder: (context, answer) => _list(
              context,
              desk,
              answer,
              subject.view,
              (page) => api.found(state: _state, topic: _topic, view: subject.view, page: page),
            ),
          ),
        ],
      ],
    );
  }

  Widget _list(
    BuildContext context,
    Desk desk,
    Json answer,
    Map<String, String> view,
    Future<Json> Function(int page) page,
  ) {
    final strings = Strings.of(context);
    String w(String key) => strings('legal.lawSearch.found.$key');
    final narrowed = _topic != null || view.isNotEmpty;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ChoiceField(
          label: strings('legal.place.subject'),
          value: _topic ?? '',
          choices: [
            ('', w('anySubject'), null),
            for (final one in rowsOf(mapOf(answer['meta'])['subjects']))
              ('${one['code']}', saidOf(strings, one) ?? '${one['code']}', null),
          ],
          onChanged: (topic) => setState(() => _topic = topic == '' ? null : topic),
        ),
        Card(
          clipBehavior: Clip.antiAlias,
          child: PagedRows(
            first: answer,
            page: page,
            row: (one) => _row(context, desk, one),
            empty: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 6,
              children: [
                ProseText(
                  w(switch ((narrowed, _state)) {
                    (true, _) => 'noneNarrowed',
                    (_, 'taken_up') => 'noneTakenUp',
                    (_, 'set_aside') => 'noneSetAside',
                    _ => 'noneYet',
                  }),
                ),
                if (_state == 'observed')
                  LinkLine(
                    w('toLooking'),
                    () => openPage<void>(
                      context,
                      LawSearchScreen(auth: widget.auth, filters: widget.filters),
                    ),
                  ),
              ],
            ),
          ),
        ),
      ],
    );
  }

  Widget _row(BuildContext context, Desk desk, Json one) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final aside = mapOrNull(one['set_aside']);
    final open = (one['open_changes'] as num?)?.toInt() ?? 0;
    final code = '${mapOf(one['review_state'])['code']}';
    final address = '${one['url'] ?? ''}';

    return RowTile(
      title: isolated(calledFound(strings, one)),
      chips: [
        StatusChip(
          // Taken up is said of every state a review can have brought it to since.
          strings('legal.lawSearch.found.states.${code == 'observed' ? code : _state}'),
          tone: switch (_state) {
            'taken_up' => colors.positive,
            'set_aside' => null,
            _ => colors.info,
          },
        ),
        if (open > 0)
          StatusChip(
            strings.plural('legal.lawSearch.found.changesWaiting', open),
            tone: colors.warning,
          ),
      ],
      lines: [
        together(strings, [
          nameOf(strings, one['jurisdiction']),
          nameOf(strings, one['authority']),
          saidOf(strings, one['topic_name']),
        ]),
        together(strings, [
          strings('legal.lawSearch.found.foundOn', {
            'date': isolated(formatsOf(context).date(one['found_at'] as String?)),
          }),
          saidOf(strings, one['how']),
        ]),
        if (mapOrNull(one['not_read']) case final why?)
          strings('legal.lawSearch.found.notRead', {'why': saidOf(strings, why)}),
        if (one['taken_up_at'] case final at?)
          foundBy(context, 'takenUpBy', one['taken_up_by'], at),
        if (aside != null) foundBy(context, 'setAsideBy', aside['by'], aside['at']),
      ],
      onTap: () async {
        await openPage<void>(context, SourceScreen(desk: desk, id: idOf(one['id'])));
        if (context.mounted) await SectionedPage.refresh(context);
      },
      children: [
        if (aside?['why'] case final String why) QuoteText(why),
        // An address runs from left to right in either language.
        Text(
          address,
          textDirection: TextDirection.ltr,
          style: Theme.of(context).textTheme.bodySmall,
        ),
      ],
    );
  }
}

/// What a found page is called. One with no title of its own goes by its site, and not by an address
/// that stands beneath it already.
String calledFound(Strings strings, Json one) {
  final name = nameOf(strings, one) ?? '${one['title'] ?? one['url'] ?? ''}';
  if (!RegExp('^https?://', caseSensitive: false).hasMatch(name)) return name;

  return Uri.tryParse('${one['url'] ?? name}')?.host ?? name;
}
