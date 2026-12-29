param(
    [switch]$EnableStartup,
    [switch]$DisableStartup,
    [switch]$Packaged,
    [string]$ExePath = ''
)

$ErrorActionPreference = 'Stop'

$desktopDir = Split-Path -Parent $PSScriptRoot
if ($Packaged -and $ExePath -and (Test-Path -LiteralPath $ExePath)) {
    $targetExe = $ExePath
    $workDir = Split-Path -Parent $ExePath
    $baseArgs = ''
    $startupArgs = '--autostart'
} else {
    $targetExe = Join-Path $desktopDir 'node_modules\electron\dist\electron.exe'
    $workDir = $desktopDir
    $baseArgs = "`"$desktopDir`""
    $startupArgs = "`"$desktopDir`" --autostart"
    if (-not (Test-Path $targetExe)) {
        throw "Electron binary belum terpasang di $targetExe. Jalankan 'node node_modules/electron/install.js' terlebih dahulu."
    }
}
$iconPath = Join-Path $desktopDir 'assets\app-icon.ico'
$appUserModelId = 'id.company.it.ticketing.desktop'

Add-Type -TypeDefinition @"
using System;
using System.Runtime.InteropServices;
using System.Runtime.InteropServices.ComTypes;
using System.Text;

namespace ShortcutHelper2 {
    [ComImport, Guid("00021401-0000-0000-C000-000000000046")]
    internal class ShellLink { }

    [ComImport, InterfaceType(ComInterfaceType.InterfaceIsIUnknown), Guid("000214F9-0000-0000-C000-000000000046")]
    internal interface IShellLinkW {
        void GetPath([Out, MarshalAs(UnmanagedType.LPWStr)] StringBuilder pszFile, int cchMaxPath, IntPtr pfd, uint fFlags);
        void GetIDList(out IntPtr ppidl);
        void SetIDList(IntPtr pidl);
        void GetDescription([Out, MarshalAs(UnmanagedType.LPWStr)] StringBuilder pszName, int cchMaxName);
        void SetDescription([MarshalAs(UnmanagedType.LPWStr)] string pszName);
        void GetWorkingDirectory([Out, MarshalAs(UnmanagedType.LPWStr)] StringBuilder pszDir, int cchMaxPath);
        void SetWorkingDirectory([MarshalAs(UnmanagedType.LPWStr)] string pszDir);
        void GetArguments([Out, MarshalAs(UnmanagedType.LPWStr)] StringBuilder pszArgs, int cchMaxPath);
        void SetArguments([MarshalAs(UnmanagedType.LPWStr)] string pszArgs);
        void GetHotkey(out short pwHotkey);
        void SetHotkey(short wHotkey);
        void GetShowCmd(out int piShowCmd);
        void SetShowCmd(int iShowCmd);
        void GetIconLocation([Out, MarshalAs(UnmanagedType.LPWStr)] StringBuilder pszIconPath, int cchIconPath, out int piIcon);
        void SetIconLocation([MarshalAs(UnmanagedType.LPWStr)] string pszIconPath, int iIcon);
        void SetRelativePath([MarshalAs(UnmanagedType.LPWStr)] string pszPathRel, uint dwReserved);
        void Resolve(IntPtr hwnd, uint fFlags);
        void SetPath([MarshalAs(UnmanagedType.LPWStr)] string pszFile);
    }

    [StructLayout(LayoutKind.Sequential, Pack = 4)]
    internal struct PROPERTYKEY {
        public Guid fmtid;
        public uint pid;
    }

    [StructLayout(LayoutKind.Explicit, Size = 24)]
    internal struct PROPVARIANT {
        [FieldOffset(0)] public ushort vt;
        [FieldOffset(8)] public IntPtr pwszVal;
    }

    [ComImport, InterfaceType(ComInterfaceType.InterfaceIsIUnknown), Guid("886D8EEB-8CF2-4446-8D02-CDBA1DBDCF99")]
    internal interface IPropertyStore {
        uint GetCount(out uint cProps);
        uint GetAt(uint iProp, out PROPERTYKEY pkey);
        uint GetValue(ref PROPERTYKEY key, out PROPVARIANT pv);
        uint SetValue(ref PROPERTYKEY key, ref PROPVARIANT pv);
        uint Commit();
    }

    public static class Creator {
        [DllImport("ole32.dll")]
        private static extern int PropVariantClear(ref PROPVARIANT pvar);

        [DllImport("shell32.dll", CharSet = CharSet.Unicode)]
        private static extern void SHChangeNotify(uint wEventId, uint uFlags, string dwItem1, IntPtr dwItem2);

        private static readonly Guid AppUserModelFmt = new Guid("9F4C2855-9F79-4B39-A8D0-E1D42DE1D5F3");

        private static void SetStringProp(IPropertyStore store, uint pid, string value) {
            var key = new PROPERTYKEY { fmtid = AppUserModelFmt, pid = pid };
            var pv = new PROPVARIANT {
                vt = 31, // VT_LPWSTR
                pwszVal = Marshal.StringToCoTaskMemUni(value)
            };
            try {
                store.SetValue(ref key, ref pv);
            } finally {
                PropVariantClear(ref pv);
            }
        }

