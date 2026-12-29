const {
  app,
  BrowserWindow,
  Tray,
  Menu,
  Notification,
  ipcMain,
  nativeImage,
  shell,
  dialog,
  screen,
} = require('electron');
const path = require('path');
const fs = require('fs');
const { execFile } = require('child_process');
const { writeBadgeIco } = require('./scripts/ico-builder');

// Penting di Windows 11 agar Toast Notification & Taskbar Overlay Icon bekerja seperti WhatsApp
const APP_ID = 'id.company.it.ticketing.desktop';
app.setAppUserModelId(APP_ID);
// Izinkan audio diputar otomatis tanpa perlu klik layar dulu (penting saat autostart / minimized)
app.commandLine.appendSwitch('autoplay-policy', 'no-user-gesture-required');

const IS_AUTOSTART = process.argv.includes('--autostart');

const DEFAULT_CONFIG = {
  serverUrl: 'http://10.1.70.101:8080/tickettingIT/public',
  apiKey: 'IT-SUPPORT-LOCAL-2026',
  technicianName: 'Tim IT Support',
  pollIntervalSec: 3,
  soundEnabled: true,
  badgeMode: 'active', // 'active' (pending + in_progress) atau 'pending' (hanya pending)
  keepInTaskbarOnClose: true, // Minimize ke Taskbar saat klik X agar lampu badge lingkaran biru tetap menyala!
};

let mainWindow = null;
let tray = null;
let isQuitting = false;
let currentBadgeCount = 0;
let lastOverlay16DataUrl = null;
let lastOverlay32DataUrl = null;
let lastShortcutIconPath = null;
let shortcutUpdateTimer = null;
let lastSoundPlayedAt = 0;

function getUnpackedPath(...segments) {
  const base = app.isPackaged
    ? __dirname.replace(/app\.asar$/i, 'app.asar.unpacked')
    : __dirname;
  return path.join(base, ...segments);
}

