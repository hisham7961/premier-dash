import Flutter
import UIKit

@main
@objc class AppDelegate: FlutterAppDelegate, FlutterImplicitEngineDelegate {
  /// What covers the window while the app is not active, so that the figures on screen are
  /// not what iOS captures for the app switcher (FLU-09).
  private var privacyCover: UIView?

  override func application(
    _ application: UIApplication,
    didFinishLaunchingWithOptions launchOptions: [UIApplication.LaunchOptionsKey: Any]?
  ) -> Bool {
    // iOS takes the app-switcher snapshot between "will resign active" and "did enter
    // background", so the cover has to be up by the first of those. Flutter's own lifecycle
    // callbacks reach Dart too late to do it from there — `AppLifecycleState.paused` arrives
    // after the snapshot — and observing the application notifications keeps this working
    // whether or not the app is running under a scene delegate.
    let centre = NotificationCenter.default
    centre.addObserver(
      self,
      selector: #selector(coverForPrivacy),
      name: UIApplication.willResignActiveNotification,
      object: nil
    )
    centre.addObserver(
      self,
      selector: #selector(uncoverForPrivacy),
      name: UIApplication.didBecomeActiveNotification,
      object: nil
    )

    return super.application(application, didFinishLaunchingWithOptions: launchOptions)
  }

  @objc private func coverForPrivacy() {
    guard privacyCover == nil, let window = activeWindow() else { return }

    let cover = UIVisualEffectView(effect: UIBlurEffect(style: .systemThickMaterial))
    cover.frame = window.bounds
    cover.autoresizingMask = [.flexibleWidth, .flexibleHeight]
    window.addSubview(cover)
    privacyCover = cover
  }

  @objc private func uncoverForPrivacy() {
    privacyCover?.removeFromSuperview()
    privacyCover = nil
  }

  /// The window to cover. `self.window` is nil under a scene delegate, so the scene's own key
  /// window is the fallback.
  private func activeWindow() -> UIWindow? {
    if let window = window { return window }

    return UIApplication.shared.connectedScenes
      .compactMap { $0 as? UIWindowScene }
      .flatMap { $0.windows }
      .first { $0.isKeyWindow }
  }

  func didInitializeImplicitFlutterEngine(_ engineBridge: FlutterImplicitEngineBridge) {
    GeneratedPluginRegistrant.register(with: engineBridge.pluginRegistry)
  }
}
