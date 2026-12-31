/// A version of a place's law brought in from a file: what the file holds is read first and shown, with
/// nothing kept.
///
/// Every rule comes in or none does, and what comes in is a draft: an approval given somewhere else is
/// not an approval here.
library;

import 'dart:convert';
import 'dart:io';

import 'package:material_ui/material_ui.dart';

import '../../../data/file_source.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/law.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import '../../../theme/app_theme.dart';
import '../../kit/mark.dart' show News;
import '../../kit/said.dart' show Caution, StateLine;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'law_pieces.dart';
import 'paper_pieces.dart';

/// Asks for a file and brings it in. Answers with what came of it: `{pack, version}`, each with its
/// number.
class BringPack extends StatefulWidget {
  const BringPack({super.key, required this.desk});

  final Desk desk;

  @override
  State<BringPack> createState() => _BringPackState();
}

class _BringPackState extends State<BringPack> with Acts {
  ChosenFile? _file;
  String _label = '';
  Object? _content;
  Json? _read;
  bool _may = false;

  Json get _body => {
    'file': _content,
    if (_label.trim().isNotEmpty) 'version_label': _label.trim(),
  };

  /// Another file, or another name for the version, is another question.
  void _another(VoidCallback change) => setState(() {
    change();
    _read = null;
    _may = false;
    refusals = const [];
  });

  void _keep(Json answer, {required bool may}) {
    final data = mapOf(answer['data']);
    if (data['rules'] == null || !mounted) return;
    setState(() {
      _read = data;
      _may = mapOf(answer['meta'])['may_be_brought_in'] as bool? ?? may;
    });
  }

  Future<void> _look() async {
    try {
      _content = jsonDecode(await File(_file!.path).readAsString());
    } on Exception {
      // Not a file this platform wrote. The server says so in its own words.
      _content = null;
    }

    final read = await act(() async => _keep(await widget.desk.rules.readFile(_body), may: true));
    // A refusal that names the rules that are wrong is still a reading of the file.
    if (!read) _keep(refused?.payload ?? const {}, may: false);
  }

  Future<void> _bring() async {
    Json? made;
    if (await act(() async => made = await widget.desk.rules.bringIn(_body)) && mounted) {
      Navigator.of(context).pop(made);
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final read = _read;

    return ActSheet(
      title: strings('legal.law.bringIn'),
      body: strings('legal.law.bringInBody'),
      action: strings(_may ? 'legal.law.bringInIt' : 'legal.law.readFile'),
      busy: busy,
      refusals: refusals,
      onDone: _file == null || (read != null && !_may) ? null : (_may ? _bring : _look),
      children: [
        FileField(
          label: strings('legal.law.fileToRead'),
          value: _file,
          kinds: const ['json'],
          onChanged: (file) => _another(() => _file = file),
        ),
        WordsField(
          label: strings('legal.law.nameHere'),
          value: _label,
          hint: strings('legal.law.nameHereHint'),
          onChanged: (words) => _another(() => _label = words),
        ),
        if (read != null) ..._found(context, strings, read),
      ],
    );
  }

  List<Widget> _found(BuildContext context, Strings strings, Json read) {
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final pack = mapOf(read['pack']);
    final before = mapOrNull(read['compared_with']);
    final rules = rowsOf(read['rules']);
    final refusedRules = rowsOf(read['refused']);
    final wrong = {for (final one in refusedRules) one['key']};
    final byModel = (read['proposed_by_a_model'] as num?)?.toInt() ?? 0;
    final notHere = listOf(read['texts_not_here']).length;

    Widget rule(Json one, Widget chip, List<Widget> lines) => PanelRow(
      children: [
        FigureRow(start: Text(isolated(titleIn(strings, one) ?? '${one['key']}')), end: chip),
        ...lines,
      ],
    );

    return [
      if (pack['test_only'] == true)
        StateLine([
          Caution(
            title: strings('legal.law.invented'),
            body: strings('legal.law.inventedMeans'),
            news: News.calm,
          ),
        ], inFull: true),
      Fact(
        strings('legal.law.pack'),
        together(strings, [named(titleIn(strings, pack)), named(nameOf(strings, read['place']))]),
        note: pack['is_new'] == true ? strings('legal.law.packIsNew') : null,
      ),
      Fact(
        strings('legal.law.version'),
        versionLine(strings, mapOf(read['version'])),
        note: before == null
            ? null
            : strings('legal.law.comparedWith', {'name': named(before['version_label'])}),
      ),
      Fact(
        strings('legal.place.rules'),
        isolated(formatsOf(context).count(rules.length)),
        note: byModel > 0 ? strings.plural('legal.place.byModel', byModel) : null,
      ),
      if (notHere > 0)
        ProseText(
          strings.plural('legal.law.textsNotHere', notHere),
          style: theme.textTheme.bodyMedium?.copyWith(color: colors.warning),
        ),
      for (final one in refusedRules)
        rule(one, StatusChip(strings('legal.law.refused'), tone: colors.negative), [
          for (final problem in listOf(one['problems']))
            ProseText(
              problem is Map ? saidOf(strings, problem) ?? '' : '$problem',
              style: theme.textTheme.bodySmall?.copyWith(color: colors.negative),
            ),
        ]),
      for (final one in rules)
        if (!wrong.contains(one['key']) && mapOf(one['change'])['code'] != 'same')
          rule(
            one,
            StatusChip(
              saidOf(strings, one['change']) ?? '',
              tone: switch (mapOf(one['change'])['code']) {
                'added' => colors.info,
                'changed' => colors.warning,
                'removed' => colors.negative,
                _ => null,
              },
            ),
            [ProseText(saidOf(strings, one['kind']) ?? '', style: theme.textTheme.bodySmall)],
          ),
    ];
  }
}
