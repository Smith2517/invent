package com.epsrioja.invent_mobile

import android.Manifest
import android.annotation.SuppressLint
import android.app.Activity
import android.bluetooth.BluetoothAdapter
import android.bluetooth.BluetoothDevice
import android.bluetooth.BluetoothManager
import android.bluetooth.BluetoothSocket
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.content.pm.PackageManager
import android.net.Uri
import android.os.Build
import android.os.Handler
import android.os.Looper
import android.provider.Settings
import io.flutter.plugin.common.BinaryMessenger
import io.flutter.plugin.common.MethodCall
import io.flutter.plugin.common.MethodChannel
import java.io.IOException
import java.util.UUID
import java.util.concurrent.Executors

/**
 * Canal "com.epsrioja.invent/bluetooth": Bluetooth clasico (SPP/RFCOMM) para la impresora de etiquetas.
 * Lo usa lib/features/printing/bluetooth_transport.dart. No interpreta los bytes: solo los transporta.
 *
 * Permisos: Android 12+ BLUETOOTH_SCAN (neverForLocation) y BLUETOOTH_CONNECT; Android 11 o anterior, ubicacion
 * precisa solo para buscar equipos. "Conectada" significa socket RFCOMM abierto, nunca solo "emparejada".
 */
class BluetoothPrinterChannel(private val activity: Activity, messenger: BinaryMessenger) : MethodChannel.MethodCallHandler {
    companion object {
        const val PERMISSION_REQUEST = 7301
        private val SPP_UUID: UUID = UUID.fromString("00001101-0000-1000-8000-00805F9B34FB")
        private const val PREFS = "invent_bluetooth"
    }

    private val channel = MethodChannel(messenger, "com.epsrioja.invent/bluetooth")
    private val io = Executors.newSingleThreadExecutor()
    private val main = Handler(Looper.getMainLooper())
    private var socket: BluetoothSocket? = null
    private var socketAddress: String? = null
    private var pendingPermission: MethodChannel.Result? = null

    // Si el equipo se apaga o se aleja, Android avisa ACL_DISCONNECTED: el socket deja de contar como conectado.
    private val aclReceiver = object : BroadcastReceiver() {
        override fun onReceive(context: Context, intent: Intent) {
            val device = deviceFrom(intent) ?: return
            if (device.address == socketAddress) {
                closeSocket()
            }
        }
    }

    init {
        channel.setMethodCallHandler(this)
        val filter = IntentFilter(BluetoothDevice.ACTION_ACL_DISCONNECTED)
        if (Build.VERSION.SDK_INT >= 33) {
            activity.registerReceiver(aclReceiver, filter, Context.RECEIVER_EXPORTED)
        } else {
            activity.registerReceiver(aclReceiver, filter)
        }
    }

    fun dispose() {
        try {
            activity.unregisterReceiver(aclReceiver)
        } catch (_: IllegalArgumentException) {
        }
        closeSocket()
        io.shutdown()
    }

    private val adapter: BluetoothAdapter?
        get() = (activity.getSystemService(Context.BLUETOOTH_SERVICE) as? BluetoothManager)?.adapter

