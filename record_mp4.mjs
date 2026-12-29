import { chromium } from 'playwright';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';

const [,, htmlPath, mp4Path, durationArg, audioArg] = process.argv;
if (!htmlPath || !mp4Path) {
  console.error('Usage: node record_mp4.mjs <input.html> <output.mp4> [seconds] [audio_file]');
  process.exit(1);
}

const durationMs = Math.max(5000, (parseInt(durationArg || '18', 10) || 18) * 1000);
const tmpDir = path.dirname(mp4Path);
const browser = await chromium.launch({ headless: true });
const context = await browser.newContext({
  viewport: { width: 1080, height: 1920 },
  deviceScaleFactor: 2,
  recordVideo: { dir: tmpDir, size: { width: 1080, height: 1920 } }
});
const page = await context.newPage();
await page.goto('file://' + path.resolve(htmlPath), { waitUntil: 'networkidle' });
await page.waitForTimeout(durationMs);

const videoPath = await page.video().path();
await context.close();
await browser.close();

const hasAudio = audioArg && fs.existsSync(audioArg);
const ffArgs = hasAudio
  ? ['-y', '-i', videoPath, '-i', audioArg, '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-crf', '16', '-preset', 'slow', '-c:a', 'aac', '-b:a', '192k', '-shortest', mp4Path]
  : ['-y', '-i', videoPath, '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-crf', '16', '-preset', 'slow', mp4Path];

execFileSync('ffmpeg', ffArgs, { stdio: 'inherit' });
if (fs.existsSync(videoPath)) fs.unlinkSync(videoPath);
console.log('MP4_READY=' + mp4Path);
