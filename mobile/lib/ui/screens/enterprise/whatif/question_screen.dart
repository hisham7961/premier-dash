/// One question about the business: what the facts say, what somebody moves, and the three cases beside each other as
/// the server worked them out. It can be kept as it was seen, and changes nothing in the business.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../data/enterprise/enterprise_desk.dart';
import '../../../../data/enterprise/what_if_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' show Json, rowsOf;
import '../../../../state/app_state.dart';
import '../../../kit/head.dart';
import '../../../kit/panes.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../filter_sheet.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart' show RowsCard;
import 'kept_screen.dart';
import 'what_if_parts.dart';

class QuestionScreen extends StatefulWidget {
  const QuestionScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.model,
    required this.companies,
    this.follows,
    this.scenarios = const [],
  });

  final AuthController auth;
  final FiltersController filters;
  final String model;
  final List<int> companies;

  /// A kept one this try goes on from.
  final Json? follows;

  /// Those the question of the group can be put together from.
  final List<Json> scenarios;

  @override
  State<QuestionScreen> createState() => _QuestionScreenState();
}

class _QuestionScreenState extends State<QuestionScreen> with Acts {
  late final _desk = WhatIfModelsRepository(
    EnterpriseDesk.ofCompanies(widget.auth.api, widget.companies),
  );

