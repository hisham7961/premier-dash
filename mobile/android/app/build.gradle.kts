// `java` in a build.gradle.kts with the Android plugin applied resolves to Gradle's own `java`
// extension, not to the Java package, so `java.util.Properties()` is read as a property access
// and fails with "Unresolved reference 'util'" — taking `load` and every `getProperty` with it.
// settings.gradle.kts gets away with the qualified form because its receiver is Settings, which
// has no such extension. Hence the import.
import java.util.Properties

plugins {
    id("com.android.application")
    // The Flutter Gradle Plugin must be applied after the Android and Kotlin Gradle plugins.
    id("dev.flutter.flutter-gradle-plugin")
}

// Release signing. The keystore and its passwords live in android/key.properties, which is in
// .gitignore and must stay there: a signing key in version control is a signing key everybody
// has. docs/RELEASE.md §3 describes how to make both; the property names below are that file's.
//
// With no key.properties the release variant is left UNSIGNED on purpose. Signing a release
// with the debug key — which is what this file used to do — produces an artifact that looks
// releasable, installs, runs, and can never be uploaded or updated under the app's identity.
// An unsigned artifact announces the problem instead of hiding it.
val keystoreProperties = Properties().apply {
    val file = rootProject.file("key.properties")
    if (file.exists()) {
        file.inputStream().use { load(it) }
    }
}
val releaseStoreFile: String? = keystoreProperties.getProperty("storeFile")

if (releaseStoreFile == null) {
    // `println`, not `logger.warn`. `flutter build appbundle` runs Gradle with `-q`
    // (flutter_tools/lib/src/android/gradle.dart, buildGradleApp), and Gradle's QUIET level
    // suppresses WARNING — so a logger.warn here reached nobody, which defeated the whole
    // point of announcing it. Gradle maps System.out to QUIET, which `-q` still shows.
    // Verified by running both forms under `gradle -q`: only this one came through.
    println(
        "premier: android/key.properties is absent, so the release variant is left UNSIGNED. " +
            "See docs/RELEASE.md section 3. Do not distribute a release artifact built this way.",
    )
}

android {
    namespace = "com.premiercare.premier_dashboard"
    compileSdk = flutter.compileSdkVersion
    ndkVersion = flutter.ndkVersion

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    defaultConfig {
        // TODO: Specify your own unique Application ID (https://developer.android.com/studio/build/application-id.html).
        applicationId = "com.premiercare.premier_dashboard"
        // You can update the following values to match your application needs.
        // For more information, see: https://flutter.dev/to/review-gradle-config.
        minSdk = flutter.minSdkVersion
        targetSdk = flutter.targetSdkVersion
        // Uses the version code from pubspec.yaml. When using split APKs, 1000 * ABI_VERSION
        // is added automatically by Flutter. (https://developer.android.com/studio/build/configure-apk-splits#configure-APK-versions)
        // You can force using the value of versionCode by specifying the `-P force-version-code-ignoring-abi=true`
        // flag during build.
        versionCode = flutter.versionCode
        versionName = flutter.versionName
    }

    signingConfigs {
        if (releaseStoreFile != null) {
            create("release") {
                storeFile = rootProject.file(releaseStoreFile)
                storePassword = keystoreProperties.getProperty("storePassword")
                keyAlias = keystoreProperties.getProperty("keyAlias")
                keyPassword = keystoreProperties.getProperty("keyPassword")
            }
        }
    }

    buildTypes {
        release {
            if (releaseStoreFile != null) {
                signingConfig = signingConfigs.getByName("release")
            }
        }
    }
}

kotlin {
    compilerOptions {
        jvmTarget = org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17
    }
}

flutter {
    source = "../.."
}
