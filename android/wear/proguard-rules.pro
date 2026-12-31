# Readable reports, and nothing which is found by its name gets lost.
-dontobfuscate
-keep class eu.galaxyofdrones.wear.** { *; }
-keep class com.google.crypto.tink.** { *; }
-keep class org.unifiedpush.** { *; }
-dontwarn com.google.errorprone.annotations.**
-dontwarn com.google.api.client.http.**
-dontwarn org.joda.time.**
-dontwarn android.crypto.hpke.**