        public static void CreateShortcut(
            string lnkPath,
            string target,
            string args,
            string workDir,
            string desc,
            string icon,
            string appId,
            int showCmd
        ) {
            var link = (IShellLinkW)new ShellLink();
            link.SetPath(target);
            link.SetArguments(args);
            link.SetWorkingDirectory(workDir);
            link.SetDescription(desc);
            link.SetShowCmd(showCmd);
            if (!string.IsNullOrEmpty(icon)) {
                link.SetIconLocation(icon, 0);
            }

            var store = (IPropertyStore)link;
            SetStringProp(store, 5, appId); // System.AppUserModel.ID
            var relaunch = string.IsNullOrEmpty(args) ? ("\"" + target + "\"") : ("\"" + target + "\" " + args);
            SetStringProp(store, 2, relaunch); // System.AppUserModel.RelaunchCommand
            SetStringProp(store, 4, "Ticketting"); // System.AppUserModel.RelaunchDisplayNameResource
            if (!string.IsNullOrEmpty(icon)) {
                SetStringProp(store, 3, icon + ",0"); // System.AppUserModel.RelaunchIconResource
            }
            store.Commit();

            var file = (IPersistFile)link;
            file.Save(lnkPath, true);
            SHChangeNotify(0x00002000, 0x1005, lnkPath, IntPtr.Zero);
        }

        public static string ReadAppUserModelId(string lnkPath) {
            var link = (IShellLinkW)new ShellLink();
            var file = (IPersistFile)link;
            file.Load(lnkPath, 0);
            var store = (IPropertyStore)link;
            var key = new PROPERTYKEY { fmtid = AppUserModelFmt, pid = 5 };
            PROPVARIANT pv;
            store.GetValue(ref key, out pv);
            try {
                if (pv.vt == 31 && pv.pwszVal != IntPtr.Zero) {
                    return Marshal.PtrToStringUni(pv.pwszVal);
                }
                return "";
            } finally {
                PropVariantClear(ref pv);
            }
        }
    }
}
"@

$startupDir = [Environment]::GetFolderPath('Startup')
$startupLnk = Join-Path $startupDir 'Ticketting.lnk'
$legacyStartupLnk = Join-Path $startupDir 'IT Support Ticketing.lnk'

if ($DisableStartup) {
    if (Test-Path $startupLnk) {
        Remove-Item -LiteralPath $startupLnk -Force
    }
    if (Test-Path $legacyStartupLnk) {
        Remove-Item -LiteralPath $legacyStartupLnk -Force
    }
    Write-Host "Startup otomatis Windows dinonaktifkan."
    exit 0
}

$iconArg = if (Test-Path $iconPath) { $iconPath } else { '' }

# 1. Shortcut Desktop
$desktopLnk = Join-Path ([Environment]::GetFolderPath('Desktop')) 'Ticketting.lnk'
[ShortcutHelper2.Creator]::CreateShortcut(
    $desktopLnk,
    $targetExe,
    $baseArgs,
    $workDir,
    'Ticketting',
    $iconArg,
    $appUserModelId,
    1
)

# 2. Shortcut Start Menu
$startMenuDir = Join-Path $env:APPDATA 'Microsoft\Windows\Start Menu\Programs'
$startMenuLnk = Join-Path $startMenuDir 'Ticketting.lnk'
[ShortcutHelper2.Creator]::CreateShortcut(
    $startMenuLnk,
    $targetExe,
    $baseArgs,
    $workDir,
    'Ticketting',
    $iconArg,
    $appUserModelId,
    1
)

# 3. Jika sudah ada shortcut ter-pin di Taskbar, perbarui AppUserModelID-nya agar menyatu jadi 1 ikon
$taskbarLnk = Join-Path $env:APPDATA 'Microsoft\Internet Explorer\Quick Launch\User Pinned\TaskBar\Ticketting.lnk'
if (Test-Path -LiteralPath $taskbarLnk) {
    [ShortcutHelper2.Creator]::CreateShortcut(
        $taskbarLnk,
        $targetExe,
        $baseArgs,
        $workDir,
        'Ticketting',
        $iconArg,
        $appUserModelId,
        1
    )
}

# 4. Opsional: Startup Windows
if ($EnableStartup) {
    if (Test-Path $legacyStartupLnk) {
        Remove-Item -LiteralPath $legacyStartupLnk -Force
    }
    [ShortcutHelper2.Creator]::CreateShortcut(
        $startupLnk,
        $targetExe,
        $startupArgs,
        $workDir,
        'Ticketting (Startup Background)',
        $iconArg,
        $appUserModelId,
        7
    )
}

$verifyId = [ShortcutHelper2.Creator]::ReadAppUserModelId($desktopLnk)
Write-Host "Shortcut siap (AppUserModelID=$verifyId)."
