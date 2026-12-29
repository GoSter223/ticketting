const { contextBridge, ipcRenderer } = require('electron');

contextBridge.exposeInMainWorld('itDesktop', {
  getConfig: () => ipcRenderer.invoke('get-config'),
  saveConfig: (cfg) => ipcRenderer.invoke('save-config', cfg),
  setStartup: (enabled) => ipcRenderer.invoke('set-startup', enabled),
  updateBadge: (payload) => ipcRenderer.send('update-badge', payload),
  showNotification: (payload) => ipcRenderer.send('show-notification', payload),
  playSound: () => ipcRenderer.send('play-sound'),
  openExternal: (url) => ipcRenderer.invoke('open-external', url),
  saveExcelFile: (payload) => ipcRenderer.invoke('save-excel-file', payload),
  saveCsvFile: (payload) => ipcRenderer.invoke('save-csv-file', payload),
  createDesktopShortcut: () => ipcRenderer.invoke('create-desktop-shortcut'),
  focusWindow: () => ipcRenderer.send('focus-window'),
  onNotificationClick: (cb) => {
    ipcRenderer.removeAllListeners('notification-clicked');
    ipcRenderer.on('notification-clicked', (_event, data) => cb(data));
  },
  onTrayCommand: (cb) => {
    ipcRenderer.removeAllListeners('tray-command');
    ipcRenderer.on('tray-command', (_event, cmd) => cb(cmd));
  },
});
