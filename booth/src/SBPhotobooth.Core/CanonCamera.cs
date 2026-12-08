using System.Collections.Concurrent;

namespace SBPhotobooth.Core;

/// <summary>Canon DSLR provider (M2) over the operator's own EDSDKbridge.dll.
/// EDSDK is thread-affine: every bridge call happens on one dedicated worker
/// thread that also pumps SDK events (EDSBrige_PumpEvents) — the UI never calls
/// the bridge directly. Live view frames are EVF JPEGs copied out of a reusable
/// 4 MB buffer; a still is captured to a temp file by the bridge (it waits for
/// the camera and transfers the image), read back as bytes, and deleted.
/// Compile-verified on Linux; first run on the operator's PC with their Canon
/// camera is the on-hardware test. All failures surface as plain messages.</summary>
public sealed class CanonCameraProvider : ICameraProvider
{
    public string Name => _cameraName is null ? "Canon DSLR (EDSDK)" : $"Canon { _cameraName}";
    public bool IsSimulated => false;
    public byte[]? LatestFrame { get; private set; }
    public Exception? LastError { get; private set; }

    private string? _cameraName;
    private Thread? _thread;
    private volatile bool _running;
    private readonly BlockingCollection<Action> _jobs = new();
    private readonly string _tmpDir;

    public CanonCameraProvider()
    {
        _tmpDir = Path.Combine(Path.GetTempPath(), "SBPhotobooth", "canon");
        Directory.CreateDirectory(_tmpDir);
    }

    /// <summary>True when the bridge DLLs sit next to the running .exe.</summary>
    public static bool BridgeAvailable() =>
        File.Exists(Path.Combine(AppContext.BaseDirectory, "EDSDKbridge.dll")) &&
        File.Exists(Path.Combine(AppContext.BaseDirectory, "EDSDK.dll"));

    public Task StartLiveViewAsync(CancellationToken ct)
    {
        if (_running) return Task.CompletedTask;
        if (!BridgeAvailable())
            throw new InvalidOperationException("Canon bridge not found: copy EDSDKbridge.dll and EDSDK.dll next to SBPhotobooth.exe, then restart the app.");
        _running = true;
        var started = new TaskCompletionSource<bool>();
        _thread = new Thread(() => Worker(started)) { IsBackground = true, Name = "Canon SDK thread" };
        _thread.Start();
        return started.Task;
    }

    private void Worker(TaskCompletionSource<bool> started)
    {
        var frame = new byte[4 * 1024 * 1024];
        try
        {
            if (CanonBridge.EDSBrige_Open() == 0)
            {
                var err = CanonBridge.EDSBrige_GetLastError();
                throw new InvalidOperationException($"The Canon camera did not open (EDSDK error {err}). Check the camera is on, connected by USB, and that EOS Utility / EOS Webcam Utility are closed.");
            }
            _cameraName = CanonBridge.TryGetCameraName();
            if (CanonBridge.EDSBrige_StartLiveView() == 0)
                throw new InvalidOperationException("Live view did not start on the Canon camera.");
            started.TrySetResult(true);
        }
        catch (Exception ex)
        {
            LastError = ex;
            started.TrySetException(ex);
            _running = false;
            return;
        }

        while (_running)
        {
            try
            {
                CanonBridge.EDSBrige_PumpEvents();
                while (_jobs.TryTake(out var job, 0)) job();
                var n = CanonBridge.EDSBrige_GetLiveViewFrame(frame, frame.Length);
                if (n > 0 && n <= frame.Length)
                {
                    var copy = new byte[n];
                    Array.Copy(frame, copy, n);
                    LatestFrame = copy;
                }
            }
            catch (Exception ex) { LastError = ex; }
            Thread.Sleep(33);
        }

        try { CanonBridge.EDSBrige_StopLiveView(); } catch { }
        try { CanonBridge.EDSBrige_Close(); } catch { }
        try { CanonBridge.EDSBrige_Dispose(); } catch { }
    }

    public Task StopLiveViewAsync()
    {
        _running = false;
        _thread?.Join(TimeSpan.FromSeconds(3));
        _thread = null;
        return Task.CompletedTask;
    }

    public async Task<byte[]> CaptureAsync(CancellationToken ct)
    {
        if (!_running) await StartLiveViewAsync(ct);
        var tcs = new TaskCompletionSource<byte[]>(TaskCreationOptions.RunContinuationsAsynchronously);
        _jobs.Add(() =>
        {
            try
            {
                var path = Path.Combine(_tmpDir, Guid.NewGuid().ToString("N") + ".jpg");
                if (CanonBridge.EDSBrige_CapturePhoto(path) == 0)
                {
                    var err = CanonBridge.EDSBrige_GetLastError();
                    throw new InvalidOperationException($"Capture failed (EDSDK error {err}).");
                }
                if (!File.Exists(path)) throw new InvalidOperationException("The camera did not deliver a photo file.");
                var bytes = File.ReadAllBytes(path);
                try { File.Delete(path); } catch { }
                tcs.TrySetResult(bytes);
            }
            catch (Exception ex) { tcs.TrySetException(ex); }
        });
        return await tcs.Task;
    }

    public void Dispose() { _ = StopLiveViewAsync(); }
}
