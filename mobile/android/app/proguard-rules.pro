# Reglas de R8 para la compilación release (2026-11-11).
# SQLCipher: su código nativo (JNI) llama a clases y métodos Java por nombre; si R8 los renombra o los quita, la base
# local cifrada no abre. Se conservan completos, como indica la documentación de sqlcipher-android.
-keep class net.zetetic.database.** { *; }
-keep class net.zetetic.** { *; }
-dontwarn net.zetetic.**
