import 'dart:convert';

import '../sync/verification_standing.dart';

/// Campaña asignada, tal como la informa `GET /api/mobile/campaigns`.
class RemoteCampaign {
  const RemoteCampaign({
    required this.id,
    required this.year,
    required this.title,
    required this.status,
    required this.assignments,
    required this.assetCount,
    required this.dataVersion,
    this.description,
    this.startDate,
    this.endDate,
  });

  final int id;
  final int year;
  final String title;
  final String? description;
  final String? startDate;
  final String? endDate;
  final String status;
  final List<Map<String, dynamic>> assignments;
  final int assetCount;
  final String dataVersion;

  factory RemoteCampaign.fromJson(Map<String, dynamic> j) => RemoteCampaign(
        id: j['id'] as int,
        year: j['year'] as int,
        title: j['title'] as String,
        description: j['description'] as String?,
        startDate: j['start_date'] as String?,
        endDate: j['end_date'] as String?,
        status: j['status'] as String,
        assignments: ((j['assignments'] as List?) ?? const []).cast<Map<String, dynamic>>(),
        assetCount: (j['asset_count'] as int?) ?? 0,
        dataVersion: (j['data_version'] as String?) ?? '',
      );

  /// Texto del alcance: «Oficina X · Ubicación Y · Lista (3)».
  String get scopeLabel => describeScope(assignments);
}

String describeScope(List<Map<String, dynamic>> assignments) => assignments.map((a) {
      switch (a['scope_type']) {
        case 'OFICINA':
          return 'Oficina ${(a['office'] as Map?)?['name'] ?? ''}'.trim();
        case 'UBICACION':
          return 'Ubicación ${(a['location'] as Map?)?['name'] ?? ''}'.trim();
        case 'LISTA':
          return 'Lista (${a['list_size'] ?? 0} bienes)';
        default:
          return 'Campaña completa';
      }
    }).join(' · ');

/// Campaña guardada en el teléfono.
class LocalCampaign {
  const LocalCampaign({
    required this.id,
    required this.year,
    required this.title,
    required this.status,
    required this.assignments,
    required this.dataVersion,
    required this.assetTotal,
    required this.downloadedAt,
  });

  final int id;
  final int year;
  final String title;
  final String status;
  final List<Map<String, dynamic>> assignments;
  final String dataVersion;
  final int assetTotal;
  final DateTime downloadedAt;

  String get scopeLabel => describeScope(assignments);

  factory LocalCampaign.fromRow(Map<String, Object?> r) => LocalCampaign(
        id: r['id'] as int,
        year: r['year'] as int,
        title: r['title'] as String,
        status: r['status'] as String,
        assignments: (jsonDecode(r['assignments'] as String) as List).cast<Map<String, dynamic>>(),
        dataVersion: r['data_version'] as String,
        assetTotal: r['asset_total'] as int,
        downloadedAt: DateTime.parse(r['downloaded_at'] as String),
      );
}

/// Bien descargado (sólo campos físicos).
class LocalAsset {
  const LocalAsset({
    required this.id,
    required this.customCode,
    required this.type,
    this.brand,
    this.model,
    this.serialNumber,
    this.officeName,
    this.locationName,
    this.assetStatus,
    this.operationalStatus,
    this.verifiedFound,
    this.localStatus,
    this.localAnnulled = false,
  });

  final int id;
  final String? customCode;
  final String? type;
  final String? brand;
  final String? model;
  final String? serialNumber;
  final String? officeName;
  final String? locationName;
  final String? assetStatus;
  final String? operationalStatus;

  /// Verificación vigente en el servidor al descargar: null = sin verificar; 1 hallado; 0 faltante.
  final int? verifiedFound;

  /// Estado de la última operación local de este bien (sync_queue), o null si no hay.
  final String? localStatus;

  /// La última operación local está SINCRONIZADA pero su verificación ya no es la vigente en el servidor (anulada).
  final bool localAnnulled;

  factory LocalAsset.fromRow(Map<String, Object?> r) => LocalAsset(
        id: r['id'] as int,
        customCode: r['custom_code'] as String?,
        type: r['type'] as String?,
        brand: r['brand'] as String?,
        model: r['model'] as String?,
        serialNumber: r['serial_number'] as String?,
        officeName: r['office_name'] as String?,
        locationName: r['location_name'] as String?,
        assetStatus: r['asset_status'] as String?,
        operationalStatus: r['operational_status'] as String?,
        verifiedFound: r['v_found'] as int?,
        localStatus: r['local_status'] as String?,
        localAnnulled: VerificationStanding.isAnnulled(
            status: r['local_status'] as String?, serverResult: r['local_result'] as String?, serverTokenKnown: true, serverToken: r['v_token'] as String?),
      );
}

class DownloadProgress {
  const DownloadProgress(this.received, this.total);
  final int received;
  final int total;
}

class DownloadResult {
  const DownloadResult({required this.campaignId, required this.assets, required this.dataVersion});
  final int campaignId;
  final int assets;
  final String dataVersion;
}

/// La descarga no se pudo completar de forma consistente; no se guardó nada.
class DownloadException implements Exception {
  const DownloadException(this.code, this.message);
  final String code;
  final String message;

  @override
  String toString() => 'DownloadException($code)';
}
