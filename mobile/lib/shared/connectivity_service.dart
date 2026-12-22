import 'dart:async';

import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:flutter/foundation.dart';

/// Estado de conexión del teléfono (Wi-Fi, datos móviles, etc.). OJO: «con red» no garantiza que el servidor
/// responda; cada llamada a la API puede fallar igualmente y se trata como error de red.
abstract class ConnectivityService implements Listenable {
  bool get online;
  Future<void> start();
  void dispose();
}

class PlatformConnectivityService extends ChangeNotifier implements ConnectivityService {
  final Connectivity _connectivity = Connectivity();
  StreamSubscription<List<ConnectivityResult>>? _sub;
  bool _online = false;

  @override
  bool get online => _online;

  @override
  Future<void> start() async {
    _apply(await _connectivity.checkConnectivity());
    _sub = _connectivity.onConnectivityChanged.listen(_apply);
  }

  void _apply(List<ConnectivityResult> r) {
    final value = r.any((c) => c != ConnectivityResult.none);
    if (value != _online) {
      _online = value;
      notifyListeners();
    }
  }

  @override
  void dispose() {
    _sub?.cancel();
    super.dispose();
  }
}

/// Para pruebas.
class FakeConnectivityService extends ChangeNotifier implements ConnectivityService {
  FakeConnectivityService({this._online = true});
  bool _online;

  @override
  bool get online => _online;

  set online(bool v) {
    _online = v;
    notifyListeners();
  }

  @override
  Future<void> start() async {}
}
