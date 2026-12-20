import 'dart:convert';

import 'package:sqflite/sqflite.dart';
import 'package:uuid/uuid.dart';

import 'models.dart';
import 'scan_rules.dart';

/// Thrown when the guest changed between showing the choice and confirming it.
class ScanConflict implements Exception {}

/// Guest list and scan queue kept on the phone, so scanning never waits for the network.
class LocalStore {
  LocalStore._(this._db);

  static Future<LocalStore> open(DatabaseFactory factory, String path) async {
    final db = await factory.openDatabase(
      path,
      options: OpenDatabaseOptions(
        version: 2,
        onUpgrade: (db, from, _) async {
          if (from < 2) {
            await db.execute('ALTER TABLE invitations ADD COLUMN nim TEXT');
            // Guests already on the phone have no NIM yet. An old date fetches the whole list
            // next time, while scanning keeps working offline until then.
            await db.update(
              'meta',
              {'value': '2000-01-01T00:00:00Z'},
              where: 'key = ?',
              whereArgs: ['since'],
            );
          }
        },
        onCreate: (db, _) async {
          await db.execute(
            'CREATE TABLE meta (key TEXT PRIMARY KEY, value TEXT NOT NULL)',
          );
          await db.execute('''
            CREATE TABLE invitations (
              id INTEGER PRIMARY KEY, code TEXT NOT NULL, token_hash TEXT NOT NULL,
              status TEXT NOT NULL, expires_at TEXT, name TEXT NOT NULL, category TEXT, nim TEXT
            )''');
          await db.execute(
            'CREATE INDEX invitations_token ON invitations (token_hash)',
          );
          await db.execute(
            'CREATE INDEX invitations_code ON invitations (code)',
          );
          await db.execute('''
            CREATE TABLE attendees (
              id INTEGER PRIMARY KEY, invitation_id INTEGER NOT NULL, position INTEGER NOT NULL,
              name TEXT NOT NULL, relationship TEXT, presence TEXT NOT NULL,
              first_checked_in_at TEXT, last_movement_at TEXT, consumption_taken_at TEXT
            )''');
          await db.execute(
            'CREATE INDEX attendees_invitation ON attendees (invitation_id)',
          );
          await db.execute('''
            CREATE TABLE scans (
              seq INTEGER PRIMARY KEY AUTOINCREMENT, id TEXT NOT NULL UNIQUE, action TEXT NOT NULL,
              invitation_id INTEGER NOT NULL, guest_name TEXT NOT NULL,
              attendee_ids TEXT NOT NULL, attendee_names TEXT NOT NULL, scanned_at TEXT NOT NULL,
              status TEXT NOT NULL DEFAULT 'pending', message TEXT, attention INTEGER NOT NULL DEFAULT 0
            )''');
          await db.execute('CREATE INDEX scans_status ON scans (status)');
        },
      ),
    );

    return LocalStore._(db);
  }

  final Database _db;

  Future<void> close() => _db.close();

  Future<String?> getMeta(String key) async {
    final rows = await _db.query('meta', where: 'key = ?', whereArgs: [key]);

    return rows.isEmpty ? null : rows.first['value'] as String;
  }

  Future<void> setMeta(String key, String? value) async {
    if (value == null) {
      await _db.delete('meta', where: 'key = ?', whereArgs: [key]);
    } else {
      await _db.insert('meta', {
        'key': key,
        'value': value,
      }, conflictAlgorithm: ConflictAlgorithm.replace);
    }
  }

  /// Remove everything about the current event. Only call this when nothing is pending.
  Future<void> clearEvent() => _db.transaction((txn) async {
    await txn.delete('invitations');
    await txn.delete('attendees');
    await txn.delete('scans');
    await txn.delete('meta', where: 'key = ?', whereArgs: ['since']);
  });

