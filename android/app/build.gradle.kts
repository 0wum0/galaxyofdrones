import groovy.json.JsonOutput
import java.security.MessageDigest
import java.util.Properties

plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
}

// The key is never part of the repository: ./gradlew -Pkeystore=/path/keystore.properties
val signing = Properties().apply {
    (findProperty("keystore") as String?)?.let { path -> file(path).inputStream().use { load(it) } }
}

android {
    namespace = "eu.galaxyofdrones.app"
    compileSdk = 36

    defaultConfig {
        applicationId = "eu.galaxyofdrones.app"
        minSdk = 24
        targetSdk = 36
        versionCode = 7
        versionName = "1.1.5"
        buildConfigField("String", "GAME_URL", "\"https://galaxyofdrones.eu\"")
        manifestPlaceholders["gameHost"] = "galaxyofdrones.eu"
        // The number of the Play Games project, it is no secret. Without it they stay off.
        resValue("string", "game_services_project_id", (findProperty("playGamesId") as String?) ?: "0")
    }

    androidResources {
        localeFilters += listOf("en", "de", "tr", "es", "fr", "pl")
    }

    signingConfigs {
        if (signing.isNotEmpty()) {
            create("release") {
                storeFile = file(signing.getProperty("storeFile"))
                storePassword = signing.getProperty("storePassword")
                keyAlias = signing.getProperty("keyAlias")
                keyPassword = signing.getProperty("keyPassword")
            }
        }
    }

    buildTypes {
        debug {
            applicationIdSuffix = ".debug"
            // The emulator reaches the computer with -PgameUrl=http://10.0.2.2
            (findProperty("gameUrl") as String?)?.let {
                buildConfigField("String", "GAME_URL", "\"$it\"")
            }
        }

        release {
            signingConfig = signingConfigs.findByName("release")
        }
    }

    buildFeatures {
        buildConfig = true
        resValues = true
    }

    testOptions {
        unitTests.isIncludeAndroidResources = true
        // The Android for the tests can also come from a folder: -ProbolectricJars=/path
        (findProperty("robolectricJars") as String?)?.let { path ->
            unitTests.all {
                it.systemProperty("robolectric.offline", "true")
                it.systemProperty("robolectric.dependency.dir", path)
            }
        }
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
}

kotlin {
    jvmToolchain(21)
    compilerOptions {
        jvmTarget.set(org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17)
    }
}

// The push messages and the ads bring the same classes, one for servers and one for Android.
configurations.configureEach {
    exclude(group = "com.google.crypto.tink", module = "tink")
}

dependencies {
    implementation("com.google.crypto.tink:tink-android:1.24.0")
    implementation("androidx.activity:activity-ktx:1.11.0")
    implementation("androidx.core:core-ktx:1.17.0")
    implementation("androidx.core:core-splashscreen:1.0.1")
    // The windows of Google bring a very old one.
    implementation("androidx.fragment:fragment:1.8.9")
    implementation("androidx.webkit:webkit:1.14.0")
    implementation("com.android.billingclient:billing:9.2.1")
    implementation("com.google.android.gms:play-services-games-v2:22.1.0")
    implementation("com.google.android.libraries.ads.mobile.sdk:ads-mobile-sdk:1.7.0")
    implementation("com.google.android.ump:user-messaging-platform:4.0.0")
    implementation("org.unifiedpush.android:connector:3.3.6")
    implementation("org.unifiedpush.android:embedded-fcm-distributor:3.1.0")
    testImplementation("junit:junit:4.13.2")
    testImplementation("com.squareup.okhttp3:mockwebserver:4.12.0")
    testImplementation("org.robolectric:robolectric:4.16")
}

/**
 * Takes the pictures, films, fonts, styles and scripts of the website into the
 * app and writes down their hashes. The voices are large and every player only
 * needs one language, so the app loads them once and keeps them.
 */
abstract class SiteFiles : DefaultTask() {
    @get:InputDirectory
    @get:PathSensitive(PathSensitivity.RELATIVE)
    abstract val source: DirectoryProperty

    @get:OutputDirectory
    abstract val target: DirectoryProperty

    @TaskAction
    fun run() {
        val root = source.get().asFile
        val output = target.get().asFile.apply { deleteRecursively() }
        val skipped = Regex("^(images/(mail|team)/|images/og-|(css|js)/(admin|screenshot)|.*\\.txt$)")
        val folders = setOf("css", "fonts", "images", "js", "videos")
        val hashes = sortedMapOf<String, String>()

        root.walkTopDown()
            .onEnter { it == root || it.relativeTo(root).path.substringBefore('/') in folders }
            .filter { it.isFile && it.relativeTo(root).path.substringBefore('/') in folders }
            .forEach { file ->
                val path = file.relativeTo(root).invariantSeparatorsPath

                if ('/' in path && !skipped.containsMatchIn(path)) {
                    val bytes = file.readBytes()

                    output.resolve("site/$path").apply { parentFile.mkdirs() }.writeBytes(bytes)
                    hashes[path] = MessageDigest.getInstance("MD5").digest(bytes)
                        .joinToString("") { "%02x".format(it) }
                }
            }

        output.resolve("files.json").writeText(JsonOutput.toJson(hashes))
    }
}

val siteFiles = tasks.register<SiteFiles>("siteFiles") {
    source.set(rootProject.layout.projectDirectory.dir("../public"))
}

androidComponents.onVariants { variant ->
    variant.sources.assets?.addGeneratedSourceDirectory(siteFiles, SiteFiles::target)
}