  Json? _question;
  Object? _failure;
  TriedForm _form = TriedForm();
  Json? _worked;
  late Json _of = {...mapOf(mapOf(widget.follows?['asked'])['of'])};
  late final Set<int> _from = {
    for (final id in listOf(mapOf(widget.follows?['asked'])['from'])) idOf(id),
  };
  String _part = '';
  int _loaded = 0;

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(_load);
    _load();
  }

  @override
  void dispose() {
    widget.filters.removeListener(_load);
    super.dispose();
  }

  /// The days that were chosen for the whole app, or those of the one it goes on from.
  Json get _days {
    if (widget.follows != null) {
      final asked = mapOf(widget.follows!['asked']);

      return {
        for (final key in const ['start', 'end', 'currency']) key: asked[key],
      };
    }

    return {
      for (final MapEntry(:key, :value) in widget.filters.analyticsQuery.entries)
        if (const {'range', 'start', 'end', 'currency'}.contains(key) &&
            !(key == 'range' && value == 'custom'))
          key: value,
    };
  }

  Future<void> _load() async {
    final asked = ++_loaded;
    setState(() => _failure = null);
    try {
      final told = await _desk.question(widget.model, {
        ..._days,
        for (final MapEntry(:key, :value) in _of.entries) 'of[$key]': ?value,
        if (_from.isNotEmpty) 'from': _from.toList(),
      });
      if (!mounted || asked != _loaded) return;
      setState(() {
        _question = told;
        _form = TriedForm.of(told, kept: widget.follows);
        _worked = null;
      });
    } on ApiException catch (cause) {
      if (mounted && asked == _loaded) setState(() => _failure = cause);
    }
  }

  Json get _body => {
    ..._days,
    if (_of.isNotEmpty) 'of': _of,
    if (_from.isNotEmpty) 'from': _from.toList(),
    ..._form.body(),
  };

  Future<void> _run() async {
    final body = _body;
    final sent = _form.body();
    await act(() async {
      final told = await _desk.run(widget.model, body);
      if (mounted) setState(() => _worked = {...told, 'sent': sent, 'body': body});
    });
  }

  Future<void> _keep() async {
    final strings = Strings.of(context);
    final worked = _worked!;
    final kept = await showSheet<Json>(
      context,
      FormSheet(
        title: whatIfSay(strings, 'keepTitle'),
        body: whatIfSay(strings, 'keepHow'),
        action: whatIfSay(strings, 'keep'),
        held: const {'shared': false},
        asks: (_) => [
          FormAsk.words('name', whatIfSay(strings, 'name'), required: true),
          FormAsk.words('description', whatIfSay(strings, 'description'), lines: 3),
          FormAsk.yes('shared', whatIfSay(strings, 'shared'), hint: whatIfSay(strings, 'ownYes')),
        ],
        send: (answers) => _desk.keep({
          ...mapOf(worked['body']),
          'model': widget.model,
          'ground': worked['ground'],
          'name': answers['name'],
          if ('${answers['description'] ?? ''}'.trim().isNotEmpty)
            'description': answers['description'],
          'shared': answers['shared'] == true,
          if (widget.follows != null) 'follows': widget.follows!['id'],
        }),
      ),
    );
    if (kept == null || !mounted) return;
    sayDone(context, whatIfSay(strings, 'kept'));
    await Navigator.of(context).pushReplacement(
      MaterialPageRoute<void>(
        builder: (_) => KeptScenarioScreen(
          auth: widget.auth,
          filters: widget.filters,
          id: idOf(kept['id']),
          companies: widget.companies,
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final question = _question;

    return Scaffold(
      appBar: HeadBar(
        title: Text(strings('whatIf.title')),
        actions: [if (widget.follows == null) FilterButton(filters: widget.filters)],
      ),
      body: switch ((question, _failure)) {
        (_, final ApiException failure) => StateBlock(
          state: LoadState.error,
          title: refusalsOf(strings, failure).join(' '),
          onRetry: _load,
        ),
        (final Json told, _) => _told(context, strings, told),
        _ => const PanelSkeleton(),
      },
    );
  }

  Widget _told(BuildContext context, Strings strings, Json told) {
    final theme = Theme.of(context);
    final currency = '${told['currency']}';
    final worked = _worked;
    final isOld = isAnother(worked, _form);
    final areas = [
      for (final one in widget.scenarios)
        if (one['is_open'] == true && one['model'] != 'group') one,
    ];
    void changed() => setState(() {});

    return ListView(
      padding: pageRoom(context),
      children: [
        ProseText(saidIn(strings, told['title']), style: theme.textTheme.titleLarge),
        const SizedBox(height: 4),
        ProseText(saidIn(strings, told['about'])),
        const SizedBox(height: 14),
        for (final choice in rowsOf(told['choices']))
          if (rowsOf(choice['options']).length > 1)
            Padding(
              padding: const EdgeInsets.only(bottom: 14),
              child: ChoiceField(
                label: saidIn(strings, choice['title']),
                value: '${choice['value'] ?? ''}',
                required: true,
                choices: [
                  for (final one in rowsOf(choice['options']))
                    (
                      '${one['value']}',
                      one['title'] is String ? '${one['title']}' : saidIn(strings, one['title']),
                      null,
                    ),
                ],
                onChanged: (value) {
                  _of = {..._of, '${choice['key']}': value};
                  _load();
                },
              ),
            ),
        if (told['takes_scenarios'] == true && areas.isNotEmpty)
          RowsCard(
            title: whatIfSay(strings, 'from'),
            note: whatIfSay(strings, 'fromHow'),
            rows: [
              for (final one in areas)
                CheckboxListTile(
                  contentPadding: const EdgeInsets.symmetric(horizontal: 16),
                  value: _from.contains(one['id']),
                  title: ProseText('${one['name']}'),
                  subtitle: ProseText(aboutKept(strings, one)),
                  onChanged: (on) {
                    on == true ? _from.add(idOf(one['id'])) : _from.remove(one['id']);
                    _load();
                  },
                ),
            ],
          ),
        RowsCard(
          title: whatIfSay(strings, 'levers'),
          note: whatIfSay(strings, 'leversHow'),
          head: [
            Column(
              key: ValueKey(_loaded),
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 24,
              children: [
                if (leversOf(told).isNotEmpty)
                  LeverFields(
                    levers: leversOf(told),
                    now: nowOf(told),
                    values: _form.whole,
                    currency: currency,
                    onChanged: changed,
                  ),
                for (final part in _form.parts)
                  LeverFields(
                    title: part.name,
                    levers: leversOf(told, ofAPart: true),
                    now: part.now,
                    values: part.values,
                    currency: currency,
                    onChanged: changed,
                    onDrop: part.isOwn ? () => setState(() => _form.parts.remove(part)) : null,
                  ),
                if (told['adds_parts'] == true)
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      WordsField(
                        key: ValueKey('part ${_form.parts.length}'),
                        label: '${whatIfSay(strings, 'addPart')}: ${saidIn(strings, told['part'])}',
                        onChanged: (typed) => setState(() => _part = typed),
                      ),
                      Align(
                        alignment: AlignmentDirectional.centerStart,
                        child: TextButton(
                          onPressed: _part.trim().isEmpty
                              ? null
                              : () => setState(() {
                                  _form.add(_part.trim());
                                  _part = '';
                                }),
                          child: Text(whatIfSay(strings, 'addPart')),
                        ),
                      ),
                    ],
                  ),
                WordsField(
                  label: whatIfSay(strings, 'by'),
                  value: _form.by,
                  onChanged: (typed) => setState(() => _form.by = typed),
                ),
              ],
            ),
          ],
          foot: [
            RefusalNote(refusals),
            FilledButton(
              onPressed: busy ? null : _run,
              child: Text(whatIfSay(strings, busy ? 'running' : 'run')),
            ),
          ],
        ),
        if (worked != null) ...[
          const SizedBox(height: 20),
          Row(
            children: [
              Expanded(
                child: ProseText(whatIfSay(strings, 'result'), style: theme.textTheme.titleMedium),
              ),
              // What was worked out from other values is not the answer to these.
              if (!isOld) OutlinedButton(onPressed: _keep, child: Text(whatIfSay(strings, 'keep'))),
            ],
          ),
          const SizedBox(height: 12),
          Opacity(
            opacity: isOld ? .55 : 1,
            child: ToldBlocks(rowsOf(worked['blocks']), auth: widget.auth, filters: widget.filters),
          ),
          const SizedBox(height: 12),
          ProseText(saidIn(strings, worked['method']), style: theme.textTheme.bodySmall),
        ],
      ],
    );
  }
}
