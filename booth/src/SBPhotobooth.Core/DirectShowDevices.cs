using System.Runtime.InteropServices;

namespace SBPhotobooth.Core;

/// <summary>DirectShow video-input device enumeration (names for the camera picker).
/// Plain COM interop — no external library. Never throws: on any failure it returns
/// an empty list and the caller falls back to a single generic webcam entry.</summary>
public static class DirectShowDevices
{
    public sealed record Device(int Index, string Name);

    public static IReadOnlyList<Device> Enumerate()
    {
        var result = new List<Device>();
        try
        {
            var enumType = Type.GetTypeFromCLSID(new Guid("62BE5D10-60EB-11d0-BD3B-00A0C911CE86")); // SystemDeviceEnum
            if (enumType is null) return result;
            var devEnum = (ICreateDevEnum)Activator.CreateInstance(enumType)!;
            var category = new Guid("860BB310-5D01-11d0-BD3B-00A0C911CE86"); // VideoInputDeviceCategory
            var hr = devEnum.CreateClassEnumerator(ref category, out var enumMoniker, 0);
            if (hr != 0 || enumMoniker is null) return result;
            var monikers = new IMoniker[1];
            var idx = 0;
            while (enumMoniker.Next(1, monikers, IntPtr.Zero) == 0)
            {
                var name = $"Camera {idx + 1}";
                try
                {
                    var iid = new Guid("55272A00-42CB-11CE-8135-00AA004BB851"); // IPropertyBag
                    monikers[0].BindToStorage(IntPtr.Zero, null, ref iid, out var bagObj);
                    if (bagObj is IPropertyBag bag && bag.Read("FriendlyName", out var val, IntPtr.Zero) == 0 && val is string s && !string.IsNullOrWhiteSpace(s))
                        name = s;
                }
                catch { /* keep the generic name */ }
                result.Add(new Device(idx, name));
                idx++;
                if (monikers[0] is not null) Marshal.ReleaseComObject(monikers[0]);
            }
        }
        catch { /* enumeration is best-effort only */ }
        return result;
    }

    [ComImport, Guid("29840822-5B84-11D0-BD3B-00A0C911CE86"), InterfaceType(ComInterfaceType.InterfaceIsIUnknown)]
    private interface ICreateDevEnum
    {
        [PreserveSig] int CreateClassEnumerator(ref Guid clsidDeviceClass, out IEnumMoniker? ppEnumMoniker, int dwFlags);
    }

    [ComImport, Guid("00000102-0000-0000-C000-000000000046"), InterfaceType(ComInterfaceType.InterfaceIsIUnknown)]
    private interface IEnumMoniker
    {
        [PreserveSig] int Next(int celt, [Out, MarshalAs(UnmanagedType.LPArray, SizeParamIndex = 0)] IMoniker[] rgelt, IntPtr pceltFetched);
        [PreserveSig] int Skip(int celt);
        [PreserveSig] int Reset();
        [PreserveSig] int Clone(out IEnumMoniker ppEnum);
    }

    [ComImport, Guid("0000000f-0000-0000-C000-000000000046"), InterfaceType(ComInterfaceType.InterfaceIsIUnknown)]
    private interface IMoniker
    {
        void GetClassID(out Guid pClassID);
        [PreserveSig] int IsDirty();
        void Load(object pStm);
        void Save(object pStm, [MarshalAs(UnmanagedType.Bool)] bool fClearDirty);
        void GetSizeMax(out long pcbSize);
        void BindToObject(object pbc, IMoniker? pmkToLeft, ref Guid riidResult, [MarshalAs(UnmanagedType.IUnknown)] out object ppvResult);
        void BindToStorage(object pbc, IMoniker? pmkToLeft, ref Guid riid, [MarshalAs(UnmanagedType.IUnknown)] out object ppvObj);
        void Reduce(object pbc, int dwReduceHowFar, ref IMoniker? ppmkToLeft, out IMoniker? ppmkReduced);
        void ComposeWith(IMoniker pmkRight, [MarshalAs(UnmanagedType.Bool)] bool fOnlyIfNotGeneric, out IMoniker ppmkComposite);
        void Enum([MarshalAs(UnmanagedType.Bool)] bool fForward, out IEnumMoniker ppenumMoniker);
        [PreserveSig] int IsEqual(IMoniker pmkOtherMoniker);
        void Hash(out int pdwHash);
        [PreserveSig] int IsRunning(object pbc, IMoniker pmkToLeft, IMoniker? pmkNewlyRunning);
        void GetTimeOfLastChange(object pbc, IMoniker? pmkToLeft, out long pFILETIME);
        void Inverse(out IMoniker ppmk);
        void CommonPrefixWith(IMoniker pmkOther, out IMoniker ppmkPrefix);
        void RelativePathTo(IMoniker pmkOther, out IMoniker ppmkRelPath);
        void GetDisplayName(object pbc, IMoniker? pmkToLeft, [MarshalAs(UnmanagedType.LPWStr)] out string ppszDisplayName);
        void ParseDisplayName(object pbc, IMoniker? pmkToLeft, [MarshalAs(UnmanagedType.LPWStr)] string pszDisplayName, out int pchEaten, out IMoniker ppmkOut);
        [PreserveSig] int IsSystemMoniker(out int pdwMkr);
    }

    [ComImport, Guid("55272A00-42CB-11CE-8135-00AA004BB851"), InterfaceType(ComInterfaceType.InterfaceIsIUnknown)]
    private interface IPropertyBag
    {
        [PreserveSig] int Read([MarshalAs(UnmanagedType.LPWStr)] string pszPropName, [MarshalAs(UnmanagedType.Struct)] out object pVar, IntPtr pErrorLog);
        void Write([MarshalAs(UnmanagedType.LPWStr)] string pszPropName, [MarshalAs(UnmanagedType.Struct)] ref object pVar);
    }
}
