/// One treaty: its versions, what each says for each kind of payment, how far it has come, and the
/// step it waits for. A rate is used only while its version is in force.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart';
import 'compliance_pieces.dart' show StateChip;
import 'dated_records.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'treaty_acts.dart';

/// The version a treaty is known by: the one in force, or else the one nearest to it.
Json? standingVersion(Json treaty) {
  final versions = rowsOf(treaty['versions']);

  return versions.where((version) => version['state'] == 'active').firstOrNull ??
      versions.firstOrNull;
}

class TreatyScreen extends StatelessWidget {
  const TreatyScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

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
      regions: (context, treaty, _) => _regions(context, treaty),
    );
  }

  List<Widget> _regions(BuildContext context, Json treaty) {
    final strings = Strings.of(context);
    final acts = TreatyActs(context, auth);
    final versions = rowsOf(treaty['versions']);

    return [
      RecordHead(
        title: titleOf(strings, treaty) ?? '',
        lines: [
          together(strings, [
            for (final country in rowsOf(treaty['countries'])) nameOf(strings, country),
          ]),
        ],
      ),
      if (versions.isEmpty) Card(child: NothingYet(strings('legal.crossBorder.treaty.noVersion'))),
      for (final version in versions) _version(context, treaty, version, acts),
      if (auth.may('legal.manage_jurisdictions')) ActRow([acts.draft(treaty)]),
    ];
  }

  Widget _version(BuildContext context, Json treaty, Json version, TreatyActs acts) {
    final strings = Strings.of(context);
    final mayWrite = auth.may('legal.manage_jurisdictions');
    final mayApprove = auth.may('legal.approve_rules');
    final source = mapOrNull(version['source']);
    String said(String key, [Map<String, Object?> args = const {}]) =>
        strings('legal.crossBorder.treaty.$key', args);

    return Panel(
      title: named(version['version_label']),
      rows: [
        PanelRow(
          children: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: StateChip(
                strings('legal.crossBorder.treaty.versionState.${version['state']}'),
                versionSignal(version['state']),
              ),
            ),
            for (final line in [
              periodOf(context, version),
              source == null ? said('noText') : named(source['name']),
              if (source != null && source['is_accepted'] != true) said('notAccepted'),
              if (version['relief_method'] != null)
                '${strings('legal.crossBorder.treaty.relief.${version['relief_method']}')} (${said('rateLine', {'article': named(version['relief_article'])})})',
              named(version['notes']),
            ])
              if (line.isNotEmpty) ProseText(line, style: Theme.of(context).textTheme.bodyMedium),
          ],
        ),
        if (rowsOf(version['rates']) case final rates when rates.isNotEmpty)
          PanelRow(
            children: [
              for (final rate in rates)
                Fact(
                  strings('legal.crossBorder.payment.${rate['payment_kind']}'),
                  percentText(rate['rate_percent']) ?? '',
                  note: together(strings, [
                    said('rateLine', {'article': named(rate['article'])}),
                    if (rate['minimum_shareholding_percent'] != null)
                      said('ifHeld', {'share': percentText(rate['minimum_shareholding_percent'])}),
                    if (rate['requires_beneficial_owner'] == true) said('ifOwn'),
                    named(rate['condition_note']),
                  ]),
                ),
            ],
          ),
      ],
      foot: switch (version['state']) {
        'draft' when mayWrite => ActRow([
          acts.verify(treaty, version),
          acts.change(treaty, version),
        ]),
        'verified' when mayWrite || mayApprove => ApprovalStep(
          auth: auth,
          filters: filters,
          approval: mapOrNull(version['approval']),
          may: version['approval'] == null ? mayWrite : mayApprove,
          ask: acts.ask(treaty, version),
          carryOut: acts.activate(treaty, version),
        ),
        'active' when mayApprove => ActRow([acts.withdraw(treaty, version)]),
        _ => null,
      },
    );
  }
}