  Future<void> saveInvitations(List<dynamic> invitations) =>
      _db.transaction((txn) async {
        final batch = txn.batch();

        for (final raw in invitations) {
          final invitation = raw as Map<String, dynamic>;

          batch.insert('invitations', {
            for (final key in const [
              'id',
              'code',
              'token_hash',
              'status',
              'expires_at',
              'name',
              'category',
              'nim',
            ])
              key: invitation[key],
          }, conflictAlgorithm: ConflictAlgorithm.replace);
          batch.delete(
            'attendees',
            where: 'invitation_id = ?',
            whereArgs: [invitation['id']],
          );

          for (final (position, attendee)
              in (invitation['attendees'] as List).indexed) {
            batch.insert('attendees', {
              ...attendee as Map<String, dynamic>,
              'invitation_id': invitation['id'],
              'position': position,
            }, conflictAlgorithm: ConflictAlgorithm.replace);
          }
        }

        await batch.commit(noResult: true);
        await _reapplyPending(txn);
      });

  /// Called after the last page: drop invitations the server no longer has.
  ///
  /// Returns false when the phone still misses an invitation. The next download then
  /// starts from the beginning instead of fetching changes only.
  Future<bool> finishDownload(List<int> serverIds, String serverTime) =>
      _db.transaction((txn) async {
        final known = serverIds.toSet();
        final batch = txn.batch();
        final missing = {...known};

        for (final row in await txn.query('invitations', columns: ['id'])) {
          missing.remove(row['id']);

          if (!known.contains(row['id'])) {
            batch.delete(
              'invitations',
              where: 'id = ?',
              whereArgs: [row['id']],
            );
            batch.delete(
              'attendees',
              where: 'invitation_id = ?',
              whereArgs: [row['id']],
            );
          }
        }

        if (missing.isEmpty) {
          batch.insert('meta', {
            'key': 'since',
            'value': serverTime,
          }, conflictAlgorithm: ConflictAlgorithm.replace);
        } else {
          batch.delete('meta', where: 'key = ?', whereArgs: ['since']);
        }

        await batch.commit(noResult: true);

        return missing.isEmpty;
      });

  Future<Invitation?> findByCredential(Credential credential) async {
    var rows = await _db.query(
      'invitations',
      where: 'token_hash = ?',
      whereArgs: [credential.tokenHash],
    );

    if (rows.isEmpty && credential.code != null) {
      rows = await _db.query(
        'invitations',
        where: 'code = ?',
        whereArgs: [credential.code],
      );
    }

    return rows.isEmpty ? null : _hydrate(_db, rows.first);
  }

  Future<Invitation?> findById(int id) => _findById(_db, id);

  Future<List<Invitation>> search(String text) async {
    final pattern = '%${text.trim().replaceAll(RegExp('[%_]'), '')}%';
    final rows = await _db.rawQuery(
      '''
      SELECT * FROM invitations
      WHERE name LIKE ?1 OR code LIKE ?1 OR nim LIKE ?1
        OR id IN (SELECT invitation_id FROM attendees WHERE name LIKE ?1)
      ORDER BY name LIMIT 30''',
      [pattern],
    );

    return [for (final row in rows) await _hydrate(_db, row)];
  }

  /// Store the scan and update the guest in one transaction, so a crash cannot leave half of it.
  Future<ScanRecord> record(
    int invitationId,
    ScanAction action,
    Set<int> attendeeIds,
    EventInfo event,
    DateTime now,
  ) => _db.transaction((txn) async {
    final invitation = await _findById(txn, invitationId);

    if (invitation == null || attendeeIds.isEmpty) {
      throw ScanConflict();
    }

    final decision = decide(invitation, action, event, now);
    final selected = decision.eligible
        .where((a) => attendeeIds.contains(a.id))
        .toList();

    if (selected.length != attendeeIds.length ||
        (action == ScanAction.consumption &&
            selected.length > remainingPackages(invitation, event))) {
      throw ScanConflict();
    }

    final record = ScanRecord(
      id: const Uuid().v4(),
      action: action,
      invitationId: invitation.id,
      guestName: invitation.name,
      attendeeIds: [for (final a in selected) a.id],
      attendeeNames: [for (final a in selected) a.name],
      scannedAt: now,
      status: 'pending',
      message: null,
      needsAttention: false,
    );

    await txn.insert('scans', {
      'id': record.id,
      'action': action.value,
      'invitation_id': invitation.id,
      'guest_name': invitation.name,
      'attendee_ids': jsonEncode(record.attendeeIds),
      'attendee_names': jsonEncode(record.attendeeNames),
      'scanned_at': now.toUtc().toIso8601String(),
    });
    await _apply(txn, record);

    return record;
  });

