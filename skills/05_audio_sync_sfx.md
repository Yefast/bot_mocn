# Skill 05 — Audio-Visual Sync, SFX & Playback Controls

## 1. Beat-Level Voiceover Sync
- When a voiceover audio file (`./vo_...`) and transcript timestamps are provided:
  - Map each sentence/phrase timestamp `[start -> end]` directly to a dedicated GSAP scene (`tl.set('.scene-N', { autoAlpha: 1 }, start)`).
  - Sync `<audio id="voAudio" src="./vo_..." preload="auto">` with the GSAP timeline on Play, Pause, and Scene Jump.
  - Display a clean synced subtitle/caption bar at the bottom of the stage updating on `onUpdate`.

## 2. Subtle Procedural SFX (Web Audio API)
- Optional lightweight Web Audio API synthesizer (`AudioContext`) triggered on scene transitions (soft `whoosh` filtered noise or subtle `pop` sine blip at low gain `0.06`) when sound is enabled, with zero external MP3 dependencies.

## 3. Interactive Studio Controls
- Include a compact control bar below the stage:
  - `Play / Pause` button
  - `Sound On / Mute` toggle
  - Scene jump pills (`01`, `02`, ...) that seek both the GSAP timeline and `voAudio.currentTime`, and immediately update the active button, timecode (`00:00 / 00:XX`), progress bar, and caption via `syncHud(t)`.
