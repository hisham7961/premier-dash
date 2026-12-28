/// One scenario as it was kept: what came of it, its three cases, and what may be done with it. It never changes;
/// another try is another one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/enterprise_desk.dart';
import '../../../../data/enterprise/what_if_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' show Json, rowsOf;
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/head.dart';
import '../../../kit/panes.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../views/view_scope.dart' show opensAt;
import 'question_screen.dart';
import 'what_if_parts.dart';

class KeptScenarioScreen extends StatefulWidget {
  const KeptScenarioScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.id,
    required this.companies,
  });

  final AuthController auth;
  final FiltersController filters;
  final int id;
  final List<int> companies;

  @override
  State<KeptScenarioScreen> createState() => _KeptScenarioScreenState();
}

class _KeptScenarioScreenState extends State<KeptScenarioScreen> with Acts {
  late final _desk = WhatIfModelsRepository(
    EnterpriseDesk.ofCompanies(widget.auth.api, widget.companies),
  );
  int _asked = 0;

  Future<void> _again() async {
    await act(() async {
      final said = await _desk.again(widget.id);
      if (mounted) sayDone(context, saidIn(Strings.of(context), said['said']));
    });
  }

  Future<void> _board(Json one) async {
    final strings = Strings.of(context);
    final done = await showSheet<bool>(
      context,
      FormSheet(
        title: whatIfSay(strings, 'board'),
        body: whatIfSay(strings, 'boardHow'),
        action: whatIfSay(strings, 'board'),
        asks: (_) => const [],
        send: (_) async {
          await _desk.ask(widget.id, idOf(listOf(one['companies']).first));

          return true;
        },
      ),
    );
    if (done != true || !mounted) return;
    sayDone(context, whatIfSay(strings, 'boardDone'));
    setState(() => _asked++);
  }

  Future<void> _forget() async {
    final strings = Strings.of(context);
    final done = await showSheet<bool>(
      context,
      FormSheet(
        title: whatIfSay(strings, 'forget'),
        body: whatIfSay(strings, 'forgetHow'),
        action: whatIfSay(strings, 'forget'),
        danger: true,
        asks: (_) => const [],
        send: (_) async {
          await _desk.forget(widget.id);

          return true;
        },
      ),
    );
    if (done != true || !mounted) return;
    sayDone(context, whatIfSay(strings, 'forgotten'));
    Navigator.of(context).pop();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(title: Text(strings('whatIf.title'))),
      body: ListView(
        padding: pageRoom(context),
        children: [
          AsyncSection<Json>(
            key: ValueKey(_asked),
            load: () => _desk.scenario(widget.id),
            rows: 6,
            builder: _told,
          ),
        ],
      ),
    );
  }

  Widget _told(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final decisions = rowsOf(one['decisions']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ProseText('${one['name']}', style: theme.textTheme.titleLarge),
        ProseText(aboutKept(strings, one)),
        if (one['follows'] != null)
          ProseText(
            whatIfSay(strings, 'followsOn', {'name': isolated('${mapOf(one['follows'])['name']}')}),
          ),
        if ('${one['description'] ?? ''}'.isNotEmpty) ProseText('${one['description']}'),
        if (one['is_open'] != true)
          NoteBox(lines: [saidIn(strings, one['closed'])])
        else ...[
          RefusalNote(refusals),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              FilledButton.tonal(
                onPressed: () => openPage<void>(
                  context,
                  QuestionScreen(
                    auth: widget.auth,
                    filters: widget.filters,
                    model: '${one['model']}',
                    companies: [for (final id in listOf(one['companies'])) idOf(id)],
                    follows: one,
                  ),
                ),
                child: Text(whatIfSay(strings, 'another')),
              ),
              if (decisions.isEmpty && (widget.auth.user?.can('strategy.view') ?? false))
                OutlinedButton(
                  onPressed: () => _board(one),
                  child: Text(whatIfSay(strings, 'board')),
                ),
              for (final decision in decisions)
                if (opensAt(
                      context,
                      '${decision['link']}',
                      auth: widget.auth,
                      filters: widget.filters,
                    )
                    case final open?)
                  TextButton(onPressed: open, child: Text(whatIfSay(strings, 'decision'))),
              TextButton(onPressed: busy ? null : _again, child: Text(whatIfSay(strings, 'again'))),
              if (one['is_mine'] == true)
                TextButton(onPressed: _forget, child: Text(whatIfSay(strings, 'forget'))),
            ],
          ),
          ToldBlocks(
            [...rowsOf(one['came']), ...rowsOf(one['blocks'])],
            auth: widget.auth,
            filters: widget.filters,
          ),
          ProseText(saidIn(strings, one['method']), style: theme.textTheme.bodySmall),
        ],
      ],
    );
  }
}
