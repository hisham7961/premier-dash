/// What a move of an employee would change, read before it is done: what stands in its way, what it changes
/// from and to, what it asks for, and then the button. Nothing is worked out here. Every time the office or
/// whoever takes over is chosen the server is asked again.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/choice_menu.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../parts/asking.dart' show doneOrReadAgain, QuietLine;
import 'staff_words.dart';

/// What was chosen on the sheet.
typedef MoveChoice = ({int? office, int? successor, String? reason});

class MoveSheet extends StatefulWidget {
  const MoveSheet({
    super.key,
    required this.page,
    required this.title,
    required this.action,
    required this.ask,
    required this.send,
    this.body,
    this.isDanger = false,
    this.offices,
    this.successors,
  });

  /// The page the employee stands on, which is read again where the server refuses.
  final BuildContext page;
  final String title;
  final String? body;
  final String action;
  final bool isDanger;

  /// `{problems, details, open_orders, changes, needs}`.
  final Future<Json> Function(int? office, int? successor) ask;
  final Future<void> Function(MoveChoice chosen) send;

  /// The offices it can go to. Null for a move within its own.
  final List<(String, String, String?)>? offices;

  /// Who could take over what it leads, manages, reviews and has in hand. Null where nothing is left behind.
  final Future<List<(String, String, String?)>> Function()? successors;

  @override
  State<MoveSheet> createState() => _MoveSheetState();
}

class _MoveSheetState extends State<MoveSheet> with Acts {
  int? _office;
  int? _successor;
  String _reason = '';
  Json? _told;
  List<(String, String, String?)> _others = const [];

  bool get _isAsked => widget.offices == null || _office != null;

  Future<Json> _ask() async {
    final asked = (_office, _successor);
    final told = await widget.ask(_office, _successor);
    if (mounted && asked == (_office, _successor)) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) setState(() => _told = told);
      });
    }

    return told;
  }

  Future<void> _chooseSuccessor() => act(() async {
    if (_others.isEmpty) _others = await widget.successors!();
    if (!mounted) return;
    final strings = Strings.of(context);
    final chosen = await showChoiceSheet<String>(
      context,
      title: peopleSay(strings, 'move.successor'),
      note: _others.isEmpty ? peopleSay(strings, 'move.noSuccessor') : null,
      value: _successor == null ? '' : '$_successor',
      choices: [('', peopleSay(strings, 'move.nobodyTakesOver'), null), ..._others],
    );
    if (chosen == null || !mounted) return;
    setState(() {
      _successor = int.tryParse(chosen);
      _told = null;
    });
  });

  Future<void> _chooseOffice() async {
    final chosen = await showChoiceSheet<String>(
      context,
      title: peopleSay(Strings.of(context), 'move.office'),
      value: _office == null ? null : '$_office',
      choices: widget.offices!,
    );
    if (chosen == null || !mounted) return;
    setState(() {
      _office = int.tryParse(chosen);
      _told = null;
    });
  }

  Future<void> _send() async {
    final strings = Strings.of(context);
    final reason = _reason.trim();
    if (mapOf(_told?['needs'])['reason'] == true && reason.isEmpty) {
      setState(() => refusals = [strings('workforce.parts.stop.reasonMissing')]);

      return;
    }
    final isDone = await act(
      () => doneOrReadAgain(
        widget.page,
        () => widget.send((
          office: _office,
          successor: _successor,
          reason: reason.isEmpty ? null : reason,
        )),
      ),
    );
    if (isDone && mounted) Navigator.of(context).pop(true);
  }

  static String? _called(List<(String, String, String?)> choices, int? id) =>
      choices.where((one) => one.$1 == '$id').firstOrNull?.$2;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => peopleSay(strings, 'move.$key');
    final told = _told;
    final problems = [
      for (final line in rowsOf(told?['details'])) ?inLanguage(strings, line['en'], line['ar']),
    ];
    final needs = mapOf(told?['needs']);
    final isInTheWay = listOf(told?['problems']).isNotEmpty;

    return ActSheet(
      title: widget.title,
      body: widget.body,
      action: widget.action,
      danger: widget.isDanger,
      busy: busy,
      refusals: refusals,
      onDone: told == null || isInTheWay || needs['held'] == false ? null : _send,
      children: [
        if (widget.offices case final offices?)
          ChooserRow(
            label: t('office'),
            value: _called(offices, _office) ?? t('chooseOffice'),
            empty: _office == null,
            onTap: _chooseOffice,
          ),
        if (_isAsked)
          AsyncSection<Json>(
            key: ValueKey('$_office,$_successor'),
            load: _ask,
            rows: 3,
            builder: (context, told) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 12,
              children: [
                if (listOf(told['problems']).isNotEmpty)
                  NoteBox(tone: Urgency.warning, title: t('inTheWay'), lines: problems),
                if (idOf(told['open_orders'] ?? 0) case final many when many > 0)
                  ProseText(strings.plural('workforce.people.move.inHand', many)),
                Text(t('changes'), style: Theme.of(context).textTheme.titleMedium),
                ChangesList(told['changes']),
                if (mapOf(told['needs'])['approval'] == true) QuietLine(t('approval')),
                if (mapOf(told['needs'])['held'] == false) QuietLine(t('notHeld')),
              ],
            ),
          ),
        if (widget.successors != null && _isAsked)
          ChooserRow(
            label: t('successor'),
            value: _called(_others, _successor) ?? t('nobodyTakesOver'),
            empty: _successor == null,
            onTap: busy ? null : _chooseSuccessor,
          ),
        if (told != null && needs['reason'] == true)
          WordsField(
            label: strings('workforce.parts.stop.reason'),
            hint: strings('workforce.parts.stop.reasonHint'),
            lines: 2,
            onChanged: (words) => _reason = words,
          ),
      ],
    );
  }
}