  Future<List<ScanRecord>> pending({int limit = 100}) async => [
    for (final row in await _db.query(
      'scans',
      where: 'status = ?',
      whereArgs: ['pending'],
      orderBy: 'seq',
      limit: limit,
    ))
      _toRecord(row),
  ];

  Future<int> pendingCount() async =>
      Sqflite.firstIntValue(
        await _db.rawQuery(
          "SELECT COUNT(*) FROM scans WHERE status = 'pending'",
        ),
      ) ??
      0;

  Future<List<ScanRecord>> history({int limit = 300}) async => [
    for (final row in await _db.query(
      'scans',
      orderBy: 'seq DESC',
      limit: limit,
    ))
      _toRecord(row),
  ];

  Future<void> saveResults(List<dynamic> results) =>
      _db.transaction((txn) async {
        for (final raw in results) {
          final result = raw as Map<String, dynamic>;
          final hasConflict =
              result['status'] != 'accepted' ||
              (result['duplicates'] as List? ?? const []).isNotEmpty;

          await txn.update(
            'scans',
            {
              'status': result['status'],
              'message': result['message'],
              'attention': hasConflict ? 1 : 0,
            },
            where: 'id = ?',
            whereArgs: [result['id']],
          );
        }
      });

  Future<void> markAttentionSeen() => _db.update('scans', {'attention': 0});

  Future<LocalStats> stats({int maxConsumption = 0}) async {
    final row = (await _db.rawQuery(
      '''
      SELECT
        (SELECT COUNT(*) FROM invitations) AS invitations,
        (SELECT COUNT(*) FROM attendees) AS people,
        (SELECT COUNT(*) FROM attendees WHERE first_checked_in_at IS NOT NULL) AS present,
        (SELECT COUNT(DISTINCT invitation_id) FROM attendees
          WHERE first_checked_in_at IS NOT NULL) AS invitations_present,
        (SELECT COUNT(*) FROM attendees WHERE consumption_taken_at IS NOT NULL) AS consumption,
        (SELECT COALESCE(SUM(MIN(total, ?1)), 0) FROM
          (SELECT COUNT(*) AS total FROM attendees GROUP BY invitation_id)) AS quota,
        (SELECT COUNT(*) FROM scans WHERE status = 'pending') AS pending,
        (SELECT COUNT(*) FROM scans WHERE attention = 1) AS attention,
        (SELECT COUNT(*) FROM scans WHERE status NOT IN ('pending', 'accepted')) AS refused''',
      [maxConsumption],
    )).first;

    var scans = 0;
    var synced = 0;
    final people = {for (final action in ScanAction.values) action: 0};

    for (final scan in await _db.query(
      'scans',
      columns: ['action', 'attendee_ids', 'status'],
    )) {
      scans++;

      if (scan['status'] != 'pending') {
        synced++;
      }

      final action = ScanAction.parse(scan['action'] as String);
      people[action] =
          people[action]! +
          (jsonDecode(scan['attendee_ids'] as String) as List).length;
    }

    return LocalStats(
      invitations: row['invitations'] as int,
      people: row['people'] as int,
      present: row['present'] as int,
      invitationsPresent: row['invitations_present'] as int,
      consumption: row['consumption'] as int,
      consumptionQuota: row['quota'] as int,
      pending: row['pending'] as int,
      attention: row['attention'] as int,
      scans: scans,
      synced: synced,
      refused: row['refused'] as int,
      peopleIn: people[ScanAction.checkIn]!,
      peopleOut: people[ScanAction.checkOut]!,
      packages: people[ScanAction.consumption]!,
    );
  }

