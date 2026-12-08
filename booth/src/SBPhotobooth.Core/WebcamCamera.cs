using OpenCvSharp;

namespace SBPhotobooth.Core;

/// <summary>Real webcam provider (M2): DirectShow capture via OpenCvSharp, one
/// specific device index (the picker enumerates devices by name — index 0 is NOT
/// assumed to be the webcam; virtual devices like EOS Webcam Utility also appear).
/// CaptureAsync auto-starts the device when live view is not running (the review
/// screen's retake path depends on this — BUG-012), and stills skip warm-up black
/// frames: the first frame whose mean brightness clears a small threshold wins.</summary>
public sealed class WebcamCameraProvider : ICameraProvider
{
    private readonly int _deviceIndex;
    private readonly string _deviceName;

    public WebcamCameraProvider(int deviceIndex = 0, string deviceName = "Webcam (DirectShow)")
    {
        _deviceIndex = deviceIndex;
        _deviceName = deviceName;
    }

    public string Name => _deviceName;
    public bool IsSimulated => false;
    public byte[]? LatestFrame { get; private set; }
    public Exception? LastError { get; private set; }

    private VideoCapture? _cap;
    private CancellationTokenSource? _loop;
    private readonly object _gate = new();

    private VideoCapture EnsureStarted()
    {
        lock (_gate)
        {
            if (_cap is not null) return _cap;
            var cap = new VideoCapture(_deviceIndex, VideoCaptureAPIs.DSHOW);
            if (!cap.IsOpened())
            {
                cap.Dispose();
                throw new InvalidOperationException($"Camera \"{_deviceName}\" could not be opened. Check it is plugged in and not used by another app.");
            }
            cap.Set(VideoCaptureProperties.FrameWidth, 1920);
            cap.Set(VideoCaptureProperties.FrameHeight, 1080);
            _cap = cap;
            return cap;
        }
    }

    public Task StartLiveViewAsync(CancellationToken ct)
    {
        EnsureStarted();
        _loop = CancellationTokenSource.CreateLinkedTokenSource(ct);
        _ = Task.Run(() =>
        {
            using var mat = new Mat();
            while (!_loop!.IsCancellationRequested)
            {
                try
                {
                    bool ok;
                    lock (_gate) { ok = _cap!.Read(mat); }
                    if (ok && !mat.Empty())
                    {
                        Cv2.ImEncode(".jpg", mat, out var buf, new ImageEncodingParam(ImwriteFlags.JpegQuality, 80));
                        LatestFrame = buf;
                    }
                }
                catch (Exception ex) { LastError = ex; break; }
                try { Task.Delay(66, _loop.Token).Wait(_loop.Token); } catch { break; }
            }
        });
        return Task.CompletedTask;
    }

    public Task StopLiveViewAsync()
    {
        _loop?.Cancel();
        lock (_gate) { _cap?.Release(); _cap?.Dispose(); _cap = null; }
        return Task.CompletedTask;
    }

    public Task<byte[]> CaptureAsync(CancellationToken ct)
    {
        var cap = EnsureStarted(); // retake path: live view may be stopped (BUG-012)
        using var mat = new Mat();
        byte[]? best = null;
        for (var attempt = 0; attempt < 15; attempt++)
        {
            bool ok;
            lock (_gate) { ok = cap.Read(mat); }
            if (!ok || mat.Empty()) continue;
            Cv2.ImEncode(".jpg", mat, out var buf, new ImageEncodingParam(ImwriteFlags.JpegQuality, 92));
            best = buf;
            // Skip warm-up black frames (BUG-012): a real scene is never this dark.
            if (Cv2.Mean(mat).Val0 > 10) break;
        }
        if (best is null) throw new InvalidOperationException($"Camera \"{_deviceName}\" returned no frames — try again.");
        return Task.FromResult(best);
    }

    public void Dispose() { _ = StopLiveViewAsync(); }
}
