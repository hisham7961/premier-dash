/// A new procedure, as it will read while it is written: its three parts are asked each on a sheet of its own, in any
/// order, and changed until it is kept. It rules nothing until somebody who did not write it said yes.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/keep_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../legal/choosing.dart' show Choice;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart' show askedIn;
import '../enterprise_page.dart';
import 'keep_parts.dart';
import 'procedure_form.dart';
import 'procedure_parts.dart';
import 'procedure_screen.dart';

class WriteProcedureScreen extends StatelessWidget {
  const WriteProcedureScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.procedure.new',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) => [
      _Writing(
        KeepRepository(subject.desk),
        then: (id) => Navigator.of(context).pushReplacement(
          MaterialPageRoute<void>(
            builder: (_) => ProcedureScreen(id, auth: auth, filters: filters),
          ),
        ),
      ),
    ],
  );
}

class _Writing extends StatefulWidget {
  const _Writing(this.keep, {required this.then});

  final KeepRepository keep;
  final void Function(int id) then;

  @override
  State<_Writing> createState() => _WritingState();
}

class _WritingState extends State<_Writing> {
  Json _said = {'kind': 'procedure'};

  /// What there is to choose from: asked once, and its names are read on the page.
  Json _offered = const {};

  String _t(String key, [Map<String, Object?>? args]) => keepSay(Strings.of(context), key, args);

  bool _has(String name) => switch (_said[name]) {
    final List<Object?> several => several.isNotEmpty,
    final one => '${one ?? ''}'.trim().isNotEmpty,
  };

  /// The part that still lacks something it is not kept without, or that nobody has written yet.
  ProcedurePart? get _open => ProcedurePart.values
      .where((part) => part.needs.isEmpty ? !part.asks.any(_has) : !part.needs.every(_has))
      .firstOrNull;

  bool get _isReady => ProcedurePart.values.every((part) => part.needs.every(_has));

  String? _nameOf(String name, String group) {
    if (!_has(name)) return null;
    final its = rowsOf(_offered[group]).where((one) => '${one['id']}' == '${_said[name]}');

    return its.isEmpty ? null : isolated('${its.first['name'] ?? its.first['title']}');
  }

  @override
  Widget build(BuildContext context) => Sides.led([
    Gripping.isFor(context)
        ? Gripping(above: _lead, below: _next)
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [_lead(null), _next(null)],
          ),
    RowPanel(
      children: [
        for (final part in ProcedurePart.values)
          EntryRow(
            name: _t(part.name),
            about: _saidOf(part),
            goesOn: true,
            onTap: () => _write(context, part),
          ),
      ],
    ),
  ]);

  Widget _lead(Cuts? grip) {
    final steps = rowsOf(_said['steps']);
    final paper = _nameOf('legal_document_id', 'papers');
    final owner = _nameOf('owner_id', 'people');
    final isEmpty = steps.isEmpty && !_has('text') && paper == null && !_has('summary');

    return Tile(
      title: _t('willRead'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            ProseText(
              _has('title') ? '${_said['title']}' : _t('noTitleYet'),
              style: FigureSize.high
                  .words(context)
                  .copyWith(color: _has('title') ? null : context.shades.text3),
            ),
            Text(
              '${_t('procedureKinds.${_said['kind']}')}: '
              '${amidLine(_t('kindMeans.${_said['kind']}'))}',
              style: context.type.bodyMedium,
            ),
            if (!isEmpty)
              WhatItSays({
                ..._said,
                'steps': steps,
                'paper': paper == null ? null : {'title': _paperTitle},
              }),
            AboveGrip(
              grip,
              child: Text(
                owner == null ? (isEmpty ? _t('stepsWillStand') : '') : '${_t('owner')}: $owner',
                style: context.type.bodyMedium,
              ),
            ),
          ],
        ),
      ),
    );
  }

  String? get _paperTitle =>
      rowsOf(_offered['papers'])
          .where((one) => '${one['id']}' == '${_said['legal_document_id']}')
          .firstOrNull?['title']
          ?.toString();

  /// The part that is asked for next, and once nothing is missing, what keeps it.
  Widget _next(Cuts? grip) {
    final open = _open;
    PageAct write(ProcedurePart part, String label) =>
        PageAct.asking(label, (page) => _write(page, part));

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(_isReady ? _t('draftSays') : _t(open!.name))),
            ProseText(_t('writeSays')),
            if (open == ProcedurePart.howItsDone) ProseText(_t('textHint')),
            ActBar(
              first: _isReady
                  ? PageAct.taking(_t('keepDraft'), (_) => _begin())
                  : write(open!, _said.length == 1 ? _t('begin') : Strings.of(context)('kit.next')),
              others: [if (_isReady && open != null) write(open, _t(open.name))],
            ),
          ],
        ),
      ),
    );
  }

  /// What was said in a part, or what it will ask.
  String _saidOf(ProcedurePart part) {
    final strings = Strings.of(context);
    String said(String name) => isolated('${_said[name]}');
    final steps = rowsOf(_said['steps']);
    final needs = [for (final one in _said['needs'] as List? ?? const []) (one as Choice).$2];
    final first = part.asks.firstWhere(_has, orElse: () => '');

    return listed(strings, switch (part) {
      ProcedurePart.whatItIs => [
        // The kind and the title are read above as soon as there is a title.
        if (!_has('title')) ...[_t('procedureKinds.${_said['kind']}'), amidLine(_t('title'))],
        if (_has('because'))
          said('because')
        else
          _has('title') ? _t('whyWritten') : amidLine(_t('whyWritten')),
      ],
      ProcedurePart.howItsDone when first.isEmpty => [
        _t('stepsOptional'),
        amidLine(_t('text')),
        amidLine(_t('paper')),
      ],
      ProcedurePart.howItsDone => [
        if (steps.isNotEmpty) '${_t('stepsOptional')}: ${isolated('${steps.length}')}',
        if (_has('text')) _t('text'),
        ?_nameOf('legal_document_id', 'papers'),
      ],
      ProcedurePart.whoReads => [
        _nameOf('owner_id', 'people') ?? _t('owner'),
        if (_has('area'))
          strings('enterprise.base.pages.${_said['area']}')
        else
          amidLine(_t('area')),
        if (needs.isEmpty) amidLine(_t('needsRights')) else ...needs,
        if (_has('process')) said('process'),
      ],
    });
  }

  Future<void> _write(BuildContext page, ProcedurePart part) async {
    final form = ProcedureForm(Strings.of(page), widget.keep);
    if (part != ProcedurePart.whatItIs && _offered.isEmpty) {
      final offered = await widget.keep.procedureChoices();
      if (!mounted) return;
      setState(() => _offered = offered);
    }
    if (!page.mounted) return;
    final said = await askedIn<Json>(
      page,
      'procedure ${part.name}',
      title: _t(part.name),
      record: _has('title') ? '${_said['title']}' : null,
      action: _t('keep'),
      mayWait: const {'summary', 'legal_document_id', 'process', 'keeps_months'},
      held: _said,
      asks: (_) => form.of(part, _offered),
      send: (answers) async => {...answers},
    );
    if (said != null && mounted) setState(() => _said = {..._said, ...said});
  }

  Future<Object?> _begin() async {
    final form = ProcedureForm(Strings.of(context), widget.keep);
    final id = await form.begin(_said);
    if (mounted) {
      toast(context, _t('draftKept'));
      widget.then(id);
    }

    return null;
  }
}
