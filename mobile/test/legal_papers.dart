/// Papers, and what a page about them asks for, in the shapes the server sends. Everything in them
/// is invented. The web's are in `resources/js/testing/legalPapers.mjs`.
library;

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/data/file_source.dart';

import 'legal_screen.dart';

typedef Json = Map<String, dynamic>;

extension Reading on LegalScreen {
  /// The last request of this path.
  Asked last(String path) => asked.lastWhere((one) => one.path == path);

  /// These lines, one under the other and with nothing between them.
  bool reads(List<String> words) => [
    for (var i = 0; i + words.length <= lines.length; i++)
      [for (var j = 0; j < words.length; j++) lines[i + j].contains(words[j])].every((yes) => yes),
  ].contains(true);
}

/// Stands in for the phone's files and its camera.
class HeldFiles extends FileSource {
  HeldFiles(this.next);

  ChosenFile? next;
  List<String> offered = const [];

  @override
  Future<ChosenFile?> choose(List<String> extensions) async {
    offered = extensions;

    return next;
  }

  @override
  bool get hasCamera => true;

  @override
  Future<ChosenFile?> photograph() async => next;
}

/// Whatever the page asks this phone for, it is given [file].
HeldFiles handsOver(ChosenFile? file) {
  final files = HeldFiles(file);
  FileSource.instance = files;
  addTearDown(() => FileSource.instance = const FileSource());

  return files;
}

/// A file of this name on this machine, gone when the test is.
File fileHere(String name) {
  final folder = Directory.systemTemp.createTempSync('papers');
  addTearDown(() {
    if (folder.existsSync()) folder.deleteSync(recursive: true);
  });

  return File('${folder.path}/$name')..writeAsStringSync('%PDF-1.4 invented');
}

Json both(String en, String ar) => {'en': en, 'ar': ar};

final _documentWords = {
  'data': {
    'categories': ['commercial_licence', 'contract', 'audit_report', 'unclassified'],
    'category_labels': {
      'commercial_licence': both('Commercial licence', 'رخصة تجارية'),
      'contract': both('Contract', 'عقد'),
      'audit_report': both('Audit report', 'تقرير تدقيق'),
      'unclassified': both('Unclassified', 'غير مصنَّف'),
      'government_correspondence': both('Government correspondence', 'مراسلة حكومية'),
    },
    'expirable_categories': ['commercial_licence'],
    'may_end_categories': ['commercial_licence', 'contract', 'unclassified'],
    'sensitive_categories': ['contract'],
    'states': ['active', 'superseded', 'retired'],
    'expiry_positions': ['lapsed', 'lapsing', 'current', 'unknown'],
    'default_expiry_window_days': 60,
    'clause_labels': {
      'auto_renewal': both('Automatic renewal', 'تجديد تلقائي'),
      'penalty': both('Penalty', 'شرط جزائي'),
      'termination': both('Termination', 'إنهاء العقد'),
    },
    'risky_clauses': ['penalty'],
    'link_kinds': ['obligation', 'correspondence'],
    'accepted_extensions': ['pdf', 'png', 'jpg'],
    'max_bytes': 10485760,
  },
};

const authority = {
  'id': 2,
  'jurisdiction_id': 1,
  'name': 'Example Commercial Registry',
  'name_ar': 'السجل التجاري المثال',
};
const place = {'id': 1, 'name': 'Kuwait', 'name_ar': 'الكويت'};

/// Days nobody can count yet.
final uncounted = unavailable('not_yet_measured', 'Awaiting review.', 'بانتظار المراجعة.');

/// Where a paper stands in time: `ends('2027-01-31', 40)`, `ends('2026-12-10', -12)`, or `ends()`.
Json ends([String? on, int? days, Json over = const {}]) => {
  'expires_on': on,
  'window_days': 60,
  'provenance': on == null ? null : 'verified',
  'proposed': false,
  'renewal_obligation': null,
  'position': switch (days) {
    null => 'unknown',
    < 0 => 'lapsed',
    <= 60 => 'lapsing',
    _ => 'current',
  },
  'days_remaining': days == null ? uncounted : {'state': 'ok', 'value': '$days'},
  'note': '',
  'note_ar': '',
  ...over,
};

