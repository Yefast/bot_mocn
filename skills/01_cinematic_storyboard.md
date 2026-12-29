# Skill 01 — Cinematic Storyboard & Visual Discipline

## 1. The 1.5s Hook Rule
- Scene 1 (`00:00–00:03`) MUST grab attention immediately with a bold visual focal point (3D logo reveal, dramatic zoom, or high-contrast kinetic statement). Never start with a static or empty screen.

## 2. One Hero Per Shot (Anti-Clutter Rule)
- Never stack multiple paragraphs, 5+ badges, and 2 phones on screen at once.
- Each scene has **1 Hero Visual** (e.g., 3D Phone OR 3D Card OR 3D Coin OR Vector Diagram), **1 Short Headline** (3–6 words max), and **1 Short Subtitle** (optional, <= 10 words).

## 3. Match Cuts & Visual Continuity
- Transition between scenes with spatial continuity (`scale` dive, `x/y` whip pan, `rotateY` card flip) rather than abrupt hard cuts.
- Keep `autoAlpha: 0` cleanly on inactive scenes and animate `.scene` containers via a single master `gsap.timeline()`.

## 4. Platform Safe Zones
- **9:16 (Reels/TikTok/Shorts/WhatsApp):** Keep primary text and hero elements inside the central 75% vertical zone; leave top 12% and bottom 16% clear of critical UI/text.
- **16:9 / 1:1:** Maintain balanced margins (`>= 6%`) and responsive `clamp()` font sizing.
