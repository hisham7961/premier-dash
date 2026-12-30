#!/usr/bin/env bash
# A telephone on this machine with the app on it: Android's emulator on Linux, Apple's simulator on a Mac.
#
#   tools/screens/device/phone.sh android HOME
#   tools/screens/device/phone.sh ios HOME
#
# The app is built as itself with a hand in it (`mobile/test/device.dart`): for Android as it is measured, compiled ahead of time; for the
# simulator, which takes nothing else, as it is developed. HOME takes what the building and the telephone say. It is started by `walk.mjs`.
set -euo pipefail
mkdir -p "$2"; home=$(cd "$2" && pwd)
cd "$(cd "$(dirname "$0")/../../.." && pwd)/mobile"

if [ "$1" = android ]; then
    sdk=$ANDROID_HOME; image='system-images;android-35;google_apis;x86_64'
    export PATH="$sdk/cmdline-tools/latest/bin:$sdk/platform-tools:$sdk/emulator:$PATH"
    # Where the telephone is kept is said to both, to what makes it and to what starts it.
    export ANDROID_AVD_HOME="$home/avd"; mkdir -p "$ANDROID_AVD_HOME"
    # The telephone starts while the app is built.
    (
        yes | sdkmanager --install emulator platform-tools "$image" > "$home/sdk.log" 2>&1 || true
        echo no | avdmanager --silent create avd --force -n premier -k "$image" -d pixel_7 > "$home/avd.log" 2>&1
        nohup emulator -avd premier -no-window -no-audio -no-boot-anim -no-snapshot -no-metrics -gpu swiftshader_indirect -memory 4096 -cores 3 > "$home/emulator.log" 2>&1 < /dev/null &
        timeout 900 adb wait-for-device shell 'while [ "$(getprop sys.boot_completed)" != 1 ]; do sleep 1; done'
    ) & phone=$!
    flutter build apk --profile --target-platform android-x64 -t test/device.dart \
        --dart-define=PREMIER_API_BASE=http://10.0.2.2:8400 --dart-define=HAND=http://10.0.2.2:8401 > "$home/build.log" 2>&1 || { tail -60 "$home/build.log"; exit 1; }
    wait "$phone" || { tail -20 "$home/sdk.log" "$home/avd.log" "$home/emulator.log"; exit 1; }
    adb install -r build/app/outputs/flutter-apk/app-profile.apk
    # What this telephone is.
    adb shell 'getprop ro.product.model; getprop ro.build.version.release; wm size; wm density' | tr '\n' ' ' | tee "$home/phone.txt"
else
    # The newest iPhone this Mac has.
    read -r kind system <<< "$(xcrun simctl list -j devicetypes runtimes | node -e '
        const { devicetypes, runtimes } = JSON.parse(require("fs").readFileSync(0, "utf8"));
        const system = runtimes.filter((one) => one.isAvailable && one.platform === "iOS").at(-1);
        const can = new Set(system.supportedDeviceTypes.map((one) => one.identifier));
        const kind = devicetypes.filter((one) => /^iPhone \d+$/.test(one.name) && can.has(one.identifier)).sort((a, b) => parseInt(a.name.slice(7)) - parseInt(b.name.slice(7))).at(-1);
        console.log(kind.identifier, system.identifier);')"
    phone=$(xcrun simctl create premier "$kind" "$system")
    xcrun simctl boot "$phone"
    flutter build ios --simulator --debug -t test/device.dart \
        --dart-define=PREMIER_API_BASE=http://127.0.0.1:8400 --dart-define=HAND=http://127.0.0.1:8401 > "$home/build.log" 2>&1 || { tail -80 "$home/build.log"; exit 1; }
    xcrun simctl bootstatus "$phone" > /dev/null
    xcrun simctl install "$phone" build/ios/iphonesimulator/Runner.app
    echo "$kind $system" | tee "$home/phone.txt"
fi
