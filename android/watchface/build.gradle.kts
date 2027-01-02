import java.util.Properties

plugins {
    id("com.android.application")
}

// The same key as the app for the phone: ./gradlew -Pkeystore=/path/keystore.properties
val signing = Properties().apply {
    (findProperty("keystore") as String?)?.let { path -> file(path).inputStream().use { load(it) } }
}

android {
    namespace = "eu.galaxyofdrones.watchface"
    compileSdk = 36

    defaultConfig {
        // The store wants a watch face in its own app, without any code.
        applicationId = "eu.galaxyofdrones.app.watchface"
        // The weather needs the second version of the format.
        minSdk = 34
        targetSdk = 36
        versionCode = 1
        versionName = "1.0.0"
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
        release {
            signingConfig = signingConfigs.findByName("release")
            // It removes the empty dex file, the pictures are only named in the raw file.
            isMinifyEnabled = true
            isShrinkResources = false
        }
        debug {
            isMinifyEnabled = true
        }
    }

    bundle {
        // Otherwise the store sends only the words of one language.
        language.enableSplit = false
    }
}
