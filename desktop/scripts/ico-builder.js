/**
 * Pure Node.js multi-size PNG-in-ICO builder (zero native dependencies).
 * Used by main.js to generate live Desktop Shortcut .ico files with a blue notification badge.
 */
const fs = require('fs');
const path = require('path');

function dataUrlToBuffer(dataUrl) {
  const idx = String(dataUrl || '').indexOf('base64,');
  if (idx === -1) return null;
  return Buffer.from(dataUrl.slice(idx + 7), 'base64');
}

function buildIcoBuffer(entries) {
  const valid = entries
    .map((e) => ({
      size: Number(e.size),
      png: Buffer.isBuffer(e.png) ? e.png : dataUrlToBuffer(e.dataUrl),
    }))
    .filter((e) => e.png && e.png.length > 0);

  if (valid.length === 0) {
    return null;
  }

  const header = Buffer.alloc(6);
  header.writeUInt16LE(0, 0); // reserved
  header.writeUInt16LE(1, 2); // type = 1 (ICO)
  header.writeUInt16LE(valid.length, 4);

  const dirEntries = [];
  let offset = 6 + valid.length * 16;

  for (const { size, png } of valid) {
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

  return Buffer.concat([header, ...dirEntries, ...valid.map((e) => e.png)]);
}

function writeBadgeIco(badgesDir, count, pngEntries) {
  fs.mkdirSync(badgesDir, { recursive: true });
  const label = count > 99 ? '99plus' : String(count);
  const icoPath = path.join(badgesDir, `badge-${label}.ico`);

  const buf = buildIcoBuffer(pngEntries);
  if (!buf) return null;

  fs.writeFileSync(icoPath, buf);
  return icoPath;
}

module.exports = {
  buildIcoBuffer,
  writeBadgeIco,
};
