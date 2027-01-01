/// One part of a page of the center on a dashboard that is about something else: the same answer to the same
/// question, for the days of the dashboard. A company belongs to it only where all of its books do, for a page of the
/// center is about a whole company; which ones are left out is said.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../core/formats.dart';
import '../../../../data/enterprise/enterprise_desk.dart';
import '../../../../data/enterprise/views_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/dashboards.dart';
import '../../../../models/enterprise_view.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' show Json;
import '../../../../state/app_state.dart';
import '../../../widgets/choice_menu.dart' show legalEntityName;
import '../../../widgets/old_note.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart' show LinkLine;
import 'figures.dart';
import 'sources.dart';
import 'view_block.dart';
import 'view_scope.dart';

String _say(Strings strings, String key, [Map<String, Object?>? args]) =>
    groundSay(strings, 'widget.$key', args);

/// Those that can stand on a dashboard, as on the web (`ON_A_DASHBOARD`).
const _onADashboard = {'figures', 'course', 'bars', 'table'};

typedef _Part = ({List<Json> shown, List<Json> half, Reply? reply});

class PartOfAView extends StatelessWidget {
  const PartOfAView(this.built, {super.key, required this.auth, required this.filters});

  final BuiltWidget built;
  final AuthController auth;
  final FiltersController filters;

  Future<_Part> _ask() async {
    final books = built.companies.toSet();
    final center = await EnterpriseCenterRepository(auth.api).center();
    final here = [
      for (final row in listOf(center['companies']).map(mapOf))
        if (row['is_on'] == true && row['closed'] == null)
          if ({for (final one in listOf(row['books'])) idOf(one)} case final own
              when own.any(books.contains))
            (row, own.every(books.contains)),
    ];
    final shown = [
      for (final (row, isWhole) in here)
        if (isWhole) row,
    ];
    final half = [
      for (final (row, isWhole) in here)
        if (!isWhole) row,
    ];
    if (shown.isEmpty) return (shown: shown, half: half, reply: null);

    final (start, end) = built.days!;
    final desk = EnterpriseDesk.ofCompanies(
      auth.api,
      [for (final row in shown) idOf(row['id'])],
      view: {'range': 'custom', 'start': start, 'end': end},
    );

    return (
      shown: shown,
      half: half,
      reply: await ViewsRepository(
        desk,
        filters.enterprise.lastAnswers,
      ).told(built.view!, const {}),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    if (built.view == null || built.block == null || built.days == null) {
      return ProseText(_say(strings, 'choose'));
    }

    return AsyncSection<_Part>(
      key: ValueKey('${built.view} ${built.block} ${built.companies} ${built.days}'),
      load: _ask,
      builder: _told,
    );
  }

  Widget _told(BuildContext context, _Part part) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final reply = part.reply;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 8,
      children: [
        if (reply == null)
          ProseText(_say(strings, 'noCompany'))
        else if (reply is Answered)
          ..._answered(context, reply, part.shown)
        else
          ProseText(_say(strings, 'gone')),
        if (part.half.isNotEmpty)
          ProseText(
            _say(strings, 'half', {
              'companies': Formats(strings.locale.languageCode)
                  .list([for (final row in part.half) isolated(legalEntityName(strings, row))]),
            }),
            style: small,
          ),
      ],
    );
  }

  List<Widget> _answered(BuildContext context, Answered reply, List<Json> shown) {
    final strings = Strings.of(context);
    final told = reply.answer;
    final block = told.blocks.where((one) => one.key == built.block).firstOrNull;
    // A part that is closed or failed is still a part of the page. It is only gone where neither says its name.
    bool isAmong(String list) =>
        listOf(told.raw[list]).any((one) => mapOf(one)['block'] == built.block);
    final open = opensAt(
      context,
      viewAddress(told.view, shown.map((row) => idOf(row['id']))),
      auth: auth,
      filters: filters,
    );
    final title = told.view.title.of(strings);

    return [
      if (reply.heardAt != null) OldNote(reply.envelope),
      if (open != null) LinkLine(title, open) else ProseText(title),
      if (told.state != 'ready')
        Align(alignment: AlignmentDirectional.centerStart, child: answerChip(strings, told.state)),
      if (block != null)
        ViewScope(
          auth: auth,
          filters: filters,
          companies: told.companies,
          quiet: true,
          child: ViewBlockCard(block),
        )
      else
        ProseText(
          _say(
            strings,
            isAmong('withheld')
                ? 'closed'
                : isAmong('gaps')
                ? 'failed'
                : told.blocks.isEmpty
                ? 'nothing'
                : 'gone',
          ),
        ),
    ];
  }
}

