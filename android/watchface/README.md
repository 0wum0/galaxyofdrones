# Watch face

The watch face of Galaxy of Drones in the [Watch Face Format](https://developer.android.com/training/wearables/wff), version 2 (Wear OS 5 or newer). It has no code, so it is its own app: `eu.galaxyofdrones.app.watchface`.

* `python3 tools/face.py` writes `res/raw/watchface.xml`. Please change it there and not in the XML.
* `node tools/icons.js src/main/res/drawable-nodpi` draws the small pictures.
* `python3 tools/planet.py <folder> <1-7>` renders the turning planets from the maps of the app for the watch.

The numbers of the game come from the app for the watch (`../wear`, `Surfaces.kt`). Without it the watch shows its own values there. The font is Exo 2 (SIL Open Font License).