    private fun requiredPermissions(): Array<String> =
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
            arrayOf(Manifest.permission.BLUETOOTH_SCAN, Manifest.permission.BLUETOOTH_CONNECT)
        } else {
            arrayOf(Manifest.permission.ACCESS_FINE_LOCATION)
        }

    private fun granted(p: String) = activity.checkSelfPermission(p) == PackageManager.PERMISSION_GRANTED

    private fun canConnect() = Build.VERSION.SDK_INT < Build.VERSION_CODES.S || granted(Manifest.permission.BLUETOOTH_CONNECT)

    /** "granted", "denied" o "permanently_denied" (ya se pidio y Android no volvera a mostrar el dialogo). */
    private fun permissionState(): String {
        val missing = requiredPermissions().filter { !granted(it) }
        if (missing.isEmpty()) return "granted"
        val asked = activity.getSharedPreferences(PREFS, Context.MODE_PRIVATE).getBoolean("asked", false)
        val blocked = asked && missing.all { !activity.shouldShowRequestPermissionRationale(it) }
        return if (blocked) "permanently_denied" else "denied"
    }

    override fun onMethodCall(call: MethodCall, result: MethodChannel.Result) {
        when (call.method) {
            "adapterInfo" -> {
                val a = adapter
                result.success(mapOf(
                    "supported" to (a != null),
                    "enabled" to (a?.isEnabled == true),
                    "permission" to permissionState(),
                    "sdk" to Build.VERSION.SDK_INT,
                ))
            }
            "requestPermissions" -> requestPermissions(result)
            "openAppSettings" -> {
                val intent = Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.fromParts("package", activity.packageName, null))
                activity.startActivity(intent)
                result.success(null)
            }
            "openBluetoothSettings" -> {
                activity.startActivity(Intent(Settings.ACTION_BLUETOOTH_SETTINGS))
                result.success(null)
            }
            "bondedDevices" -> bondedDevices(result)
            "discover" -> discover(call.argument<Int>("timeoutMs") ?: 10000, result)
            "connect" -> connect(call.argument<String>("address")!!, call.argument<Int>("timeoutMs") ?: 15000, result)
            "disconnect" -> {
                closeSocket()
                result.success(null)
            }
            "isConnected" -> {
                val address = call.argument<String>("address")
                val s = socket
                result.success(s != null && s.isConnected && (address == null || address == socketAddress))
            }
            "write" -> write(call.argument<ByteArray>("bytes")!!, result)
            "read" -> read(call.argument<Int>("max") ?: 64, call.argument<Int>("timeoutMs") ?: 1500, result)
            else -> result.notImplemented()
        }
    }

    private fun requestPermissions(result: MethodChannel.Result) {
        if (permissionState() == "granted") {
            result.success("granted")
            return
        }
        if (pendingPermission != null) {
            result.error("BUSY", "Ya hay una solicitud de permisos en curso.", null)
            return
        }
        pendingPermission = result
        activity.getSharedPreferences(PREFS, Context.MODE_PRIVATE).edit().putBoolean("asked", true).apply()
        activity.requestPermissions(requiredPermissions(), PERMISSION_REQUEST)
    }

    /** Lo llama MainActivity.onRequestPermissionsResult. */
    fun onPermissionsResult(requestCode: Int): Boolean {
        if (requestCode != PERMISSION_REQUEST) return false
        val r = pendingPermission ?: return true
        pendingPermission = null
        r.success(permissionState())
        return true
    }

    private fun describe(d: BluetoothDevice, bonded: Boolean): Map<String, Any?> {
        @SuppressLint("MissingPermission")
        val name = try { d.name } catch (_: SecurityException) { null }
        val kind = when (d.type) {
            BluetoothDevice.DEVICE_TYPE_CLASSIC -> "classic"
            BluetoothDevice.DEVICE_TYPE_LE -> "le"
            BluetoothDevice.DEVICE_TYPE_DUAL -> "dual"
            else -> "unknown"
        }
        return mapOf(
            "address" to d.address,
            "name" to name,
            "bonded" to bonded,
            "kind" to kind,
            "majorClass" to d.bluetoothClass?.majorDeviceClass,
        )
    }

    @SuppressLint("MissingPermission")
    private fun bondedDevices(result: MethodChannel.Result) {
        val a = adapter ?: return result.error("UNSUPPORTED", "El telefono no tiene Bluetooth.", null)
        if (!canConnect()) return result.error("PERMISSION_DENIED", "Falta el permiso de dispositivos cercanos.", null)
        if (!a.isEnabled) return result.error("BT_OFF", "El Bluetooth esta apagado.", null)
        result.success(a.bondedDevices.map { describe(it, true) })
    }

    @SuppressLint("MissingPermission")
    private fun discover(timeoutMs: Int, result: MethodChannel.Result) {
        val a = adapter ?: return result.error("UNSUPPORTED", "El telefono no tiene Bluetooth.", null)
        if (permissionState() != "granted") return result.error("PERMISSION_DENIED", "Falta el permiso de dispositivos cercanos.", null)
        if (!a.isEnabled) return result.error("BT_OFF", "El Bluetooth esta apagado.", null)
        val found = LinkedHashMap<String, Map<String, Any?>>()
        var done = false
        val receiver = object : BroadcastReceiver() {
            override fun onReceive(context: Context, intent: Intent) {
                if (intent.action == BluetoothDevice.ACTION_FOUND) {
                    val d = deviceFrom(intent) ?: return
                    found[d.address] = describe(d, d.bondState == BluetoothDevice.BOND_BONDED)
                } else if (intent.action == BluetoothAdapter.ACTION_DISCOVERY_FINISHED) {
                    finish(this)
                }
            }

            fun finish(self: BroadcastReceiver) {
                if (done) return
                done = true
                try {
                    activity.unregisterReceiver(self)
                } catch (_: IllegalArgumentException) {
                }
                try {
                    a.cancelDiscovery()
                } catch (_: SecurityException) {
                }
                result.success(found.values.toList())
            }
        }
        val filter = IntentFilter().apply {
            addAction(BluetoothDevice.ACTION_FOUND)
            addAction(BluetoothAdapter.ACTION_DISCOVERY_FINISHED)
        }
        if (Build.VERSION.SDK_INT >= 33) {
            activity.registerReceiver(receiver, filter, Context.RECEIVER_EXPORTED)
        } else {
            activity.registerReceiver(receiver, filter)
        }
        if (a.isDiscovering) a.cancelDiscovery()
        if (!a.startDiscovery()) {
            done = true
            activity.unregisterReceiver(receiver)
            return result.error("DISCOVERY_FAILED", "Android no inicio la busqueda de equipos.", null)
        }
        main.postDelayed({ receiver.finish(receiver) }, timeoutMs.toLong())
    }

    @SuppressLint("MissingPermission")
    private fun connect(address: String, timeoutMs: Int, result: MethodChannel.Result) {
        val a = adapter ?: return result.error("UNSUPPORTED", "El telefono no tiene Bluetooth.", null)
        if (!canConnect()) return result.error("PERMISSION_DENIED", "Falta el permiso de dispositivos cercanos.", null)
        if (!a.isEnabled) return result.error("BT_OFF", "El Bluetooth esta apagado.", null)
        if (!BluetoothAdapter.checkBluetoothAddress(address)) return result.error("BAD_ADDRESS", "Direccion Bluetooth no valida.", null)
        val device = a.getRemoteDevice(address)
        if (device.type == BluetoothDevice.DEVICE_TYPE_LE) {
            return result.error("UNSUPPORTED_TRANSPORT", "El equipo es solo Bluetooth LE: esta version imprime por Bluetooth clasico (SPP).", null)
        }
        closeSocket()
        io.execute {
            var s: BluetoothSocket? = null
            var timedOut = false
            val guard = Runnable {
                timedOut = true
                try { s?.close() } catch (_: IOException) {}
            }
            try {
                try { a.cancelDiscovery() } catch (_: SecurityException) {}
                main.postDelayed(guard, timeoutMs.toLong())
                s = try {
                    device.createRfcommSocketToServiceRecord(SPP_UUID).also { it.connect() }
                } catch (first: IOException) {
                    if (timedOut) throw first
                    // Algunas impresoras solo aceptan el enlace sin cifrado de RFCOMM.
                    device.createInsecureRfcommSocketToServiceRecord(SPP_UUID).also { it.connect() }
                }
                main.removeCallbacks(guard)
                socket = s
                socketAddress = address
                main.post { result.success(null) }
            } catch (e: Exception) {
                main.removeCallbacks(guard)
                try { s?.close() } catch (_: IOException) {}
                val code = if (timedOut) "TIMEOUT" else if (e is SecurityException) "PERMISSION_DENIED" else "CONNECT_FAILED"
                main.post { result.error(code, e.message ?: "No se pudo abrir la conexion.", null) }
            }
        }
    }

    private fun write(bytes: ByteArray, result: MethodChannel.Result) {
        val s = socket
        if (s == null || !s.isConnected) return result.error("NOT_CONNECTED", "La impresora no esta conectada.", null)
        io.execute {
            try {
                val out = s.outputStream
                var off = 0
                while (off < bytes.size) {          // en bloques: algunos equipos tienen bufer pequeno
                    val n = minOf(1024, bytes.size - off)
                    out.write(bytes, off, n)
                    off += n
                }
                out.flush()
                main.post { result.success(bytes.size) }
            } catch (e: IOException) {
                closeSocket()
                main.post { result.error("WRITE_FAILED", e.message ?: "Fallo el envio a la impresora.", null) }
            }
        }
    }

    private fun read(max: Int, timeoutMs: Int, result: MethodChannel.Result) {
        val s = socket
        if (s == null || !s.isConnected) return result.error("NOT_CONNECTED", "La impresora no esta conectada.", null)
        io.execute {
            try {
                val input = s.inputStream
                val deadline = System.currentTimeMillis() + timeoutMs
                while (input.available() == 0 && System.currentTimeMillis() < deadline) {
                    Thread.sleep(20)
                }
                val n = minOf(max, input.available())
                val buf = ByteArray(n)
                if (n > 0) input.read(buf, 0, n)
                main.post { result.success(buf) }
            } catch (e: IOException) {
                closeSocket()
                main.post { result.error("READ_FAILED", e.message ?: "Fallo la lectura.", null) }
            }
        }
    }

    private fun closeSocket() {
        try { socket?.close() } catch (_: IOException) {}
        socket = null
        socketAddress = null
    }

    @Suppress("DEPRECATION")
    private fun deviceFrom(intent: Intent): BluetoothDevice? =
        if (Build.VERSION.SDK_INT >= 33) intent.getParcelableExtra(BluetoothDevice.EXTRA_DEVICE, BluetoothDevice::class.java)
        else intent.getParcelableExtra(BluetoothDevice.EXTRA_DEVICE)
}
