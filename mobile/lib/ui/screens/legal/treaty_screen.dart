/// One treaty: the rates it gives from version to version, the step that waits until the next ones
/// count, and each version as it was read. A rate is used only while its version is in force.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart' show percentText;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import 'area_pieces.dart' show SmallWords, gripped;
import 'dated_records.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'treaty_acts.dart';
import 'treaty_pieces.dart';

class TreatyScreen extends StatelessWidget {
  const TreatyScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  bool get _mayWrite => auth.may('legal.manage_jurisdictions');

  /// The register is short and is answered whole, so one treaty is read out of it.
  Future<Json> _load() async {
    final answer = await TreatiesRepository(auth.api).treaties();

    return rowsOf(answer['data']).firstWhere(
      (treaty) => idOf(treaty['id']) == id,
      orElse: () => throw ApiException(status: 404, code: 'not_found', message: ''),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<bool>(
      title: strings('legal.crossBorder.tabs.treaties'),
      load: _load,
      words: () async => true,
      notFound: (
        title: strings('legal.crossBorder.treaty.missingTitle'),
        body: strings('legal.crossBorder.treaty.missingBody'),
      ),
      open: (id) => TreatyScreen(auth: auth, filters: filters, id: id),
      hasSides: true,
      regions: (context, treaty, _) => [_treaty(context, treaty)],
    );
  }

  Widget _treaty(BuildContext context, Json treaty) {
    final strings = Strings.of(context);
    final acts = TreatyActs(context, auth);
    final versions = rowsOf(treaty['versions']);
    final waiting = waitingVersion(treaty);
    final isFirst = versions.isEmpty && _mayWrite;

    return Sides([
      ...gripped(
        context,
        above: (grip) => _lead(context, grip, treaty),
        below: switch (waiting) {
          final version? => (grip) => _waits(context, grip, treaty, version, acts),
          null when isFirst => (grip) => _begins(context, grip, acts.draft(treaty)),
          null => null,
        },
      ),
      if (versions.isNotEmpty)
        Aside(
          RowPanel(
            title: strings('legal.source.versions'),
            children: [
              for (final version in versions)
                FoldRow(
                  name: named(version['version_label']),
                  about: periodOf(context, version),
                  state: version['state'] == 'active'
                      ? null
                      : NewsMark(
                          stateOfVersion(strings, version),
                          news: version['state'] == 'verified' ? News.watch : News.calm,
                        ),
                  within: (context) => _Version(
                    version,
                    acts: _actsOn(treaty, version, acts, isAbove: version['id'] == waiting?['id']),
                  ),
                ),
              if (_mayWrite) ActRow([acts.draft(treaty)]),
            ],
          ),
        ),
    ]);
  }

  /// Which treaty it is and between whom, and its rates over its versions.
  Widget _lead(BuildContext context, Cuts? grip, Json treaty) {
    final strings = Strings.of(context);
    final drawn = RatesOverVersions.drawnOf(treaty);
    final standing = standingVersion(treaty);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.five,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                NameText(titleOf(strings, treaty) ?? '', style: context.type.titleLarge),
                Text(
                  together(strings, [
                    for (final country in rowsOf(treaty['countries'])) nameOf(strings, country),
                  ]),
                  style: context.type.bodyMedium,
                ),
              ],
            ),
            if (drawn.isEmpty)
              Text(strings('legal.crossBorder.treaty.noVersion'), style: context.type.titleMedium)
            else
              RatesOverVersions(drawn),
            if (grip != null || standing != null)
              AboveGrip(
                grip,
                child: standing == null ? null : SmallWords([_reliefOf(strings, standing)]),
              ),
          ],
        ),
      ),
    );
  }

  /// The version whose step is next: the text it was read in, its first day and what is done with it.
  Widget _waits(BuildContext context, Cuts? grip, Json treaty, Json version, TreatyActs acts) =>
      Tile(
        rank: isMyStep(auth, version) ? Rank.signal : Rank.usual,
        grip: grip,
        child: Builder(
          builder: (context) {
            final strings = Strings.of(context);

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.three,
              children: [
                BesideGrip(grip, child: Headline(stateOfVersion(strings, version))),
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    NameText('${version['version_label']}', style: context.type.titleLarge),
                    SmallWords([
                      // Its first day stands over its rates, where it is drawn.
                      if (!RatesOverVersions.drawnOf(treaty)
                          .any((one) => one['id'] == version['id']))
                        periodOf(context, version),
                      ..._textOf(strings, version),
                    ]),
                  ],
                ),
                ?_stepOf(treaty, version, acts),
              ],
            );
          },
        ),
      );

  Widget _begins(BuildContext context, Cuts? grip, RecordAct draft) => Tile(
    rank: Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(grip, child: Headline(Strings.of(context)('legal.source.versions'))),
          ActRow([draft.leading], fill: true),
        ],
      ),
    ),
  );

  /// What is done with a version now. One that stands [isAbove] is answered there.
  Widget? _actsOn(Json treaty, Json version, TreatyActs acts, {required bool isAbove}) {
    if (version['state'] == 'active' && auth.may('legal.approve_rules')) {
      return ActRow([acts.withdraw(treaty, version)]);
    }

    return isAbove ? null : _stepOf(treaty, version, acts);
  }

  Widget? _stepOf(Json treaty, Json version, TreatyActs acts) {
    final mayApprove = auth.may('legal.approve_rules');

    return switch (version['state']) {
      'draft' when _mayWrite => ActRow([
        acts.verify(treaty, version).leading,
        acts.change(treaty, version),
      ]),
      'verified' when _mayWrite || mayApprove => ApprovalStep(
        auth: auth,
        filters: filters,
        approval: mapOrNull(version['approval']),
        may: version['approval'] == null ? _mayWrite : mayApprove,
        ask: acts.ask(treaty, version).leading,
        carryOut: acts.activate(treaty, version),
      ),
      _ => null,
    };
  }
}

/// The text a version was read in, and what is to be known of it.
List<String> _textOf(Strings strings, Json version) => switch (mapOrNull(version['source'])) {
  null => [strings('legal.crossBorder.treaty.noText')],
  final source => [
    named(source['name']),
    if (source['is_accepted'] != true) strings('legal.crossBorder.treaty.notAccepted'),
  ],
};

/// What the country of residence does about the tax paid abroad, and where that stands.
String? _reliefOf(Strings strings, Json version) => version['relief_method'] == null
    ? null
    : '${strings('legal.crossBorder.treaty.relief.${version['relief_method']}')} '
          '(${strings('legal.crossBorder.treaty.rateLine', {'article': named(version['relief_article'])})})';

/// A version as it was read: its text, each rate with its terms, the relief and what was noted.
class _Version extends StatelessWidget {
  const _Version(this.version, {required this.acts});

  final Json version;
  final Widget? acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        SmallWords([
          ..._textOf(strings, version),
          _reliefOf(strings, version),
          named(version['notes']),
        ]),
        for (final rate in rowsOf(version['rates']))
          EntryRow(
            name: strings('legal.crossBorder.payment.${rate['payment_kind']}'),
            about: termsOfRate(strings, rate),
            figureText: percentText(rate['rate_percent']),
          ),
        ?acts,
      ],
    );
  }
}