  /// One page of the downloaded guest list, sorted by name.
  ///
  /// [filter] looks at arrival or at consumption, depending on the officer's task.
  Future<List<Invitation>> browse({
    String text = '',
    GuestFilter filter = GuestFilter.all,
    ScanTask task = ScanTask.arrival,
    int limit = 50,
    int offset = 0,
  }) async {
    final column = task == ScanTask.consumption
        ? 'consumption_taken_at'
        : 'first_checked_in_at';
    final where = <String>[];
    final args = <Object?>[];
    final search = text.trim().replaceAll(RegExp('[%_]'), '');

    if (search.isNotEmpty) {
      where.add(
        '(name LIKE ? OR code LIKE ? OR nim LIKE ? OR id IN '
        '(SELECT invitation_id FROM attendees WHERE name LIKE ?))',
      );
      args.addAll(List.filled(4, '%$search%'));
    }

    switch (filter) {
      case GuestFilter.all:
        break;
      case GuestFilter.done:
        where.add(
          'id IN (SELECT invitation_id FROM attendees WHERE $column IS NOT NULL)',
        );
      case GuestFilter.waiting:
        where.add(
          'id NOT IN (SELECT invitation_id FROM attendees WHERE $column IS NOT NULL)',
        );
    }

    final rows = await _db.query(
      'invitations',
      where: where.isEmpty ? null : where.join(' AND '),
      whereArgs: args,
      orderBy: 'name COLLATE NOCASE, id',
      limit: limit,
      offset: offset,
    );

    return [for (final row in rows) await _hydrate(_db, row)];
  }

  /// Downloaded data does not contain scans still waiting in the queue, so put them back on top.
  Future<void> _reapplyPending(Transaction txn) async {
    for (final row in await txn.query(
      'scans',
      where: 'status = ?',
      whereArgs: ['pending'],
      orderBy: 'seq',
    )) {
      await _apply(txn, _toRecord(row));
    }
  }

  Future<void> _apply(Transaction txn, ScanRecord scan) async {
    final time = scan.scannedAt.toUtc().toIso8601String();
    final ids = scan.attendeeIds.join(',');

    switch (scan.action) {
      case ScanAction.checkIn:
        await txn.rawUpdate(
          'UPDATE attendees SET presence = ?, last_movement_at = ?, '
          'first_checked_in_at = COALESCE(first_checked_in_at, ?) WHERE id IN ($ids)',
          [Presence.inside.value, time, time],
        );
      case ScanAction.checkOut:
        await txn.rawUpdate(
          'UPDATE attendees SET presence = ?, last_movement_at = ? WHERE id IN ($ids)',
          [Presence.outside.value, time],
        );
      case ScanAction.consumption:
        await txn.rawUpdate(
          'UPDATE attendees SET consumption_taken_at = COALESCE(consumption_taken_at, ?) '
          'WHERE id IN ($ids)',
          [time],
        );
    }
  }

  Future<Invitation?> _findById(DatabaseExecutor db, int id) async {
    final rows = await db.query(
      'invitations',
      where: 'id = ?',
      whereArgs: [id],
    );

    return rows.isEmpty ? null : _hydrate(db, rows.first);
  }

  Future<Invitation> _hydrate(
    DatabaseExecutor db,
    Map<String, Object?> row,
  ) async {
    final attendees = await db.query(
      'attendees',
      where: 'invitation_id = ?',
      whereArgs: [row['id']],
      orderBy: 'position',
    );

    return Invitation(
      id: row['id'] as int,
      code: row['code'] as String,
      status: row['status'] as String,
      expiresAt: parseTime(row['expires_at']),
      name: row['name'] as String,
      nim: row['nim'] as String?,
      category: row['category'] as String?,
      attendees: [for (final attendee in attendees) Attendee.fromMap(attendee)],
    );
  }

  ScanRecord _toRecord(Map<String, Object?> row) => ScanRecord(
    id: row['id'] as String,
    action: ScanAction.parse(row['action'] as String),
    invitationId: row['invitation_id'] as int,
    guestName: row['guest_name'] as String,
    attendeeIds: (jsonDecode(row['attendee_ids'] as String) as List)
        .cast<int>(),
    attendeeNames: (jsonDecode(row['attendee_names'] as String) as List)
        .cast<String>(),
    scannedAt: DateTime.parse(row['scanned_at'] as String),
    status: row['status'] as String,
    message: row['message'] as String?,
    needsAttention: row['attention'] == 1,
  );
}
