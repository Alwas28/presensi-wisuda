enum ScanTask {
  arrival('arrival', 'Kedatangan'),
  consumption('consumption', 'Konsumsi');

  const ScanTask(this.value, this.label);

  final String value;
  final String label;

  static ScanTask parse(String value) =>
      values.firstWhere((t) => t.value == value);
}

enum ScanAction {
  checkIn('in', 'Masuk'),
  checkOut('out', 'Keluar'),
  consumption('consumption', 'Konsumsi');

  const ScanAction(this.value, this.label);

  final String value;
  final String label;

  static ScanAction parse(String value) =>
      values.firstWhere((a) => a.value == value);
}

enum Presence {
  notArrived('not_arrived', 'Belum hadir'),
  inside('inside', 'Di dalam'),
  outside('outside', 'Izin keluar');

  const Presence(this.value, this.label);

  final String value;
  final String label;

  static Presence parse(String value) =>
      values.firstWhere((p) => p.value == value, orElse: () => notArrived);
}

DateTime? parseTime(Object? value) =>
    value == null ? null : DateTime.parse(value as String);

Duration _parseOffset(String timestamp) {
  final match = RegExp(r'([+-])(\d{2}):(\d{2})$').firstMatch(timestamp);

  if (match == null) {
    return Duration.zero;
  }

  final offset = Duration(
    hours: int.parse(match.group(2)!),
    minutes: int.parse(match.group(3)!),
  );

  return match.group(1) == '-' ? -offset : offset;
}

String _formatWithOffset(DateTime time, Duration offset) {
  final local = time.toUtc().add(offset).toIso8601String().replaceAll('Z', '');
  final minutes = offset.inMinutes.abs();
  final hh = (minutes ~/ 60).toString().padLeft(2, '0');
  final mm = (minutes % 60).toString().padLeft(2, '0');

  return '$local${offset.isNegative ? '-' : '+'}$hh:$mm';
}

class Gate {
  const Gate({required this.id, required this.name});

  factory Gate.fromJson(Map<String, dynamic> json) =>
      Gate(id: json['id'] as int, name: json['name'] as String);

  final int id;
  final String name;

  Map<String, dynamic> toJson() => {'id': id, 'name': name};
}

class EventInfo {
  const EventInfo({
    required this.id,
    required this.name,
    required this.venue,
    required this.startsAt,
    required this.utcOffset,
    required this.status,
    required this.allowReentry,
    required this.maxConsumption,
    this.namedAttendees = false,
    required this.invitationsCount,
    required this.gates,
  });

  factory EventInfo.fromJson(Map<String, dynamic> json) => EventInfo(
    id: json['id'] as int,
    name: json['name'] as String,
    venue: json['venue'] as String?,
    startsAt: DateTime.parse(json['starts_at'] as String),
    utcOffset: _parseOffset(json['starts_at'] as String),
    status: json['status'] as String,
    allowReentry: json['allow_reentry'] as bool,
    maxConsumption: json['max_consumption_per_invitation'] as int,
    namedAttendees: json['named_attendees'] as bool? ?? false,
    invitationsCount: json['invitations_count'] as int? ?? 0,
    gates: [
      for (final gate in json['gates'] as List)
        Gate.fromJson(gate as Map<String, dynamic>),
    ],
  );

  final int id;
  final String name;
  final String? venue;
  final DateTime startsAt;

  /// Time zone of the server, taken from its timestamps.
  final Duration utcOffset;
  final String status;
  final bool allowReentry;
  final int maxConsumption;

  /// False for graduations: the officer only picks how many people came, not who.
  final bool namedAttendees;
  final int invitationsCount;
  final List<Gate> gates;

  bool get isActive => status == 'active';

  Map<String, dynamic> toJson() => {
    'id': id,
    'name': name,
    'venue': venue,
    'starts_at': _formatWithOffset(startsAt, utcOffset),
    'status': status,
    'allow_reentry': allowReentry,
    'max_consumption_per_invitation': maxConsumption,
    'named_attendees': namedAttendees,
    'invitations_count': invitationsCount,
    'gates': [for (final gate in gates) gate.toJson()],
  };
}

