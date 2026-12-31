/// What a filing opens on: how it stands over the five steps it takes, with who took each and when; and, gripping into
/// that, its day or the number the authority gave it, with the one thing its reader may do next.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/filings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf, toneColor;
import 'area_pieces.dart' show SmallWords, gripped;
import 'compliance_pieces.dart' show LeadWord, RecordName;
import 'filing_acts.dart';
import 'filing_stairs.dart';
import 'paper_pieces.dart';
import 'signing_pieces.dart' show daysAway;

class FilingLead {
  FilingLead(this.context, this.desk, this.one) : strings = Strings.of(context);

  final BuildContext context;
  final Desk desk;
  final Json one;
  final Strings strings;

  late final _acts = FilingActs(context, desk, one);
  late final _readiness = mapOf(one['readiness']);
  late final _holding = listOf(_readiness['holding']);
  late final _requests = rowsOf(one['requests']);
  late final _waiting = mapOrNull(one['waiting']);
  late final _last = rowsOf(one['submissions']).firstOrNull;
  late final _standing = standingOf(one);
  late final _filed = isFiled(one);

  String _said(String key, [Json? args]) => strings('legal.filing.$key', args);
  String _day(Object? on) => isolated(formatsOf(context).date('${on ?? ''}'));
  Json _by(Json? row, [String who = 'decided_by', String when = 'decided_at']) => {
    'name': named(row?[who]),
    'date': _day(row?[when]),
  };
  Json? _signature(String operation) =>
      signedBy(one, operation) ??
      _requests
          .where((row) => row['operation'] == operation && row['status'] == 'approved')
          .firstOrNull;

  List<Widget> get pieces => gripped(context, above: _stands, below: _next);

  /// The register's own word for what is with the authority, so that the list and the page agree.
  String get _word => _filed || _standing == 'approved'
      ? inLanguage(strings, one['status_label'], one['status_label_ar']) ?? ''
      : _said('standing.$_standing');

  /// Large words that need a second line never leave the last of them alone in it.
  static String _whole(String words) {
    final last = words.lastIndexOf(' ');

    return ' '.allMatches(words).length < 3
        ? words
        : '${words.substring(0, last)}\u00a0${words.substring(last + 1)}';
  }

  String get _opened => one['opened_by'] == null
      ? _day(one['opened_at'])
      : _said('openedBy', _by(one, 'opened_by', 'opened_at'));

  String? get _why => switch (_standing) {
    'notReady' => strings.plural('legal.filing.why.open', _holding.length),
    'ready' => _said(_holding.contains('closes') ? 'why.readyBooksOpen' : 'why.ready'),
    'askedReview' ||
    'askedApproval' => _said('why.$_standing', _by(_waiting, 'requested_by', 'requested_at')),
    'reviewedHeld' || 'reviewed' => _said('why.$_standing', _by(_signature(reviewAct))),
    'approved' || 'invalidated' => _said('why.$_standing', _by(_signature(approvalAct))),
    'submitted' => _said('why.submitted', _by(_last, 'submitted_by', 'submitted_on')),
    'accepted' => _said('why.accepted', {'date': _day(_last?['outcome_on'])}),
    'rejected' => _said('why.rejected', {
      'date': _day(_last?['outcome_on']),
      'reason': written('${_last?['outcome_reason'] ?? ''}'),
    }),
    _ => null,
  };

  List<String> get _notes {
    // Sent back since the last time it was asked about, and not asked about again.
    final back = !_filed && _waiting == null && _requests.firstOrNull?['status'] == 'rejected'
        ? _requests.first
        : null;

    return [
      if (_waiting?['you_prepared_it'] == true) strings('legal.approval.youPreparedIt'),
      if (back != null) _said('why.sentBack', {..._by(back), 'reason': written('${back['note']}')}),
      if (answerToRead(_last) != null) _said('why.toRead'),
      if (_filed && _readiness['figures_moved'] == true) _said('why.movedSince'),
      if (_filed && _holding.contains('closes')) _said('why.booksOpenAgain'),
      if (one['supersedes_id'] != null)
        _said('why.amends', {'reason': written('${one['amendment_reason']}')}),
      if (one['amended_by_id'] != null) _said('why.amended'),
    ];
  }

