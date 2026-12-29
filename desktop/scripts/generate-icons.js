/**
 * Pure Node.js icon generator (zero native dependencies).
 * Generates assets/app-icon.png (256x256) and assets/app-icon.ico (multi-size PNG-in-ICO)
 * for Windows 11 Taskbar, Desktop Shortcut, and System Tray.
 */
const fs = require('fs');
const path = require('path');
const zlib = require('zlib');

const assetsDir = path.join(__dirname, '..', 'assets');
fs.mkdirSync(assetsDir, { recursive: true });

function crc32(buf) {
  let c = 0xffffffff;
  for (let i = 0; i < buf.length; i++) {
    c ^= buf[i];
    for (let k = 0; k < 8; k++) {
      c = (c >>> 1) ^ (c & 1 ? 0xedb88320 : 0);
    }
  }
  return (c ^ 0xffffffff) >>> 0;
}

function pngChunk(type, data) {
  const typeBuf = Buffer.from(type, 'ascii');
  const lenBuf = Buffer.alloc(4);
  lenBuf.writeUInt32BE(data.length, 0);
  const crcBuf = Buffer.alloc(4);
  crcBuf.writeUInt32BE(crc32(Buffer.concat([typeBuf, data])), 0);
  return Buffer.concat([lenBuf, typeBuf, data, crcBuf]);
}

function encodePNG(width, height, rgba) {
  const sig = Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]);
  const ihdr = Buffer.alloc(13);
  ihdr.writeUInt32BE(width, 0);
  ihdr.writeUInt32BE(height, 4);
  ihdr[8] = 8; // bit depth
  ihdr[9] = 6; // RGBA
  ihdr[10] = 0;
  ihdr[11] = 0;
  ihdr[12] = 0;

  const stride = width * 4 + 1;
  const raw = Buffer.alloc(stride * height);
  for (let y = 0; y < height; y++) {
    raw[y * stride] = 0;
    rgba.copy(raw, y * stride + 1, y * width * 4, (y + 1) * width * 4);
  }
  const idat = zlib.deflateSync(raw, { level: 9 });

  return Buffer.concat([
    sig,
    pngChunk('IHDR', ihdr),
    pngChunk('IDAT', idat),
    pngChunk('IEND', Buffer.alloc(0)),
  ]);
}

function blendPixel(buf, size, x, y, r, g, b, a) {
  if (x < 0 || y < 0 || x >= size || y >= size || a <= 0) return;
  const idx = (y * size + x) * 4;
  const alpha = Math.min(1, a / 255);
  const inv = 1 - alpha;
  const dstA = buf[idx + 3] / 255;
  const outA = alpha + dstA * inv;
  if (outA <= 0) return;
  buf[idx] = Math.round((r * alpha + buf[idx] * dstA * inv) / outA);
  buf[idx + 1] = Math.round((g * alpha + buf[idx + 1] * dstA * inv) / outA);
  buf[idx + 2] = Math.round((b * alpha + buf[idx + 2] * dstA * inv) / outA);
  buf[idx + 3] = Math.round(outA * 255);
}

function sdfRoundedRect(px, py, cx, cy, hw, hh, r) {
  const qx = Math.abs(px - cx) - hw + r;
  const qy = Math.abs(py - cy) - hh + r;
  const ox = Math.max(qx, 0);
  const oy = Math.max(qy, 0);
  return Math.hypot(ox, oy) + Math.min(Math.max(qx, qy), 0) - r;
}