class Attendee {
  const Attendee({
    required this.id,
    required this.name,
    required this.relationship,
    required this.presence,
    required this.firstCheckedInAt,
    required this.lastMovementAt,
    required this.consumptionTakenAt,
  });

  /// The server JSON and the local table use the same column names.
  factory Attendee.fromMap(Map<String, dynamic> map) => Attendee(
    id: map['id'] as int,
    name: map['name'] as String,
    relationship: map['relationship'] as String?,
    presence: Presence.parse(map['presence'] as String),
    firstCheckedInAt: parseTime(map['first_checked_in_at']),
    lastMovementAt: parseTime(map['last_movement_at']),
    consumptionTakenAt: parseTime(map['consumption_taken_at']),
  );

  final int id;
  final String name;
  final String? relationship;
  final Presence presence;
  final DateTime? firstCheckedInAt;
  final DateTime? lastMovementAt;
  final DateTime? consumptionTakenAt;
}

class Invitation {
  const Invitation({
    required this.id,
    required this.code,
    required this.status,
    required this.expiresAt,
    required this.name,
    required this.nim,
    required this.category,
    required this.attendees,
  });

  final int id;
  final String code;
  final String status;
  final DateTime? expiresAt;
  final String name;
  final String? nim;
  final String? category;
  final List<Attendee> attendees;

  /// NIM is printed on the sticker; guests without one have the code there instead.
  String get idLabel => nim == null ? 'Kode $code' : 'NIM $nim';
}

/// A scan made on this phone. [status] is `pending` until the server has answered.
class ScanRecord {
  const ScanRecord({
    required this.id,
    required this.action,
    required this.invitationId,
    required this.guestName,
    required this.attendeeIds,
    required this.attendeeNames,
    required this.scannedAt,
    required this.status,
    required this.message,
    required this.needsAttention,
  });

  final String id;
  final ScanAction action;
  final int invitationId;
  final String guestName;
  final List<int> attendeeIds;
  final List<String> attendeeNames;
  final DateTime scannedAt;
  final String status;
  final String? message;
  final bool needsAttention;

  bool get isPending => status == 'pending';

  Map<String, dynamic> toPayload() => {
    'id': id,
    'action': action.value,
    'invitation_id': invitationId,
    'attendee_ids': attendeeIds,
    'scanned_at': scannedAt.toUtc().toIso8601String(),
  };
}

class LocalStats {
  const LocalStats({
    this.invitations = 0,
    this.people = 0,
    this.present = 0,
    this.invitationsPresent = 0,
    this.consumption = 0,
    this.consumptionQuota = 0,
    this.pending = 0,
    this.attention = 0,
    this.scans = 0,
    this.synced = 0,
    this.refused = 0,
    this.peopleIn = 0,
    this.peopleOut = 0,
    this.packages = 0,
  });

  /// Whole event, as far as this phone knows.
  final int invitations;
  final int people;
  final int present;
  final int invitationsPresent;
  final int consumption;
  final int consumptionQuota;

  /// Scans made on this phone.
  final int pending;
  final int attention;
  final int scans;
  final int synced;
  final int refused;
  final int peopleIn;
  final int peopleOut;
  final int packages;
}

/// Filter for the downloaded guest list.
enum GuestFilter {
  all('Semua'),
  done('Sudah'),
  waiting('Belum');

  const GuestFilter(this.label);

  final String label;
}

/// People in an invitation, written for the officer: names when they were recorded,
/// otherwise just the number ("2 orang").
String describePeople(
  String guestName,
  List<String> names, {
  String unit = 'orang',
  bool withGuest = true,
}) {
  final isUnnamed = names.every((name) => name == guestName);

  if (!isUnnamed) {
    return names.join(', ');
  }

  return withGuest
      ? '$guestName · ${names.length} $unit'
      : '${names.length} $unit';
}
