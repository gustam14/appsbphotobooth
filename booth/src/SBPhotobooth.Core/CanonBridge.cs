using System.Runtime.InteropServices;
using System.Text;

namespace SBPhotobooth.Core;

/// <summary>P/Invoke surface of the operator's own EDSDKbridge.dll — the C bridge
/// they built for their earlier Flutter booth, wrapping Canon EDSDK 13.20.10.
/// Signatures verified 2026-12-08 by inspecting the DLL's exports, its internal
/// CameraManager symbols, and the wrapper disassembly:
///   GetCameraName(buffer, size) -> 0 on success; GetLiveViewFrame(buffer, size)
///   -> byte count; CapturePhoto takes a UTF-8 file path; the rest are no-arg or
///   single-int wrappers returning 1/0 for bool. "EDSBrige" spelling is the DLL's
///   own (sic) and must match exactly.
/// The DLLs (EDSDKbridge.dll + EDSDK.dll) are the operator's licensed Canon SDK
/// material: they sit next to the .exe, are loaded at runtime, and are NEVER
/// committed to source control.</summary>
internal static class CanonBridge
{
    private const string Dll = "EDSDKbridge.dll";

    [DllImport(Dll, CallingConvention = CallingConvention.Cdecl)] public static extern int EDSBrige_Open();
    [DllImport(Dll, CallingConvention = CallingConvention.Cdecl)] public static extern int EDSBrige_Close();
    [DllImport(Dll, CallingConvention = CallingConvention.Cdecl)] public static extern void EDSBrige_Dispose();
    [DllImport(Dll, CallingConvention = CallingConvention.Cdecl)] public static extern int EDSBrige_StartLiveView();
    [DllImport(Dll, CallingConvention = CallingConvention.Cdecl)] public static extern int EDSBrige_StopLiveView();
    [DllImport(Dll, CallingConvention = CallingConvention.Cdecl)] public static extern int EDSBrige_IsLiveViewActive();
    [DllImport(Dll, CallingConvention = CallingConvention.Cdecl)] public static extern void EDSBrige_PumpEvents();
    [DllImport(Dll, CallingConvention = CallingConvention.Cdecl)] public static extern int EDSBrige_GetLastError();

    [DllImport(Dll, CallingConvention = CallingConvention.Cdecl)]
    public static extern int EDSBrige_GetCameraName(byte[] buffer, int bufferSize);

    [DllImport(Dll, CallingConvention = CallingConvention.Cdecl)]
    public static extern int EDSBrige_GetLiveViewFrame(byte[] buffer, int bufferSize);

    [DllImport(Dll, CallingConvention = CallingConvention.Cdecl, CharSet = CharSet.Ansi, BestFitMapping = false)]
    public static extern int EDSBrige_CapturePhoto([MarshalAs(UnmanagedType.LPUTF8Str)] string savePathUtf8);

    [DllImport(Dll, CallingConvention = CallingConvention.Cdecl)] public static extern int EDSBrige_GetPropertyInt(uint propertyId);
    [DllImport(Dll, CallingConvention = CallingConvention.Cdecl)] public static extern int EDSBrige_SetPropertyInt(uint propertyId, int value);
    [DllImport(Dll, CallingConvention = CallingConvention.Cdecl)] public static extern int EDSBrige_SetISO(int valueCode);
    [DllImport(Dll, CallingConvention = CallingConvention.Cdecl)] public static extern int EDSBrige_SetAperture(int valueCode);
    [DllImport(Dll, CallingConvention = CallingConvention.Cdecl)] public static extern int EDSBrige_SetShutterSpeed(int valueCode);
    [DllImport(Dll, CallingConvention = CallingConvention.Cdecl)] public static extern int EDSBrige_SetWhiteBalance(int valueCode);

    public static string? TryGetCameraName()
    {
        var buf = new byte[256];
        return EDSBrige_GetCameraName(buf, buf.Length) == 0
            ? Encoding.UTF8.GetString(buf).TrimEnd('\0').Trim() is { Length: > 0 } s ? s : null
            : null;
    }
}
