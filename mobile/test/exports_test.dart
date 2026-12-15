/// Reports: the records the app reads, and getting a finished file onto the handset.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter/widgets.dart' show Locale;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/core/formats.dart';
import 'package:premier_dashboard/data/downloads.dart';
import 'package:premier_dashboard/data/repositories.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/exports.dart';

void main() {
  group('ExportRecord', () {
    test('a file the reader may no longer fetch says which access it lost', () {
      // The server drops `download_url` and says why. The record stays in the list — the
      // owner ran it — so the row has to explain itself rather than show an empty action.
      final revoked = ExportRecord.from({
        'id': 13,
        'report': 'sales_by_customer',
        'format': 'xlsx',
        'status': 'completed',
        'created_at': '2026-12-13T08:30:00+00:00',
        'download_url': null,
        'revoked': 'company_revoked',
      });

      expect(revoked.revoked, 'company_revoked');
      expect(revoked.downloadToken, isNull);
      expect(revoked.isDownloadable, isFalse);

      // And an ordinary one carries no reason, so the row shows nothing extra.
      final ordinary = ExportRecord.from({
        'id': 14,
        'report': 'sales_by_customer',
        'format': 'csv',
        'status': 'completed',
        'created_at': '2026-12-13T08:30:00+00:00',
        'download_url': 'https://dashboard.example.com/api/v1/exports/download/tok',
      });

      expect(ordinary.revoked, isNull);
      expect(ordinary.isDownloadable, isTrue);
    });

    test('takes the token out of the download URL rather than the URL itself', () {
      final export = ExportRecord.from({
        'id': 12,
        'report': 'sales_by_customer',
        'format': 'xlsx',
        'status': 'completed',
        'row_count': 1840,
        'file_size': 241664,
        'expires_at': DateTime.now().toUtc().add(const Duration(hours: 40)).toIso8601String(),
        'created_at': '2026-12-13T08:30:00+00:00',
        'download_url': 'https://dashboard.example.com/api/v1/exports/download/abc123token',
      });

      expect(export.downloadToken, 'abc123token');
      expect(export.isDownloadable, isTrue);
      expect(export.filename, 'sales_by_customer-2026-12-13.xlsx');
      // The app rebuilds the request against its own server: a bearer token must not be
      // sent to whatever host the server happened to put in APP_URL.
      expect(ExportsRepository.downloadPath(export), '/exports/download/abc123token');
    });

    test('an expired file is not downloadable, whatever its status says', () {
      final export = ExportRecord.from({
        'id': 13,
        'report': 'invoices',
        'format': 'csv',
        'status': 'completed',
        'expires_at': '2026-01-01T00:00:00+00:00',
        'download_url': 'https://dashboard.example.test/api/v1/exports/download/stale',
      });

      expect(export.hasExpired, isTrue);
      expect(export.isDownloadable, isFalse);
    });

    test('a queued run has no file and says it is running', () {
      final export = ExportRecord.from({
        'id': 14,
        'report': 'invoices',
        'format': 'pdf',
        'status': 'queued',
        'download_url': null,
      });

      expect(export.isRunning, isTrue);
      expect(export.isDownloadable, isFalse);
      expect(export.downloadToken, isNull);
    });

    test('a failed run carries its reason', () {
      final export = ExportRecord.from({
        'id': 15,
        'report': 'invoices',
        'format': 'csv',
        'status': 'failed',
        'error': 'The report exceeded the row limit.',
      });

      expect(export.hasFailed, isTrue);
      expect(export.error, 'The report exceeded the row limit.');
    });
  });

  group('Downloads', () {
    late Directory root;

    setUp(() => root = Directory.systemTemp.createTempSync('premier-exports-test'));
    tearDown(() => root.deleteSync(recursive: true));

    Downloads downloads(http.Client client) => Downloads(
      ApiClient(
        baseUrl: 'https://dashboard.example.test/api/v1',
        readToken: () async => 'token-abc',
        inner: client,
      ),
      directory: () async => root,
    );

    test('writes the file a chunk at a time and reports progress as it goes', () async {
      // Ten chunks, so a single-shot write would be visible: the progress callback has to
      // fire more than once, which it can only do if the bytes are written as they arrive.
      final chunks = [for (var i = 0; i < 10; i++) utf8.encode('row-$i,1234.567\n')];
      final total = chunks.fold<int>(0, (sum, chunk) => sum + chunk.length);
      late http.BaseRequest seen;

      final client = MockClient.streaming((request, body) async {
        seen = request;
        return http.StreamedResponse(
          Stream.fromIterable(chunks),
          200,
          contentLength: total,
          headers: {
            'content-type': 'text/csv; charset=utf-8',
            'content-disposition': 'attachment; filename="sales-2026-12-13.csv"',
          },
        );
      });

      final progress = <(int, int?)>[];
      final file = await downloads(client).fetch(
        '/exports/download/abc123token',
        filename: 'sales_by_customer-2026-12-13.csv',
        onProgress: (written, size) => progress.add((written, size)),
      );

      expect(await file.length(), total);
      expect(await file.readAsString(), utf8.decode(chunks.expand((c) => c).toList()));
      expect(progress, hasLength(10));
      expect(progress.last, (total, total));
      // The token travels in a header, never in the URL, so nothing leaving through the
      // share sheet can carry it.
      expect(seen.headers['Authorization'], 'Bearer token-abc');
      expect(
        seen.url.toString(),
        'https://dashboard.example.test/api/v1/exports/download/abc123token',
      );
    });

    test('an expired link throws the reason and leaves no half file behind', () async {
      final client = MockClient.streaming(
        (request, body) async => http.StreamedResponse(
          Stream.value(utf8.encode('{"error":"expired","message":"This download has expired."}')),
          410,
          headers: {'content-type': 'application/json'},
        ),
      );

      await expectLater(
        downloads(client).fetch('/exports/download/stale', filename: 'invoices.csv'),
        throwsA(isA<ApiException>().having((e) => e.code, 'code', 'expired')),
      );

      final folder = Directory('${root.path}/exports');
      expect(folder.existsSync() && folder.listSync().isNotEmpty, isFalse);
    });

    test('a name the server sent cannot climb out of the exports folder', () async {
      final client = MockClient.streaming(
        (request, body) async => http.StreamedResponse(Stream.value(utf8.encode('x')), 200),
      );

      final file = await downloads(client).fetch(
        '/exports/download/abc',
        // A filename is not a path, and Content-Disposition is a header the app does not
        // write. This must land inside the exports folder whatever it says.
        filename: '../../../Library/Preferences/owned.csv',
      );

      // The separators are gone, so what is left is one filename inside the exports folder
      // rather than a path that walks out of it.
      expect(file.parent.path, '${root.path}/exports');
      expect(file.uri.pathSegments.last, isNot(contains('/')));
      expect(file.absolute.path.startsWith('${root.path}/exports/'), isTrue);
    });

    test('clearing takes every downloaded file with it', () async {
      final client = MockClient.streaming(
        (request, body) async => http.StreamedResponse(Stream.value(utf8.encode('x')), 200),
      );
      final service = downloads(client);

      await service.fetch('/exports/download/abc', filename: 'a.csv');
      expect(Directory('${root.path}/exports').listSync(), hasLength(1));

      await service.clear();

      // A download is a snapshot of figures somebody was entitled to at the time; the next
      // person holding the handset may not be.
      expect(Directory('${root.path}/exports').existsSync(), isFalse);
    });
  });

  group('the reports catalogue', () {
    test('reads what this role may run, and its own history', () async {
      final client = MockClient(
        (request) async => http.Response(
          jsonEncode({
            'data': {
              'reports': [
                {
                  'key': 'sales_by_customer',
                  'name': 'Sales by customer',
                  'name_ar': 'المبيعات حسب العميل',
                  'description': 'Revenue per customer over the period.',
                  'formats': ['csv', 'xlsx', 'pdf'],
                  'includes_sensitive_columns': false,
                },
              ],
              'recent': [
                {
                  'id': 9,
                  'report': 'sales_by_customer',
                  'format': 'csv',
                  'status': 'completed',
                  'download_url': 'https://x.test/api/v1/exports/download/t1',
                },
              ],
            },
            'meta': {'retention_hours': 48},
          }),
          200,
          headers: {'content-type': 'application/json'},
        ),
      );

      final catalogue = await ExportsRepository(
        ApiClient(baseUrl: 'https://x.test/api/v1', readToken: () async => 't', inner: client),
      ).catalogue();

      expect(catalogue.reports, hasLength(1));
      expect(catalogue.reports.single.formats, ['csv', 'xlsx', 'pdf']);
      // Arabic is the default language of this app, so a report has to be able to name
      // itself in it.
      expect(catalogue.reports.single.title(true), 'المبيعات حسب العميل');
      expect(catalogue.reports.single.title(false), 'Sales by customer');
      expect(catalogue.reports.single.includesSensitiveColumns, isFalse);
      expect(catalogue.recent.single.downloadToken, 't1');
      expect(catalogue.retentionHours, 48);
    });
  });

  group('file sizes', () {
    final en = Formats('en');

    test('are read in the unit a person reads, never in bytes past a kilobyte', () {
      expect(en.fileSize(null), '—');
      expect(en.fileSize(0), '0 B');
      expect(en.fileSize(900), '900 B');
      expect(en.fileSize(2048), '2 KB');
      expect(en.fileSize(241664), '236 KB');
      expect(en.fileSize(1954490), '1.9 MB');
    });

    test('are written the same way as every other count in the app', () {
      // Whatever digits `count` uses, a file size uses them too: a size and a row count
      // beside each other in the same row must not be written in two different scripts.
      expect(Formats('ar').fileSize(2048), '${Formats('ar').count(2)} KB');
      expect(en.fileSize(241664), '${en.count(236)} KB');
    });
  });

  group('labels', () {
    for (final locale in ['ar', 'en']) {
      test('every reports label exists in $locale', () {
        final strings = Strings(Locale(locale));
        for (final key in [
          'nav.exports',
          'exports.title',
          'exports.history',
          'exports.noRuns',
          'exports.retention',
          'exports.periodNote',
          'exports.started',
          'exports.starting',
          'exports.share',
          'exports.rows',
          'exports.expired',
          'exports.sensitiveWithheld',
          'exports.status.queued',
          'exports.status.running',
          'exports.status.completed',
          'exports.status.failed',
        ]) {
          expect(strings(key), isNot(key), reason: '$key has no $locale label');
        }
      });
    }
  });
}