/// A row of the register.
Json paperRow([Json over = const {}]) => {
  'id': 1,
  'legal_entity_id': 1,
  'jurisdiction_id': 1,
  'authority_id': 2,
  'classification': 'commercial_licence',
  'classification_is_suggested': false,
  'title': 'Trade licence',
  'title_ar': 'الرخصة التجارية',
  'reference': 'EX-1234567',
  'masked': false,
  'issued_on': '2026-01-31',
  'expires_on': '2027-01-31',
  'expiry_provenance': 'verified',
  'expiry_is_authoritative': true,
  'version': 1,
  'supersedes_id': null,
  'superseded_by_id': null,
  'state': 'active',
  'legal_hold': false,
  'legal_hold_reason': null,
  'legal_hold_reason_withheld': false,
  'legal_hold_at': null,
  'retain_until': null,
  'removal_waits_for': null,
  'bytes_discarded_at': null,
  'bytes_available': true,
  'may_download': true,
  'sha256': 'ab' * 32,
  'original_name': 'licence.pdf',
  'bytes': 1400000,
  'extraction_state': 'extracted',
  'scan_state': 'not_scanned',
  'encrypted_at_rest': true,
  'content_flags': <String>[],
  'jurisdiction': place,
  'authority': authority,
  'expiry': ends('2027-01-31', 40),
  'to_check': 0,
  ...over,
};

/// The register's answer.
Json papers(List<Json> rows, {Json summary = const {}, Json meta = const {}}) => {
  'data': rows,
  'meta': {
    'legal_entity_id': 1,
    'total': rows.length,
    'per_page': 25,
    'current_page': 1,
    'last_page': 1,
    'withheld_count': 0,
    'not_searched_count': 0,
    'without_words_count': 0,
    'parties_visible': true,
    'summary': {
      'total': rows.length,
      'current': rows.length,
      'lapsed': 0,
      'lapsing': 0,
      'awaiting_review': 0,
      'on_hold': 0,
      ...summary,
    },
    ...meta,
  },
};

const _reading = {
  'version': 1,
  'state': 'extracted',
  'failure': null,
  'reader': 'pdf',
  'reader_version': '2',
  'recogniser': null,
  'recogniser_version': null,
  'pages': 1,
  'characters': 172,
  'truncated': false,
  'read_at': '2026-12-22T09:00:00+00:00',
};

/// One thing read off a paper.
Json readValue([Json over = const {}]) => {
  'id': 5,
  'key': 'document_identifier',
  'kind': 'licence',
  'value': {'number': 'EX-1234567'},
  'value_sha256': '5a' * 32,
  'masked': false,
  'state': 'proposed',
  'confidence': '0.9000',
  'extraction_version': 1,
  'quote': 'Licence No: EX-1234567',
  'quote_withheld': false,
  'cited_page': 1,
  'cited_line': 2,
  'cited_section': null,
  'decided_by': null,
  'decided_at': null,
  'rejection_reason': null,
  ...over,
};

/// One clause a paper was searched for.
Json readClause([Json over = const {}]) => {
  'id': 8,
  'clause': 'auto_renewal',
  'risky': false,
  'found': true,
  'stated_on': '2027-07-10',
  'stated_days': 90,
  'review_state': 'proposed',
  'review_note': null,
  'reviewed_by': null,
  'reviewed_at': null,
  'extraction_version': 1,
  'legal_obligation_id': null,
  'obligation_due_on': null,
  'quote': 'This Agreement renews unless either party gives 90 days notice.',
  'quote_withheld': false,
  'cited_page': 1,
  'cited_line': 8,
  'cited_section': '1.2',
  ...over,
};

/// One paper as its own page gets it. `file: null` is a paper recorded without one.
Json paper([Json over = const {}]) => {
  'data': {
    ...paperRow(),
    'legal_hold_by': null,
    'retirement': null,
    'past_holds': <Json>[],
    'renewal': null,
    'version_chain': [
      {
        'id': 1,
        'version': 1,
        'state': 'active',
        'recorded_at': '2026-12-22T09:00:00+00:00',
        'superseded_at': null,
      },
    ],
    'readings': [_reading],
    'values': <Json>[],
    'clauses': <Json>[],
    'clauses_looked_for': <String>[],
    'links': <Json>[],
    'relied_on_for': {'entries': <Json>[], 'withheld': 0},
    'same_file_as': <Json>[],
    'access_history': <Json>[],
    ...over,
    'file': over.containsKey('file') && over['file'] == null
        ? null
        : {
            'state': 'extracted',
            'readable': true,
            'sentence': 'The text was read.',
            'warnings': <String>[],
            'scan': {
              'state': 'not_scanned',
              'engine': null,
              'at': null,
              'sentence': 'This file was not scanned for malware.',
            },
            ...?over['file'] as Json?,
          },
  },
};

/// What every page about papers asks for besides its own.
final aroundPapers = <String, Object>{
  '/legal/document-vocabulary': _documentWords,
  '/legal/authorities': {
    'data': [authority],
  },
  '/legal/jurisdictions': {
    'data': [
      {...place, 'code': 'KW', 'level': 'country'},
    ],
  },
};
