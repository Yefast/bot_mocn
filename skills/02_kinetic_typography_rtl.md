# Skill 02 — Arabic RTL Kinetic Typography

## 1. Mandatory Arabic Ligature Rule
- **NEVER** split Arabic text into individual characters (`<span>` per letter) — that breaks Arabic cursive ligatures!
- Always animate Arabic text by **word** (`<span class="w">...</span>` with `display: inline-block; margin: 0 0.14em`) or by **line**, with `dir="rtl"` and `lang="ar"`.

## 2. Fonts & Hierarchy
- Primary Arabic display font: `"IBM Plex Sans Arabic"` or `"Cairo"` (weights `700`, `800`).
- Technical/Latin/Number accent font: `"Space Grotesk"` or `"Orbitron"` (`direction: ltr` on timecodes, card numbers, and tickers).
- Highlight 1–2 power words per headline using a crisp gradient clip (`background-clip: text; color: transparent`) or brand accent color (`#38bdf8`, `#f59e0b`).

## 3. Kinetic Reveals (Instead of Plain Fade)
- Use `y: 28, opacity: 0, rotateX: -25` with `stagger: 0.08` and `ease: "power3.out"`.
- Combine with a subtle `clip-path: inset(0 0 100% 0)` -> `inset(0 0 0% 0)` wipe or glowing accent underline sweep.
