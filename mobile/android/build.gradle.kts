allprojects {
    repositories {
        google()
        mavenCentral()
    }
}

val newBuildDir: Directory =
    rootProject.layout.buildDirectory
        .dir("../../build")
        .get()
rootProject.layout.buildDirectory.value(newBuildDir)

subprojects {
    val newSubprojectBuildDir: Directory = newBuildDir.dir(project.name)
    project.layout.buildDirectory.value(newSubprojectBuildDir)
}
subprojects {
    project.evaluationDependsOn(":app")
}

tasks.register<Delete>("clean") {
    delete(rootProject.layout.buildDirectory)
}

// Android Lint crashes while analysing the Java sources of some Flutter plugin modules:
//
//   :file_selector_android:lintVitalAnalyzeRelease
//   > Unexpected failure during lint analysis of FileUtils.java
//     NoSuchMethodError: JavaDocParser.parseDataItem(JavaDocParser.kt:117)
//       <- CommentDetector$CommentChecker.visitFile(CommentDetector.java:436)
//
// Those plugin modules apply the Kotlin Gradle Plugin themselves - Flutter warns about exactly
// that during the build - which puts kotlin-compiler-embeddable's unrelocated copy of
// com.intellij.lang.java.parser.JavaDocParser on the lint worker's classpath beside the copy lint
// was compiled against. The two signatures differ, so the first Java doc comment lint parses in
// such a module throws NoSuchMethodError. The stack trace says it itself: "this is a bug in lint
// or one of the libraries it depends on". It is a toolchain defect, not a finding about our code.
//
// CommentDetector is the only lint detector that walks doc comments, and it contributes exactly
// two issues: StopShip and EasterEgg. Switching those off in the PLUGIN modules keeps every other
// lint check running there, and leaves :app's own lint - StopShip included - entirely untouched,
// so Premier's own Android source is still checked for it. Nothing of ours is suppressed.
subprojects {
    if (name != "app") {
        plugins.withId("com.android.library") {
            extensions.configure(com.android.build.api.dsl.LibraryExtension::class.java) {
                lint {
                    disable += setOf("StopShip", "EasterEgg")
                }
            }
        }
    }
}
