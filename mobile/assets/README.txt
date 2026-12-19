Runtime assets the app loads at run time go here. There are none yet.

The launcher icon is NOT here: it belongs to the two platforms' own asset catalogues,
android/app/src/main/res/mipmap-* and ios/Runner/Assets.xcassets/AppIcon.appiconset.
Both are generated, along with the store images in docs/brand/, by:

    python3 tools/icons/make_icons.py

Re-run it after changing the mark or the colours in that script. The owner can replace the
whole identity at run time in Admin -> Branding without touching any of this.