  /// Who took each step, and on which day. A signature that no longer covers the document took none.
  Map<int, String> get _took {
    String took(Json? row, String? who, String when) => [
      _day(row?[when]),
      if (who != null && row?[who] != null) named(row![who]),
    ].join(strings.isArabic ? '، ' : ', ');
    final by = <String, String?>{
      'prepare': took(one, 'opened_by', 'opened_at'),
      'review': switch (signedBy(one, reviewAct)) {
        final row? => took(row, 'decided_by', 'decided_at'),
        null => null,
      },
      'approve': switch (_filed ? _signature(approvalAct) : signedBy(one, approvalAct)) {
        final row? => took(row, 'decided_by', 'decided_at'),
        null => null,
      },
      'hand_in': _last == null ? null : took(_last, 'submitted_by', 'submitted_on'),
      'answer': _last?['outcome'] == null ? null : took(_last, null, 'outcome_on'),
    };

    return {
      for (final (n, at) in stepsOf(_standing).indexed)
        if (at == StepAt.done || at == StepAt.bad) n: ?by[filingWay[n]],
    };
  }

  Widget _stands(Cuts? grip) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.four,
        children: [
          RecordName(
            inLanguage(strings, one['obligation'], one['obligation_ar']) ?? '',
            about: [inLanguage(strings, one['period'], one['period_ar'])],
            beneath: inLanguage(strings, one['legal_entity'], one['legal_entity_ar']),
          ),
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              LeadWord(_whole(_word), late: _standing == 'rejected' || _standing == 'invalidated'),
              if (_why case final why?) ProseText(why, style: context.type.bodyMedium),
              SmallWords(_notes),
              if (one['amended_by_id'] case final later?)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: WordLink(
                    _said('why.openLater'),
                    onPressed: () => RecordPage.of(this.context).take({'id': later}),
                  ),
                ),
            ],
          ),
          FilingStairs(_standing, said: _took, grip: grip, atRest: '${_said('opened')}: $_opened'),
        ],
      ),
    ),
  );

  Widget _next(Cuts? grip) {
    final due = dueOf(one);
    final reference = _last?['reference'];
    final showsDay = !_filed && due != null;
    final acts = [_acts.next, _acts.sendBack].nonNulls.toList();
    final authority = [
      ?inLanguage(strings, one['authority'], one['authority_ar']),
      ?inLanguage(strings, one['jurisdiction_name'], one['jurisdiction_name_ar']),
    ].map(isolated).join(strings.isArabic ? '، ' : ', ');

    return Tile(
      rank: acts.isEmpty ? Rank.usual : Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) {
          final away = showsDay ? daysAway(strings, due) : null;
          Widget large(String words) =>
              Text(words, style: FigureSize.high.words(context), overflow: TextOverflow.visible);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              BesideGrip(
                grip,
                child: Headline(
                  _said(showsDay ? 'dueOn' : (reference != null ? 'reference' : 'authority')),
                ),
              ),
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  if (showsDay) ...[
                    large(_day(due)),
                    ProseText(
                      away!.text,
                      style: context.type.bodyMedium?.copyWith(
                        color: acts.isEmpty ? toneColor(context, away.tone) : null,
                        fontWeight: away.tone == null ? null : FontWeight.w600,
                      ),
                    ),
                  ] else if (reference != null)
                    large(named(reference)),
                  if (showsDay || reference != null)
                    ProseText('${_said('authority')}: $authority', style: context.type.bodySmall)
                  else
                    large(authority),
                ],
              ),
              if (acts.isNotEmpty) ActRow(acts),
            ],
          );
        },
      ),
    );
  }
}