function playWindowsAlertSound() {
  const now = Date.now();
  // Hindari suara bertumpuk jika beberapa tiket masuk bersamaan dalam 1 detik
  if (now - lastSoundPlayedAt < 900) return;
  lastSoundPlayedAt = now;

  const wavPath = getUnpackedPath('assets', 'notif-sound.wav');
  if (!fs.existsSync(wavPath)) return;

  const safePath = wavPath.replace(/'/g, "''");
  const psCmd = `$p = New-Object System.Media.SoundPlayer '${safePath}'; $p.PlaySync()`;
  execFile(
    'powershell.exe',
    ['-NoProfile', '-ExecutionPolicy', 'Bypass', '-Command', psCmd],
    { windowsHide: true },
    () => {}
  );
}

function updateDesktopShortcutIcon(iconPath) {
  if (!iconPath || iconPath === lastShortcutIconPath) return;
  lastShortcutIconPath = iconPath;

  if (shortcutUpdateTimer) {
    clearTimeout(shortcutUpdateTimer);
  }
  shortcutUpdateTimer = setTimeout(() => {
    const scriptPath = getUnpackedPath('scripts', 'update-shortcut-icon.ps1');
    if (!fs.existsSync(scriptPath)) return;
    execFile(
      'powershell.exe',
      ['-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', scriptPath, '-IconPath', iconPath],
      { windowsHide: true },
      () => {}
    );
  }, 150);
}

function getConfigPath() {
  return path.join(app.getPath('userData'), 'config.json');
}

function getStartupShortcutPath() {
  return path.join(
    app.getPath('appData'),
    'Microsoft',
    'Windows',
    'Start Menu',
    'Programs',
    'Startup',
    'Ticketting.lnk'
  );
}

function getLegacyStartupShortcutPath() {
  return path.join(
    app.getPath('appData'),
    'Microsoft',
    'Windows',
    'Start Menu',
    'Programs',
    'Startup',
    'IT Support Ticketing.lnk'
  );
}

function isStartupEnabled() {
  try {
    return fs.existsSync(getStartupShortcutPath()) || fs.existsSync(getLegacyStartupShortcutPath());
  } catch (e) {
    return false;
  }
}

function runShortcutScript(extraArgs = []) {
  const scriptPath = getUnpackedPath('scripts', 'create-shortcut.ps1');
  if (!fs.existsSync(scriptPath)) {
    return Promise.resolve({ ok: false, message: 'Script pembuatan shortcut tidak ditemukan.' });
  }

  const packagedArgs = app.isPackaged ? ['-Packaged', '-ExePath', process.execPath] : [];

  return new Promise((resolve) => {
    execFile(
      'powershell.exe',
      ['-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', scriptPath, ...packagedArgs, ...extraArgs],
      { windowsHide: true },
      (err, stdout, stderr) => {
        if (err) {
          resolve({ ok: false, message: (stderr || err.message || 'Gagal menjalankan script').trim() });
        } else {
          resolve({ ok: true, message: (stdout || 'Berhasil.').trim() });
        }
      }
    );
  });
}

function loadConfig() {
  try {
    const file = getConfigPath();
    if (fs.existsSync(file)) {
      const parsed = JSON.parse(fs.readFileSync(file, 'utf8'));
      return { ...DEFAULT_CONFIG, ...parsed };
    }
  } catch (e) {
    console.error('Gagal membaca config:', e);
  }
  return { ...DEFAULT_CONFIG };
}

function saveConfig(newConfig) {
  const merged = { ...loadConfig(), ...newConfig };
  if (merged.serverUrl) {
    merged.serverUrl = String(merged.serverUrl).trim().replace(/\/+$/, '');
  }
  const file = getConfigPath();
  fs.mkdirSync(path.dirname(file), { recursive: true });
  fs.writeFileSync(file, JSON.stringify(merged, null, 2), 'utf8');
  return merged;
}

function getBaseIconPath() {
  const icoPath = getUnpackedPath('assets', 'app-icon.ico');
  const pngPath = getUnpackedPath('assets', 'app-icon.png');
  if (fs.existsSync(icoPath)) return icoPath;
  if (fs.existsSync(pngPath)) return pngPath;
  return null;
}

function applyTaskbarOverlay() {
  if (!mainWindow || mainWindow.isDestroyed()) return;
  if (currentBadgeCount > 0 && (lastOverlay16DataUrl || lastOverlay32DataUrl)) {
    const scale = screen.getPrimaryDisplay()?.scaleFactor || 1;
    const chosenUrl = scale >= 1.5
      ? (lastOverlay32DataUrl || lastOverlay16DataUrl)
      : (lastOverlay16DataUrl || lastOverlay32DataUrl);
    const targetPx = scale >= 1.5 ? 32 : 16;
    const overlayImg = nativeImage
      .createFromDataURL(chosenUrl)
      .resize({ width: targetPx, height: targetPx });
    mainWindow.setOverlayIcon(overlayImg, `${currentBadgeCount} antrian aktif`);
    mainWindow.setTitle(`(${currentBadgeCount}) Ticketting`);
  } else {
    mainWindow.setOverlayIcon(null, '');
    mainWindow.setTitle('Ticketting');
  }
}

function createWindow() {
  const iconPath = getBaseIconPath();

  mainWindow = new BrowserWindow({
    width: 1320,
    height: 840,
    minWidth: 1020,
    minHeight: 680,
    title: 'Ticketting',
    icon: iconPath || undefined,
    backgroundColor: '#202020',
    autoHideMenuBar: true,
    show: false,
    skipTaskbar: false,
    webPreferences: {
      preload: path.join(__dirname, 'preload.js'),
      contextIsolation: true,
      nodeIntegration: false,
      // Pastikan polling & update badge tetap jalan walau jendela diminimize
      backgroundThrottling: false,
    },
  });

  // Ikat jendela ini persis ke AppUserModelID & command shortcut Taskbar agar
  // klik shortcut yang di-pin langsung membuka jendela di ikon yang SAMA (tidak dobel!)
  if (process.platform === 'win32' && typeof mainWindow.setAppDetails === 'function') {
    mainWindow.setAppDetails({
      appId: APP_ID,
      appIconPath: iconPath || process.execPath,
      appIconIndex: 0,
      relaunchCommand: app.isPackaged ? `"${process.execPath}"` : `"${process.execPath}" "${__dirname}"`,
      relaunchDisplayName: 'Ticketting',
    });
  }

  mainWindow.loadFile(path.join(__dirname, 'renderer', 'index.html'));

  mainWindow.once('ready-to-show', () => {
    if (IS_AUTOSTART) {
      mainWindow.showInactive();
      mainWindow.minimize();
    } else {
      mainWindow.show();
    }
    applyTaskbarOverlay();
    // Terapkan ulang setelah tombol taskbar Windows 11 selesai dibuat
    setTimeout(applyTaskbarOverlay, 600);
  });

  mainWindow.on('show', () => {
    setTimeout(applyTaskbarOverlay, 120);
  });

  mainWindow.on('focus', () => {
    if (mainWindow && !mainWindow.isDestroyed()) {
      mainWindow.flashFrame(false);
    }
  });

  // Terapkan ulang overlay icon saat minimize/restore agar Windows 11 selalu menampilkannya
  mainWindow.on('minimize', () => {
    setTimeout(applyTaskbarOverlay, 120);
  });
  mainWindow.on('restore', () => {
    setTimeout(applyTaskbarOverlay, 120);
  });

  mainWindow.on('close', (event) => {
    const cfg = loadConfig();
    if (!isQuitting && cfg.keepInTaskbarOnClose) {
      // Minimize ke Taskbar (bukan hide!) agar ikon shortcut di Taskbar tetap menampilkan
      // lingkaran biru berangka meskipun jendela sedang tidak dibuka!
      event.preventDefault();
      mainWindow.minimize();
      setTimeout(applyTaskbarOverlay, 120);
    }
  });
}

function createTray() {
  const pngPath = getUnpackedPath('assets', 'app-icon.png');
  const iconImg = fs.existsSync(pngPath)
    ? nativeImage.createFromPath(pngPath).resize({ width: 32, height: 32 })
    : nativeImage.createEmpty();

  tray = new Tray(iconImg);
  tray.setToolTip('Ticketting — Memantau antrian...');

  const updateTrayMenu = () => {
    const menu = Menu.buildFromTemplate([
      {
        label:
          currentBadgeCount > 0
            ? `Ticketting (${currentBadgeCount} aktif)`
            : 'Ticketting — Tidak ada antrian',
        enabled: false,
      },
      { type: 'separator' },
      {
        label: 'Buka Ticketting',
        click: () => showAndFocusWindow(),
      },
      {
        label: 'Muat Ulang Antrian',
        click: () => {
          showAndFocusWindow();
          if (mainWindow) mainWindow.webContents.send('tray-command', 'refresh');
        },
      },
      {
        label: 'Pengaturan & Startup Windows',
        click: () => {
          showAndFocusWindow();
          if (mainWindow) mainWindow.webContents.send('tray-command', 'settings');
        },
      },
      { type: 'separator' },
      {
        label: 'Keluar Sepenuhnya',
        click: () => {
          isQuitting = true;
          app.quit();
        },
      },
    ]);
    tray.setContextMenu(menu);
  };

  tray.updateMenu = updateTrayMenu;
  updateTrayMenu();

  tray.on('click', () => {
    showAndFocusWindow();
  });
}

function showAndFocusWindow() {
  if (!mainWindow || mainWindow.isDestroyed()) {
    createWindow();
    return;
  }
  if (mainWindow.isMinimized()) {
    mainWindow.restore();
  }
  mainWindow.show();
  mainWindow.focus();
}

const gotLock = app.requestSingleInstanceLock();
if (!gotLock) {
  app.quit();
} else {
  app.on('second-instance', () => {
    showAndFocusWindow();
  });

  app.whenReady().then(() => {
    createWindow();
    createTray();
  });
}

app.on('before-quit', () => {
  isQuitting = true;
});

app.on('window-all-closed', () => {
  if (process.platform !== 'darwin') {
    app.quit();
  }
});

// =========================================================================
// IPC HANDLERS
// =========================================================================

ipcMain.handle('get-config', () => ({
  ...loadConfig(),
  autoStartup: isStartupEnabled(),
}));

ipcMain.handle('save-config', async (_event, cfg) => {
  const { autoStartup, ...rest } = cfg || {};
  const saved = saveConfig(rest);

  if (typeof autoStartup === 'boolean') {
    const currentlyEnabled = isStartupEnabled();
    if (autoStartup && !currentlyEnabled) {
      await runShortcutScript(['-EnableStartup']);
    } else if (!autoStartup && currentlyEnabled) {
      await runShortcutScript(['-DisableStartup']);
    }
  }

  return {
    ...saved,
    autoStartup: isStartupEnabled(),
  };
});

ipcMain.handle('set-startup', async (_event, enabled) => {
  const res = await runShortcutScript([enabled ? '-EnableStartup' : '-DisableStartup']);
  return { ...res, autoStartup: isStartupEnabled() };
});

ipcMain.on('focus-window', () => showAndFocusWindow());

ipcMain.on('update-badge', (_event, { count, overlay16DataUrl, overlay32DataUrl, overlayDataUrl, trayDataUrl, shortcutPngs }) => {
  const num = Math.max(0, parseInt(count, 10) || 0);
  currentBadgeCount = num;
  lastOverlay16DataUrl = overlay16DataUrl || overlayDataUrl || null;
  lastOverlay32DataUrl = overlay32DataUrl || overlayDataUrl || null;

  // 1. Update bola notif biru di ikon Taskbar Windows 11 (pinned & unpinned)
  applyTaskbarOverlay();

  // 2. Update bola notif biru langsung di ikon Shortcut Desktop Windows 11 (.lnk)
  try {
    const baseIco = getUnpackedPath('assets', 'app-icon.ico');
    if (num > 0 && Array.isArray(shortcutPngs) && shortcutPngs.length > 0) {
      const badgesDir = path.join(app.getPath('userData'), 'badges');
      const badgeIcoPath = writeBadgeIco(badgesDir, num, shortcutPngs);
      if (badgeIcoPath) {
        updateDesktopShortcutIcon(badgeIcoPath);
      }
    } else if (fs.existsSync(baseIco)) {
      updateDesktopShortcutIcon(baseIco);
    }
  } catch (e) {
    console.error('Gagal memperbarui ikon shortcut desktop:', e);
  }

  // 3. Update bola notif biru di System Tray Windows 11
  if (tray && !tray.isDestroyed()) {
    if (trayDataUrl) {
      const trayImg = nativeImage.createFromDataURL(trayDataUrl);
      tray.setImage(trayImg);
    }
    tray.setToolTip(
      num > 0
        ? `Ticketting — ${num} permintaan aktif`
        : 'Ticketting — Semua antrian selesai'
    );
    if (typeof tray.updateMenu === 'function') {
      tray.updateMenu();
    }
  }
});

ipcMain.on('play-sound', () => {
  const cfg = loadConfig();
  if (cfg.soundEnabled !== false) {
    playWindowsAlertSound();
  }
});

ipcMain.on('show-notification', (_event, { title, body, ticketId, queueNumber, playSound }) => {
  const cfg = loadConfig();
  const shouldPlaySound = playSound !== false && cfg.soundEnabled !== false;

  if (shouldPlaySound) {
    playWindowsAlertSound();
  }

  if (!Notification.isSupported()) return;

  const iconPath = getUnpackedPath('assets', 'app-icon.png');
  const hasCustomWav = fs.existsSync(getUnpackedPath('assets', 'notif-sound.wav'));
  const notif = new Notification({
    title: title || 'Antrian IT Baru Masuk',
    body: body || 'Ada user perusahaan mengajukan keluhan IT baru.',
    icon: fs.existsSync(iconPath) ? iconPath : undefined,
    urgency: 'critical',
    timeoutType: 'default',
    // Jika file notif-sound.wav sudah diputar native oleh Windows SoundPlayer,
    // set silent: true agar tidak bertabrakan dengan bunyi bawaan Windows.
    silent: shouldPlaySound && hasCustomWav ? true : !shouldPlaySound,
  });

  notif.on('click', () => {
    showAndFocusWindow();
    if (mainWindow && !mainWindow.isDestroyed()) {
      mainWindow.webContents.send('notification-clicked', { ticketId, queueNumber });
    }
  });

  notif.show();

  if (mainWindow && !mainWindow.isDestroyed() && !mainWindow.isFocused()) {
    mainWindow.flashFrame(true);
  }
});

ipcMain.handle('open-external', async (_event, url) => {
  if (typeof url === 'string' && /^https?:\/\//i.test(url)) {
    await shell.openExternal(url);
    return { ok: true };
  }
  return { ok: false };
});

ipcMain.handle('save-excel-file', async (_event, { filename, data, base64 }) => {
  const defaultPath = path.join(app.getPath('downloads'), filename || 'laporan-tiket-it.xlsx');
  const { canceled, filePath } = await dialog.showSaveDialog(mainWindow, {
    title: 'Simpan Laporan Tiket IT (Microsoft Excel)',
    defaultPath,
    filters: [{ name: 'Microsoft Excel (.xlsx)', extensions: ['xlsx'] }],
  });

  if (canceled || !filePath) {
    return { ok: false, canceled: true };
  }

  const buffer = data ? Buffer.from(data) : Buffer.from(base64 || '', 'base64');
  fs.writeFileSync(filePath, buffer);
  shell.showItemInFolder(filePath);
  return { ok: true, filePath };
});

ipcMain.handle('save-csv-file', async (_event, { filename, content }) => {
  const defaultPath = path.join(app.getPath('downloads'), filename || 'laporan-tiket-it.csv');
  const { canceled, filePath } = await dialog.showSaveDialog(mainWindow, {
    title: 'Simpan Laporan Tiket IT (CSV / Excel)',
    defaultPath,
    filters: [{ name: 'CSV (Excel)', extensions: ['csv'] }],
  });

  if (canceled || !filePath) {
    return { ok: false, canceled: true };
  }

  fs.writeFileSync(filePath, content, 'utf8');
  shell.showItemInFolder(filePath);
  return { ok: true, filePath };
});

ipcMain.handle('create-desktop-shortcut', async () => {
  const res = await runShortcutScript([]);
  // Setelah shortcut dibuat, langsung pasang ikon bola notif jika ada antrian aktif
  if (res.ok && currentBadgeCount > 0 && lastShortcutIconPath) {
    const targetIcon = lastShortcutIconPath;
    lastShortcutIconPath = null;
    updateDesktopShortcutIcon(targetIcon);
  }
  return res;
});
