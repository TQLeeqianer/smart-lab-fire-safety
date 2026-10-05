# Command Centre Drill Director - Keyboard Evidence

Verified at 1440 x 900 on 5 October 2026 using the seeded `DRL-DEMO-001` simulation.

## Tab order

1. Area selector
2. Open fullscreen
3. Exit presentation
4. Chemical Workbench zone
5. Equipment Area zone
6. Safety / Exit Area zone
7. Sensor NODE-001
8. Asset Server Rack Alpha
9. Asset Acetone Stock
10. Asset Centrifuge 5810

The order follows the header controls before entering the Digital Twin stage. Mission tasks use native `details` controls and remain keyboard reachable after the mapped stage entities.

## Visual checks

| Viewport | Horizontal overflow | Bottom strip visible | Twin position stable |
| --- | --- | --- | --- |
| 1920 x 1080 | No | Yes | Yes |
| 1440 x 900 | No | Yes | Yes |
| 1024 x 768 | No | Yes | Yes |

The stage bounding box was sampled 900 ms apart at every viewport. Position and dimensions changed by less than 0.5 px. Browser console after the final build reported 0 errors and 0 warnings.
