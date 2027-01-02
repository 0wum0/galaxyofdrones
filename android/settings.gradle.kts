pluginManagement {
    repositories {
        google()
        // The same files as Maven Central, but without its limit.
        maven("https://maven-central.storage.googleapis.com/maven2")
        gradlePluginPortal()
    }
}

dependencyResolutionManagement {
    repositoriesMode.set(RepositoriesMode.FAIL_ON_PROJECT_REPOS)
    repositories {
        google()
        maven("https://maven-central.storage.googleapis.com/maven2")
        mavenCentral()
    }
}

rootProject.name = "GalaxyOfDrones"
include(":app", ":wear", ":watchface")
