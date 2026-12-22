package com.epsrioja.invent_mobile

import android.os.SystemClock
import android.provider.Settings
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel

class MainActivity : FlutterActivity() {
    private var bluetooth: BluetoothPrinterChannel? = null

    // Reloj para el plazo offline: tiempo monotonico desde el arranque y contador de arranques (no se pueden
    // atrasar a mano como el reloj de pared). Ver lib/core/security/device_clock.dart.
    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, "com.epsrioja.invent/clock")
            .setMethodCallHandler { call, result ->
                if (call.method == "read") {
                    val bootCount = try {
                        Settings.Global.getInt(contentResolver, Settings.Global.BOOT_COUNT)
                    } catch (e: Settings.SettingNotFoundException) {
                        null
                    }
                    result.success(mapOf("elapsedRealtimeMs" to SystemClock.elapsedRealtime(), "bootCount" to bootCount))
                } else {
                    result.notImplemented()
                }
            }
        // Impresora de etiquetas por Bluetooth clasico. Ver lib/features/printing/bluetooth_transport.dart.
        bluetooth = BluetoothPrinterChannel(this, flutterEngine.dartExecutor.binaryMessenger)
    }

    override fun cleanUpFlutterEngine(flutterEngine: FlutterEngine) {
        bluetooth?.dispose()
        bluetooth = null
        super.cleanUpFlutterEngine(flutterEngine)
    }

    override fun onRequestPermissionsResult(requestCode: Int, permissions: Array<out String>, grantResults: IntArray) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults)
        bluetooth?.onPermissionsResult(requestCode)
    }
}