/// Where a page of the center stands for some companies: behind its area, of which the tower is the center itself.
String viewAddress(ViewHead view, Iterable<int> companies) => Uri(
  path: view.area == 'tower' ? '/enterprise' : '/enterprise/${view.area}',
  queryParameters: {
    companies.length > 1 ? 'entities' : 'entity': companies.join(','),
    'view': view.key,
  },
).toString();

/// Which part of which page a new widget shows. The page is asked once, for the names of its parts. Null where
/// nobody chose.
Future<({String view, String block})?> choosePart(
  BuildContext context,
  AuthController auth,
  FiltersController filters,
) => showSheet<({String view, String block})>(context, _WhichPart(auth, filters));

class _WhichPart extends StatefulWidget {
  const _WhichPart(this.auth, this.filters);

  final AuthController auth;
  final FiltersController filters;

  @override
  State<_WhichPart> createState() => _WhichPartState();
}

class _WhichPartState extends State<_WhichPart> {
  ViewsRepository? _views;
  List<ViewHead>? _offered;
  final _parts = <String, List<(String, String, String?)>>{};
  ApiException? _failed;

  @override
  void initState() {
    super.initState();
    _begin();
  }

  /// For the first company that is open to whoever builds it: what a page is made of is the same for every one.
  Future<void> _begin() async {
    try {
      final center = await EnterpriseCenterRepository(widget.auth.api).center();
      final company = listOf(center['companies'])
          .map(mapOf)
          .where((row) => row['is_on'] == true && row['closed'] == null)
          .firstOrNull;
      final views = company == null
          ? null
          : ViewsRepository(
              EnterpriseDesk.ofCompanies(widget.auth.api, [idOf(company['id'])]),
              widget.filters.enterprise.lastAnswers,
            );
      final offered = await views?.offered(null) ?? const <ViewHead>[];
      if (!mounted) return;
      setState(() {
        _views = views;
        _offered = offered;
      });
    } on ApiException catch (cause) {
      if (mounted) setState(() => _failed = cause);
    }
  }

  Future<void> _name(String view) async {
    if (_parts.containsKey(view)) return;
    final strings = Strings.of(context);
    try {
      final reply = await _views!.told(view, const {});
      _parts[view] = [
        if (reply is Answered)
          for (final block in reply.answer.blocks)
            if (_onADashboard.contains(block.raw['kind']))
              (block.key, block.title.of(strings), null),
      ];
    } on ApiException {
      _parts[view] = const [];
    }
    if (mounted) setState(() {});
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final offered = _offered;
    if (_failed != null || (offered != null && offered.isEmpty)) {
      return Padding(
        padding: const EdgeInsets.fromLTRB(20, 0, 20, 32),
        child: ProseText(_say(strings, _failed == null ? 'noViews' : 'failed')),
      );
    }
    if (offered == null) return const PanelSkeleton(rows: 2, scrollable: false);

    return FormSheet(
      title: _say(strings, 'part'),
      action: strings('app.save'),
      asks: (answers) => [
        FormAsk.choice(
          'view',
          _say(strings, 'page'),
          [for (final one in offered) (one.key, one.title.of(strings), null)],
          required: true,
          hint: _say(strings, 'choosePage'),
        ),
        if (_parts['${answers['view']}'] case final parts?)
          FormAsk.choice(
            'block',
            _say(strings, 'part'),
            parts,
            required: true,
            hint: _say(strings, parts.isEmpty ? 'noParts' : 'choosePart'),
          ),
      ],
      settle: (name, answers) {
        if (name != 'view') return;
        answers.remove('block');
        _name('${answers['view']}');
      },
      send: (answers) async => (view: '${answers['view']}', block: '${answers['block']}'),
    );
  }
}
