# Skill 03 — 3D Camera, Physics & Mockup Craft

## 1. Motion Physics (Never Linear)
- Never use `linear` easing for UI/object entrances.
- Entrances: `power3.out`, `expo.out`, or `back.out(1.4)` for playful/hero pops.
- Camera/Object drift during a beat: `sine.inOut` subtle continuous `rotateY` (`-8deg -> +8deg`) or `scale` (`1.0 -> 1.04`) so the frame never feels frozen.
- Exits: `power2.in` (`0.35s–0.45s`) overlapping cleanly with the next scene.

## 2. 3D Perspective & Depth
- Apply `perspective: 1400px` on `.stage` and `transform-style: preserve-3d` on `.scene` and 3D hero containers.
- Layer depth cleanly:
  1. Deep radial obsidian background + subtle animated 2D `<canvas>` particle field (`60fps`).
  2. Perspective floor grid (`rotateX(72deg)`) + soft ambient color glows.
  3. Midground 3D Phone / Card / Coin (`box-shadow` + rim border).
  4. Foreground crisp Arabic typography + HUD.

## 3. 3D Phone & Card Mockups
- Put real app screenshots (`./shot_...` or archive screens) inside a rounded 3D phone bezel with `object-fit: cover; object-position: top center` and a subtle top notch.
- For Visa/Payment cards: build crisp CSS/SVG 3D cards with metallic gradient, EMV chip SVG, and an animated `.sheen` light sweep (`xPercent: -40 -> 180`).
