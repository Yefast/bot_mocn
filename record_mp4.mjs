import { chromium } from 'playwright';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';

const [,, htmlPath, mp4Path, durationArg] = process.argv;
if (!htmlPath || !mp4Path) {
  console.error('Usage: node record_mp4.mjs <input.html> <output.mp4> [seconds]');
  process.exit(1);
}

const durationMs = Math.max(5000, (parseInt(durationArg || '16', 10) || 16) * 1000);
const tmpDir = path.dirname(mp4Path);
const browser = await chromium.launch({ headless: true });
const context = await browser.newContext({
  viewport: { width: 1080, height: 1920 },
  recordVideo: { dir: tmpDir, size: { width: 1080, height: 1920 } }
});
const page = await context.newPage();
await page.goto('file://' + path.resolve(htmlPath), { waitUntil: 'networkidle' });
await page.waitForTimeout(durationMs);

const videoPath = await page.video().path();
await context.close();
await browser.close();

execFileSync('ffmpeg', [
  '-y', '-i', videoPath,
  '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-crf', '18', '-preset', 'fast',
  mp4Path
], { stdio: 'inherit' });

if (fs.existsSync(videoPath)) fs.unlinkSync(videoPath);
console.log('MP4_READY=' + mp4Path);
