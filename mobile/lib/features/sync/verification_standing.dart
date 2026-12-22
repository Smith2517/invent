import 'dart:convert';

/// ¿Sigue VIGENTE en el servidor la verificación que creó una operación SINCRONIZADA?
///
/// La operación se aceptó (eso no cambia: su estado en la sync_queue es definitivo), pero después la web pudo anular
/// esa verificación. Se considera ANULADA si:
///  - el servidor lo confirmó al reenviarla (`verification_status: ANNULLED` junto a ALREADY_PROCESSED), o
///  - la verificación vigente del bien según el servidor (verifications_server, de la última descarga o sincronización)
///    no existe o es otra (su id es distinto: los ids no se reutilizan y una nueva exige anular la anterior).
/// Si no se conoce la verificación vigente (`serverToken` omitido), sólo cuenta la confirmación del servidor.
abstract final class VerificationStanding {
  /// id de la verificación creada por la operación, según la respuesta guardada (directa u ORIGINAL de un reenvío).
  static int? operationVerificationId(String? serverResult) {
    final r = _decode(serverResult);
    if (r == null) {
      return null;
    }
    final id = r['verification_id'] ?? (r['original'] as Map?)?['verification_id'];
    return id is int ? id : int.tryParse('${id ?? ''}');
  }

  /// id de la verificación vigente a partir de su ficha de concurrencia (`id|verified_at`).
  static int? tokenVerificationId(String? token) => token == null ? null : int.tryParse(token.split('|').first);

  static bool serverConfirmedAnnulled(String? serverResult) => _decode(serverResult)?['verification_status'] == 'ANNULLED';

  /// true si la operación está SINCRONIZADA pero su verificación ya no es la vigente en el servidor.
  static bool isAnnulled({required String? status, required String? serverResult, bool serverTokenKnown = false, String? serverToken}) {
    if (status != 'SINCRONIZADA') {
      return false;
    }
    if (serverConfirmedAnnulled(serverResult)) {
      return true;
    }
    if (!serverTokenKnown) {
      return false;
    }
    final mine = operationVerificationId(serverResult);
    return mine != null && tokenVerificationId(serverToken) != mine;
  }

  static Map<String, dynamic>? _decode(String? json) {
    if (json == null) {
      return null;
    }
    try {
      final v = jsonDecode(json);
      return v is Map<String, dynamic> ? v : null;
    } on FormatException {
      return null;
    }
  }
}
