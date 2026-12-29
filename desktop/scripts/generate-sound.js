/**
 * Pure Node.js WAV sound generator (zero external dependencies).
 * Generates a crisp, pleasant, clearly audible notification chime:
 * assets/notif-sound.wav (44.1 kHz, 16-bit mono PCM).
 */
const fs = require('fs');
const path = require('path');

const assetsDir = path.join(__dirname, '..', 'assets');
fs.mkdirSync(assetsDir, { recursive: true });

const sampleRate = 44100;
const durationSec = 1.05;
const numSamples = Math.floor(sampleRate * durationSec);
const samples = new Float32Array(numSamples);

// Pleasant bright 3-note helpdesk chime: G5 (784 Hz) -> B5 (987.77 Hz) -> D6 (1174.66 Hz) -> G6 (1567.98 Hz)
const notes = [
  { start: 0.0, dur: 0.32, freq: 783.99, amp: 0.42 },
  { start: 0.13, dur: 0.34, freq: 1046.5, amp: 0.46 },
  { start: 0.27, dur: 0.68, freq: 1318.51, amp: 0.50 },
];

for (const n of notes) {
  const startIdx = Math.floor(n.start * sampleRate);
  const len = Math.floor(n.dur * sampleRate);
  for (let i = 0; i < len && startIdx + i < numSamples; i++) {
    const t = i / sampleRate;
    // Fast smooth attack (8ms), exponential bell-like decay
    const attack = Math.min(1, t / 0.008);
    const decay = Math.exp(-t * (n.dur > 0.5 ? 4.8 : 7.5));
    const env = attack * decay;

    // Fundamental + 2nd & 3rd subtle bell harmonics for clarity on laptop/office speakers
    const wave =
      Math.sin(2 * Math.PI * n.freq * t) * 0.72 +
      Math.sin(2 * Math.PI * n.freq * 2 * t) * 0.20 * Math.exp(-t * 10) +
      Math.sin(2 * Math.PI * n.freq * 3 * t) * 0.08 * Math.exp(-t * 14);

    samples[startIdx + i] += wave * n.amp * env;
  }
}

// Convert Float32 to 16-bit PCM with gentle soft clipping
const pcm = Buffer.alloc(numSamples * 2);
for (let i = 0; i < numSamples; i++) {
  const s = Math.max(-0.98, Math.min(0.98, samples[i]));
  pcm.writeInt16LE(Math.round(s * 32767), i * 2);
}

// Build standard RIFF/WAVE header (44 bytes)
const header = Buffer.alloc(44);
header.write('RIFF', 0, 'ascii');
header.writeUInt32LE(36 + pcm.length, 4);
header.write('WAVE', 8, 'ascii');
header.write('fmt ', 12, 'ascii');
header.writeUInt32LE(16, 16); // PCM chunk size
header.writeUInt16LE(1, 20);  // PCM format
header.writeUInt16LE(1, 22);  // Mono
header.writeUInt32LE(sampleRate, 24);
header.writeUInt32LE(sampleRate * 2, 28); // Byte rate
header.writeUInt16LE(2, 32);  // Block align
header.writeUInt16LE(16, 34); // Bits per sample
header.write('data', 36, 'ascii');
header.writeUInt32LE(pcm.length, 40);

const outPath = path.join(assetsDir, 'notif-sound.wav');
fs.writeFileSync(outPath, Buffer.concat([header, pcm]));
console.log('Generated', outPath, `(${44 + pcm.length} bytes)`);
