/// Getting a file from the server onto the handset, a chunk at a time.
///
/// Nothing here holds a whole file. The bytes go from the socket into a sink and onto disk
/// as they arrive, which is the only safe way to move an export of a year of invoices on a
/// device the operating system is free to kill for using too much memory.
///
/// Files land in a directory of their own under the app's *cache* directory, so a stale
/// download can be cleared without touching anything else the app keeps — and so that an
/// export never reaches a backup.
///
/// Not the documents directory, which is where this used to write (FLU-08). On iOS every
/// path outside `Library/Caches` and `tmp` is copied into the owner's iCloud and iTunes
/// backups, so an export of a year of invoices left the handset by a route nobody asked
/// for. (`UIFileSharingEnabled` and `LSSupportsOpeningDocumentsInPlace` are both absent
/// from Info.plist, so it was never visible in the Files app; the backup was the exposure.)
/// The cache directory is private to the app on both platforms, excluded from iOS backups,
/// and the operating system may reclaim it — which is the right trade for a snapshot of
/// figures that can always be fetched again.
library;

import 'dart:async';
import 'dart:io';

import 'package:path_provider/path_provider.dart';

import '../core/api_client.dart';

typedef DirectoryLookup = Future<Directory> Function();

class Downloads {
  Downloads(this._api, {DirectoryLookup? directory}) : _directory = directory ?? _appDirectory;

  final ApiClient _api;
  final DirectoryLookup _directory;

  static Future<Directory> _appDirectory() => getApplicationCacheDirectory();

  /// Streams [path] into a file named [filename] and returns it. Without a name it goes by the one
  /// the server gave it.
  ///
  /// [onProgress] is called with the bytes written so far and the total when the server
  /// stated one — it is null often enough that a progress bar has to cope without it.
  ///
  /// A failed download leaves nothing behind: the part-written file is deleted, because a
  /// truncated workbook that opens to half a year of invoices is worse than no file at all.
  Future<File> fetch(
    String path, {
    String? filename,
    void Function(int written, int? total)? onProgress,
  }) async {
    final handle = await _api.openDownload(path);
    final file = await _file(filename ?? handle.filename ?? '');
    final sink = file.openWrite();
    var written = 0;

    try {
      await for (final chunk in handle.bytes) {
        sink.add(chunk);
        written += chunk.length;
        onProgress?.call(written, handle.length);
      }
      await sink.flush();
      await sink.close();
    } catch (error) {
      // close() can itself throw on a broken sink; the file still has to go.
      try {
        await sink.close();
      } catch (_) {}
      if (await file.exists()) await file.delete();
      if (error is ApiException) rethrow;
      throw ApiException(status: 0, code: 'write_failed', message: '$error');
    }

    return file;
  }

  /// Keeps [content], which the app has already, as a file named [filename]. It lies with what was
  /// fetched and is cleared with it.
  Future<File> keep(String content, String filename) async =>
      (await _file(filename)).writeAsString(content, flush: true);

  Future<File> _file(String name) async {
    final folder = Directory('${(await _directory()).path}/exports');
    await folder.create(recursive: true);

    return File('${folder.path}/${_safe(name)}');
  }

  /// Removes every file fetched so far. Called when the session ends: an export is a
  /// snapshot of figures somebody was entitled to at the time, and the next person to hold
  /// the handset may not be.
  Future<void> clear() async {
    final folder = Directory('${(await _directory()).path}/exports');
    if (await folder.exists()) await folder.delete(recursive: true);
  }

  /// A filename safe to write: no separators, no leading dots, nothing empty.
  ///
  /// The name comes from the server, by way of Content-Disposition, and a name is not a path.
  /// `../../../Library/Preferences/x.csv` is a legal header value.
  static String _safe(String name) {
    final cleaned = name.replaceAll(RegExp(r'[^A-Za-z0-9._؀-ۿ -]'), '_');
    final trimmed = cleaned.replaceAll(RegExp(r'^\.+'), '').trim();
    return trimmed.isEmpty ? 'export' : trimmed;
  }
}