function renderIconRGBA(size) {
  const buf = Buffer.alloc(size * size * 4);
  const s = size / 256;

  // 1. Sleek dark slate-navy rounded square background (contrasts well with bright blue badge)
  const pad = 16 * s;
  const hw = (size - pad * 2) / 2;
  const rad = 48 * s;
  const cx = size / 2;
  const cy = size / 2;

  for (let y = 0; y < size; y++) {
    for (let x = 0; x < size; x++) {
      const d = sdfRoundedRect(x + 0.5, y + 0.5, cx, cy, hw, hw, rad);
      if (d <= 1.2) {
        const cov = Math.max(0, Math.min(1, 0.8 - d));
        const t = (x + y) / (size * 2);
        // Deep slate/navy gradient (#0f172a -> #1e293b)
        const r = Math.round(15 + t * 22);
        const g = Math.round(23 + t * 32);
        const b = Math.round(42 + t * 50);
        blendPixel(buf, size, x, y, r, g, b, Math.round(cov * 255));

        // Subtle top-left rim highlight
        if (d > -3.5 * s && d < 0) {
          blendPixel(buf, size, x, y, 148, 163, 184, Math.round(cov * 55));
        }
      }
    }
  }

  // 2. Crisp white/sky monitor frame in center
  const monCx = size * 0.5;
  const monCy = size * 0.43;
  const monHw = 66 * s;
  const monHh = 48 * s;
  const monRad = 14 * s;
  const border = 11 * s;

  for (let y = 0; y < size; y++) {
    for (let x = 0; x < size; x++) {
      const dOuter = sdfRoundedRect(x + 0.5, y + 0.5, monCx, monCy, monHw, monHh, monRad);
      const dInner = sdfRoundedRect(
        x + 0.5,
        y + 0.5,
        monCx,
        monCy,
        monHw - border,
        monHh - border,
        Math.max(2, monRad - border * 0.6)
      );

      // Outer monitor bezel
      if (dOuter <= 1 && dInner >= -1) {
        const c1 = Math.max(0, Math.min(1, 0.8 - dOuter));
        const c2 = Math.max(0, Math.min(1, dInner + 0.8));
        const cov = Math.min(c1, c2);
        blendPixel(buf, size, x, y, 241, 245, 249, Math.round(cov * 255));
      }

      // Inner screen glow (#0284c7 -> #38bdf8)
      if (dInner <= 0.8) {
        const cov = Math.max(0, Math.min(1, 0.6 - dInner));
        const t = (y - (monCy - monHh)) / (monHh * 2);
        const r = Math.round(14 + t * 24);
        const g = Math.round(165 - t * 35);
        const b = Math.round(233 - t * 20);
        blendPixel(buf, size, x, y, r, g, b, Math.round(cov * 235));
      }
    }
  }

  // 3. White checkmark / IT pulse inside screen
  const drawLine = (x1, y1, x2, y2, thickness, col) => {
    const minX = Math.max(0, Math.floor(Math.min(x1, x2) - thickness - 2));
    const maxX = Math.min(size - 1, Math.ceil(Math.max(x1, x2) + thickness + 2));
    const minY = Math.max(0, Math.floor(Math.min(y1, y2) - thickness - 2));
    const maxY = Math.min(size - 1, Math.ceil(Math.max(y1, y2) + thickness + 2));
    const dx = x2 - x1;
    const dy = y2 - y1;
    const lenSq = dx * dx + dy * dy || 1;
    for (let y = minY; y <= maxY; y++) {
      for (let x = minX; x <= maxX; x++) {
        let t = ((x + 0.5 - x1) * dx + (y + 0.5 - y1) * dy) / lenSq;
        t = Math.max(0, Math.min(1, t));
        const px = x1 + t * dx;
        const py = y1 + t * dy;
        const dist = Math.hypot(x + 0.5 - px, y + 0.5 - py) - thickness;
        if (dist <= 1) {
          const cov = Math.max(0, Math.min(1, 0.8 - dist));
          blendPixel(buf, size, x, y, col[0], col[1], col[2], Math.round(cov * 255));
        }
      }
    }
  };

  // IT support "IT" / pulse line inside screen
  const thick = Math.max(1.5, 6.5 * s);
  drawLine(86 * s, 112 * s, 108 * s, 112 * s, thick, [255, 255, 255]);
  drawLine(108 * s, 112 * s, 120 * s, 90 * s, thick, [255, 255, 255]);
  drawLine(120 * s, 90 * s, 136 * s, 130 * s, thick, [255, 255, 255]);
  drawLine(136 * s, 130 * s, 148 * s, 112 * s, thick, [255, 255, 255]);
  drawLine(148 * s, 112 * s, 170 * s, 112 * s, thick, [255, 255, 255]);

  // 4. Monitor stand & base
  const fillRoundedRect = (rcx, rcy, rhw, rhh, rrad, col) => {
    for (let y = 0; y < size; y++) {
      for (let x = 0; x < size; x++) {
        const d = sdfRoundedRect(x + 0.5, y + 0.5, rcx, rcy, rhw, rhh, rrad);
        if (d <= 1) {
          const cov = Math.max(0, Math.min(1, 0.8 - d));
          blendPixel(buf, size, x, y, col[0], col[1], col[2], Math.round(cov * 255));
        }
      }
    }
  };

  fillRoundedRect(128 * s, 172 * s, 12 * s, 16 * s, 4 * s, [203, 213, 225]);
  fillRoundedRect(128 * s, 192 * s, 42 * s, 7.5 * s, 6 * s, [241, 245, 249]);

  return buf;
}

function buildICO(pngEntries) {
  // ICO header: 6 bytes
  const count = pngEntries.length;
  const header = Buffer.alloc(6);
  header.writeUInt16LE(0, 0); // reserved
  header.writeUInt16LE(1, 2); // type = 1 (ICO)
  header.writeUInt16LE(count, 4);

  const dirEntries = [];
  let offset = 6 + count * 16;

  for (const { size, png } of pngEntries) {
    const entry = Buffer.alloc(16);
    entry[0] = size >= 256 ? 0 : size;
    entry[1] = size >= 256 ? 0 : size;
    entry[2] = 0; // palette
    entry[3] = 0; // reserved
    entry.writeUInt16LE(1, 4); // planes
    entry.writeUInt16LE(32, 6); // bpp
    entry.writeUInt32LE(png.length, 8);
    entry.writeUInt32LE(offset, 12);
    dirEntries.push(entry);
    offset += png.length;
  }

  return Buffer.concat([header, ...dirEntries, ...pngEntries.map((e) => e.png)]);
}

const sizes = [256, 64, 48, 32, 16];
const entries = sizes.map((size) => ({
  size,
  png: encodePNG(size, size, renderIconRGBA(size)),
}));

fs.writeFileSync(path.join(assetsDir, 'app-icon.png'), entries[0].png);
fs.writeFileSync(path.join(assetsDir, 'app-icon.ico'), buildICO(entries));
console.log('Generated assets/app-icon.png and assets/app-icon.ico successfully.');
