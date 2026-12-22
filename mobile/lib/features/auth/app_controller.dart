import 'package:flutter/foundation.dart';

import '../../core/network/api_exception.dart';
import '../../core/security/database_key.dart';
import '../../core/security/offline_policy.dart';
import 'auth_repository.dart';
import 'session.dart';

enum AppStage { loading, signedOut, signedIn, deviceRevoked, fatal }

/// Estado global de la app (ChangeNotifier; sin paquetes de estado adicionales).
class AppController extends ChangeNotifier {
  AppController(this._auth);

  final AuthRepository _auth;

  AppStage stage = AppStage.loading;
  SessionInfo? session;
  OfflineStatus? offline;
  String? message;
  bool busy = false;

  /// Arranque: abre la base cifrada y recupera la sesión guardada (sin red).
  Future<void> start() async {
    try {
      session = await _auth.currentSession();
      offline = session == null ? null : await _auth.offlineStatus();
      stage = session == null ? AppStage.signedOut : AppStage.signedIn;
    } on DatabaseKeyMissingException catch (e) {
      _fatal(e.toString());
    } catch (e) {
      _fatal('No se pudo abrir el almacenamiento local cifrado.');
    }
    notifyListeners();
  }

  Future<void> login(String username, String password) async {
    busy = true;
    message = null;
    notifyListeners();
    try {
      session = await _auth.login(username.trim(), password);
      offline = await _auth.offlineStatus();
      stage = AppStage.signedIn;
    } on DeviceRevokedException {
      onDeviceRevoked();
    } on ApiException catch (e) {
      message = e.message;
    } finally {
      busy = false;
      notifyListeners();
    }
  }

  Future<void> logout() async {
    await _auth.logout();
    session = null;
    offline = null;
    stage = AppStage.signedOut;
    notifyListeners();
  }

  Future<void> refreshOfflineStatus() async {
    offline = await _auth.offlineStatus();
    notifyListeners();
  }

  /// Llamar ante cualquier excepción de una operación en línea.
  /// Devuelve el mensaje para mostrar, o null si la app cambió de pantalla.
  String? handleError(Object e) {
    if (e is DeviceRevokedException) {
      onDeviceRevoked();
      return null;
    }
    if (e is SessionEndedException) {
      session = null;
      stage = AppStage.signedOut;
      message = 'La sesión terminó (${e.errorCode}). Inicie sesión de nuevo; sus datos locales se conservan.';
      notifyListeners();
      return null;
    }
    if (e is ApiException) {
      return e.message;
    }
    return 'Ocurrió un error inesperado.';
  }

  void onDeviceRevoked() {
    session = null;
    offline = null;
    stage = AppStage.deviceRevoked;
    notifyListeners();
  }

  void backToLogin() {
    stage = AppStage.signedOut;
    message = null;
    notifyListeners();
  }

  void _fatal(String text) {
    stage = AppStage.fatal;
    message = text;
  }
}
