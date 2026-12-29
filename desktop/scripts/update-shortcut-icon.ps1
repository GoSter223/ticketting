param(
    [Parameter(Mandatory = $true)]
    [string]$IconPath
)

$ErrorActionPreference = 'Stop'

if (-not (Test-Path -LiteralPath $IconPath)) {
    exit 0
}

$desktopLnk = Join-Path ([Environment]::GetFolderPath('Desktop')) 'Ticketting.lnk'
if (-not (Test-Path -LiteralPath $desktopLnk)) {
    $desktopLnk = Join-Path ([Environment]::GetFolderPath('Desktop')) 'IT Support Ticketing.lnk'
}
if (-not (Test-Path -LiteralPath $desktopLnk)) {
    exit 0
}

# Gunakan IShellLinkW + IPersistFile (BUKAN WScript.Shell) agar properti System.AppUserModel.ID tetap utuh!
Add-Type -TypeDefinition @"
using System;
using System.Runtime.InteropServices;
using System.Runtime.InteropServices.ComTypes;
using System.Text;

namespace ShortcutIconUpdater {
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

    public static class Updater {
        [DllImport("shell32.dll", CharSet = CharSet.Unicode)]
        private static extern void SHChangeNotify(uint wEventId, uint uFlags, string dwItem1, IntPtr dwItem2);

        public static void UpdateIcon(string lnkPath, string newIconPath) {
            var link = (IShellLinkW)new ShellLink();
            var file = (IPersistFile)link;
            file.Load(lnkPath, 2); // STGM_READWRITE
            var currentIcon = new StringBuilder(520);
            int idx;
            link.GetIconLocation(currentIcon, currentIcon.Capacity, out idx);
            if (!string.Equals(currentIcon.ToString(), newIconPath, StringComparison.OrdinalIgnoreCase) || idx != 0) {
                link.SetIconLocation(newIconPath, 0);
                file.Save(lnkPath, true);
            }
            // SHCNE_UPDATEITEM = 0x00002000, SHCNF_PATHW | SHCNF_FLUSH = 0x1005
            SHChangeNotify(0x00002000, 0x1005, lnkPath, IntPtr.Zero);
        }
    }
}
"@

[ShortcutIconUpdater.Updater]::UpdateIcon($desktopLnk, $IconPath)
