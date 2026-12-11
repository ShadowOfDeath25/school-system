// Synthesizes the soundtrack. 120 BPM, A minor, everything on one beat grid from t=0.
const fs = require('fs');
const SR = 44100, DUR = 20, BPM = 120, BEAT = 60 / BPM;
const N = SR * DUR;
const L = new Float32Array(N), R = new Float32Array(N);
const TAU = Math.PI * 2;
function add(t, buf, gain = 1, pan = 0) {
  const s = Math.round(t * SR);
  for (let i = 0; i < buf.length && s + i < N; i++) {
    L[s + i] += buf[i] * gain * (1 - Math.max(0, pan));
    R[s + i] += buf[i] * gain * (1 + Math.min(0, pan));
  }
}
const hz = (m) => 440 * Math.pow(2, (m - 69) / 12);
function kick() {
  const n = Math.floor(0.28 * SR), b = new Float32Array(n); let ph = 0;
  for (let i = 0; i < n; i++) { const t = i / SR; const f = 48 + 90 * Math.exp(-t * 28); ph += TAU * f / SR; b[i] = Math.sin(ph) * Math.exp(-t * 11); }
  return b;
}
function hat() {
  const n = Math.floor(0.05 * SR), b = new Float32Array(n); let p = 0;
  for (let i = 0; i < n; i++) { const x = Math.random() * 2 - 1; b[i] = (x - p) * Math.exp(-i / SR * 70); p = x; }
  return b;
}
function tone(m, len, type = 'pluck') {
  const n = Math.floor(len * SR), b = new Float32Array(n), f = hz(m);
  for (let i = 0; i < n; i++) {
    const t = i / SR;
    const env = type === 'bass' ? Math.min(1, t * 80) * Math.exp(-t * 3) : Math.min(1, t * 400) * Math.exp(-t * 9);
    const w = type === 'bass' ? Math.sin(TAU * f * t) + 0.25 * Math.sin(TAU * f * 2 * t) : Math.sin(TAU * f * t) + 0.4 * Math.sin(TAU * f * 2 * t) + 0.15 * Math.sin(TAU * f * 3 * t);
    b[i] = w * env;
  }
  return b;
}
function whoosh() {
  const n = Math.floor(0.45 * SR), b = new Float32Array(n); let lp = 0;
  for (let i = 0; i < n; i++) {
    const t = i / n; const a = Math.sin(Math.PI * t);
    const c = 0.02 + 0.25 * t; lp += c * ((Math.random() * 2 - 1) - lp); b[i] = lp * a;
  }
  return b;
}
function tick() {
  const n = Math.floor(0.04 * SR), b = new Float32Array(n);
  for (let i = 0; i < n; i++) { const t = i / SR; b[i] = Math.sin(TAU * 1800 * t) * Math.exp(-t * 120); }
  return b;
}
function chime(m) {
  const n = Math.floor(0.9 * SR), b = new Float32Array(n), f = hz(m);
  for (let i = 0; i < n; i++) { const t = i / SR; b[i] = (Math.sin(TAU * f * t) + 0.3 * Math.sin(TAU * f * 2.01 * t)) * Math.exp(-t * 4) * Math.min(1, t * 200); }
  return b;
}

const K = kick(), H = hat();
const bassRoots = [45, 45, 41, 43]; // A, A, F, G (per bar of 4 beats)
const arp = [0, 3, 7, 12, 7, 3, 7, 10];
const totalBeats = DUR / BEAT;
for (let b = 0; b < totalBeats; b++) {
  const t = b * BEAT;
  const bar = Math.floor(b / 4) % 4;
  const fadeIn = b < 2 ? 0.6 : 1;
  add(t, K, 0.55 * fadeIn);
  add(t + BEAT / 2, H, 0.10, 0.3);
  if (b % 2 === 0) add(t, tone(bassRoots[bar], BEAT * 1.9, 'bass'), 0.30);
  if (b >= 6 && b < 38) {
    for (let h = 0; h < 2; h++) {
      const note = bassRoots[bar] + 24 + arp[(b * 2 + h) % arp.length];
      add(t + h * BEAT / 2, tone(note, 0.3), 0.10, h ? 0.4 : -0.4);
    }
  }
}
// effects on cuts (beats 6, 12, 20, 28, 36), same grid
[6, 12, 20, 28, 36].forEach((b) => add(b * BEAT - 0.25, whoosh(), 0.16, 0));
// soft ticks for typing / rows (beats 14-19 and 22-26)
for (let b = 14; b < 20; b += 1) add(b * BEAT, tick(), 0.05, 0.2);
for (let b = 22; b < 26; b += 0.5) add(b * BEAT, tick(), 0.04, -0.2);
// success chimes (beat 26, 33) and outro chord (beat 36)
add(26 * BEAT, chime(81), 0.12); add(33 * BEAT, chime(84), 0.12);
[69, 72, 76].forEach((m) => add(36 * BEAT, chime(m), 0.10));
// master: soft clip + fade out
const out = Buffer.alloc(N * 4);
for (let i = 0; i < N; i++) {
  const fo = i > (DUR - 0.6) * SR ? Math.max(0, (N - i) / (0.6 * SR)) : 1;
  const l = Math.tanh(L[i] * 0.9) * fo, r = Math.tanh(R[i] * 0.9) * fo;
  out.writeInt16LE(Math.round(l * 30000), i * 4);
  out.writeInt16LE(Math.round(r * 30000), i * 4 + 2);
}
const hdr = Buffer.alloc(44);
hdr.write('RIFF', 0); hdr.writeUInt32LE(36 + out.length, 4); hdr.write('WAVEfmt ', 8);
hdr.writeUInt32LE(16, 16); hdr.writeUInt16LE(1, 20); hdr.writeUInt16LE(2, 22);
hdr.writeUInt32LE(SR, 24); hdr.writeUInt32LE(SR * 4, 28); hdr.writeUInt16LE(4, 32); hdr.writeUInt16LE(16, 34);
hdr.write('data', 36); hdr.writeUInt32LE(out.length, 40);
fs.writeFileSync(__dirname + '/music.wav', Buffer.concat([hdr, out]));
console.log('wrote music.wav', DUR + 's');
