import 'dart:async';
import 'dart:convert';

import 'package:http/http.dart' as http;

/// The server could not be reached or did not answer properly: keep the data and try again later.
class NetworkException implements Exception {
  const NetworkException(this.message);

  final String message;

  @override
  String toString() => message;
}

/// The server answered and refused the request.
class ApiException implements Exception {
  const ApiException(this.statusCode, this.message);

  final int statusCode;
  final String message;

  bool get isUnauthenticated => statusCode == 401;

  @override
  String toString() => message;
}

/// Turn what the officer typed into a base address.
///
/// Passwords and guest names must not travel unencrypted over the internet, so plain http is
/// accepted only for addresses inside the local network.
Uri parseServerAddress(String input) {
  var text = input.trim().replaceAll(RegExp(r'/+$'), '');

  if (text.isEmpty) {
    throw const FormatException('Isi alamat server.');
  }

  final hasScheme = text.contains('://');
  final parsed = Uri.tryParse(hasScheme ? text : 'http://$text');

  if (parsed == null ||
      parsed.host.isEmpty ||
      !const ['http', 'https'].contains(parsed.scheme)) {
    throw const FormatException('Alamat server tidak valid.');
  }

  final isLocal = isLocalHost(parsed.host);

  if (!hasScheme) {
    return isLocal ? parsed : Uri.parse('https://$text');
  }

  if (parsed.scheme == 'http' && !isLocal) {
    throw const FormatException('Server di internet harus memakai https://');
  }

  return parsed;
}

bool isLocalHost(String host) {
  if (host == 'localhost' || host.endsWith('.local')) {
    return true;
  }

  final match = RegExp(r'^(\d{1,3})\.(\d{1,3})\.\d{1,3}\.\d{1,3}$')
      .firstMatch(host);

  if (match == null) {
    return false;
  }

  final first = int.parse(match.group(1)!);
  final second = int.parse(match.group(2)!);

  return first == 10 ||
      first == 127 ||
      (first == 192 && second == 168) ||
      (first == 172 && second >= 16 && second <= 31);
}

class ApiClient {
  ApiClient(this._http);

  final http.Client _http;

  static const _timeout = Duration(seconds: 15);

  Uri? server;
  String? token;

  Future<Map<String, dynamic>> login({
    required String email,
    required String password,
    required String deviceUuid,
    required String deviceName,
  }) => _send('POST', 'login', {
    'email': email,
    'password': password,
    'device_uuid': deviceUuid,
    'device_name': deviceName,
  });

  Future<void> logout() => _send('POST', 'logout', const {});

  Future<List<dynamic>> events() async =>
      (await _send('GET', 'events'))['data'] as List;

  Future<void> assign(int eventId, String task, int? gateId) => _send(
    'POST',
    'events/$eventId/device',
    {'task': task, 'gate_id': gateId},
  );

  Future<Map<String, dynamic>> guests(
    int eventId, {
    String? since,
    int? afterId,
  }) {
    final query = Uri(
      queryParameters: {
        'since': ?since,
        if (afterId != null) 'after_id': '$afterId',
      },
    ).query;

    return _send('GET', 'events/$eventId/guests?$query');
  }

  Future<Map<String, dynamic>> sync(
    int eventId,
    List<Map<String, dynamic>> scans,
    int remaining,
    DateTime now,
  ) => _send('POST', 'events/$eventId/sync', {
    'sent_at': now.toUtc().toIso8601String(),
    'pending_count': remaining,
    'scans': scans,
  });

  Future<Map<String, dynamic>> _send(
    String method,
    String path, [
    Map<String, dynamic>? body,
  ]) async {
    if (server == null) {
      throw const NetworkException('Alamat server belum diisi.');
    }

    final request = http.Request(
      method,
      Uri.parse('$server/api/v1/mobile/$path'),
    )..headers['Accept'] = 'application/json';

    if (token != null) {
      request.headers['Authorization'] = 'Bearer $token';
    }

    if (body != null) {
      request.headers['Content-Type'] = 'application/json';
      request.body = jsonEncode(body);
    }

    final http.Response response;

    try {
      response = await _http
          .send(request)
          .then(http.Response.fromStream)
          .timeout(_timeout);
    } on Exception {
      throw const NetworkException(
        'Server tidak dapat dihubungi. Periksa jaringan dan alamatnya.',
      );
    }

    final Object? decoded;

    try {
      decoded = jsonDecode(utf8.decode(response.bodyBytes));
    } on FormatException {
      // Typically the login page of a public WiFi, or a wrong address.
      throw const NetworkException(
        'Jawaban bukan dari server presensi. Periksa alamat server atau login WiFi.',
      );
    }

    if (decoded is! Map<String, dynamic>) {
      throw const NetworkException('Jawaban server tidak dikenali.');
    }

    if (response.statusCode >= 200 && response.statusCode < 300) {
      return decoded;
    }

    if (response.statusCode == 429 || response.statusCode >= 500) {
      throw NetworkException(
        'Server sedang bermasalah (${response.statusCode}). Akan dicoba lagi.',
      );
    }

    throw ApiException(response.statusCode, switch (response.statusCode) {
      401 => 'Sesi login berakhir. Login ulang untuk mengirim data.',
      403 => 'Akun ini tidak ditugaskan pada event tersebut.',
      404 => 'Alamat atau event tidak ditemukan di server.',
      _ => decoded['message'] as String? ?? 'Permintaan ditolak server.',
    });
  }
}
