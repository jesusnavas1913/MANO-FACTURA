param(
    [switch]$ListPrinters,
    [string]$PrinterName = "",
    [string]$FilePath = "",
    [string]$DocName = "MaxPOS Ticket"
)

$ErrorActionPreference = "Stop"

if ($ListPrinters) {
    try {
        $list = @()
        $printers = Get-Printer -ErrorAction SilentlyContinue
        if ($printers) {
            foreach ($p in $printers) {
                $list += [PSCustomObject]@{
                    name = [string]$p.Name
                    driver = [string]$p.DriverName
                    port = [string]$p.PortName
                    status = [string]$p.PrinterStatus
                    is_thermal = ([string]$p.Name -match 'POS|80|58|XP|Epson|TM-|SAT|Thermal|Ticket|Receipt|Bixolon|Star|3nStar|Rongta|DigitalPOS|Jaltech')
                }
            }
        }
        $out = [PSCustomObject]@{ ok = $true; printers = $list }
        $out | ConvertTo-Json -Depth 4 -Compress
        exit 0
    } catch {
        [PSCustomObject]@{ ok = $false; error = $_.Exception.Message; printers = @() } | ConvertTo-Json -Compress
        exit 1
    }
}

if ([string]::IsNullOrWhiteSpace($PrinterName) -or [string]::IsNullOrWhiteSpace($FilePath)) {
    [PSCustomObject]@{ ok = $false; error = "Falta PrinterName o FilePath" } | ConvertTo-Json -Compress
    exit 1
}

if (-not (Test-Path -LiteralPath $FilePath)) {
    [PSCustomObject]@{ ok = $false; error = "Archivo ESC/POS no encontrado" } | ConvertTo-Json -Compress
    exit 1
}

$code = @"
using System;
using System.IO;
using System.Runtime.InteropServices;

public class MaxPosRawPrinter {
    [StructLayout(LayoutKind.Sequential, CharSet = CharSet.Unicode)]
    public class DOCINFOA {
        [MarshalAs(UnmanagedType.LPWStr)] public string pDocName;
        [MarshalAs(UnmanagedType.LPWStr)] public string pOutputFile;
        [MarshalAs(UnmanagedType.LPWStr)] public string pDataType;
    }

    [DllImport("winspool.Drv", EntryPoint = "OpenPrinterW", SetLastError = true, CharSet = CharSet.Unicode, ExactSpelling = true)]
    public static extern bool OpenPrinter(string szPrinter, out IntPtr hPrinter, IntPtr pd);

    [DllImport("winspool.Drv", EntryPoint = "ClosePrinter", SetLastError = true, ExactSpelling = true)]
    public static extern bool ClosePrinter(IntPtr hPrinter);

    [DllImport("winspool.Drv", EntryPoint = "StartDocPrinterW", SetLastError = true, CharSet = CharSet.Unicode, ExactSpelling = true)]
    public static extern bool StartDocPrinter(IntPtr hPrinter, Int32 level, [In, MarshalAs(UnmanagedType.LPStruct)] DOCINFOA di);

    [DllImport("winspool.Drv", EntryPoint = "EndDocPrinter", SetLastError = true, ExactSpelling = true)]
    public static extern bool EndDocPrinter(IntPtr hPrinter);

    [DllImport("winspool.Drv", EntryPoint = "StartPagePrinter", SetLastError = true, ExactSpelling = true)]
    public static extern bool StartPagePrinter(IntPtr hPrinter);

    [DllImport("winspool.Drv", EntryPoint = "EndPagePrinter", SetLastError = true, ExactSpelling = true)]
    public static extern bool EndPagePrinter(IntPtr hPrinter);

    [DllImport("winspool.Drv", EntryPoint = "WritePrinter", SetLastError = true, ExactSpelling = true)]
    public static extern bool WritePrinter(IntPtr hPrinter, IntPtr pBytes, Int32 dwCount, out Int32 dwWritten);

    public static string SendBytes(string printerName, byte[] bytes, string docName) {
        IntPtr hPrinter = IntPtr.Zero;
        DOCINFOA di = new DOCINFOA();
        di.pDocName = string.IsNullOrEmpty(docName) ? "MaxPOS Ticket" : docName;
        di.pDataType = "RAW";

        if (!OpenPrinter(printerName, out hPrinter, IntPtr.Zero)) {
            return "No se pudo abrir la impresora '" + printerName + "' (Win32 error " + Marshal.GetLastWin32Error() + ")";
        }
        try {
            if (!StartDocPrinter(hPrinter, 1, di)) {
                return "Error StartDocPrinter (Win32 error " + Marshal.GetLastWin32Error() + ")";
            }
            try {
                if (!StartPagePrinter(hPrinter)) {
                    return "Error StartPagePrinter (Win32 error " + Marshal.GetLastWin32Error() + ")";
                }
                IntPtr pUnmanaged = Marshal.AllocCoTaskMem(bytes.Length);
                try {
                    Marshal.Copy(bytes, 0, pUnmanaged, bytes.Length);
                    Int32 written = 0;
                    if (!WritePrinter(hPrinter, pUnmanaged, bytes.Length, out written)) {
                        return "Error WritePrinter (Win32 error " + Marshal.GetLastWin32Error() + ")";
                    }
                } finally {
                    Marshal.FreeCoTaskMem(pUnmanaged);
                }
                EndPagePrinter(hPrinter);
            } finally {
                EndDocPrinter(hPrinter);
            }
        } finally {
            ClosePrinter(hPrinter);
        }
        return "";
    }
}
"@

try {
    if (-not ("MaxPosRawPrinter" -as [type])) {
        Add-Type -TypeDefinition $code -Language CSharp
    }
    $bytes = [System.IO.File]::ReadAllBytes($FilePath)
    $err = [MaxPosRawPrinter]::SendBytes($PrinterName, $bytes, $DocName)
    if ($err -ne "") {
        [PSCustomObject]@{ ok = $false; error = $err } | ConvertTo-Json -Compress
        exit 1
    }
    [PSCustomObject]@{ ok = $true; printer = $PrinterName; bytes = $bytes.Length } | ConvertTo-Json -Compress
    exit 0
} catch {
    [PSCustomObject]@{ ok = $false; error = $_.Exception.Message } | ConvertTo-Json -Compress
    exit 1
}

