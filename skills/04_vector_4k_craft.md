# Skill 04 — 4K Vector Craft & Asset Quality

## 1. Zero Blurry Upscaled Icons
- **NEVER** upscale small cropped raster icons (`icon_*.png`, low-res thumbnails) into hero elements.
- Draw logos, pentagons, coins, chips, sparkline charts, checkmarks, and orbital rings using crisp **inline SVG** (`viewBox`, `<linearGradient>`, `stroke-linecap="round"`).
- Animate SVG paths with `stroke-dasharray` and `stroke-dashoffset` so lines draw themselves live on screen.

## 2. Real Screenshots Only Inside Device Frames
- Use full-resolution app screenshots (`./shot_...` or official `screen_*.png`) inside 3D phone frames — never stretch or distort their aspect ratio.

## 3. Self-Contained & Zero-Error Delivery
- Output a single complete `<!doctype html>...</html>` file with zero syntax errors, zero missing local dependencies, and clean fallback styling if offline fonts are slow.
- Every `.scene` and animated element MUST be driven by the GSAP timeline (no dead CSS classes or permanently hidden elements).
