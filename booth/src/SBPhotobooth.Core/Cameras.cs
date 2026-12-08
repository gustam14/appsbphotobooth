using SkiaSharp;

namespace SBPhotobooth.Core;

/// <summary>Camera abstraction (architecture: one provider per brand, isolated so a
/// vendor SDK crash cannot kill the booth). Frame = encoded JPEG bytes.</summary>
public interface ICameraProvider : IDisposable
{
    string Name { get; }
    bool IsSimulated { get; }
    Task StartLiveViewAsync(CancellationToken ct);
    Task StopLiveViewAsync();
    /// <summary>Latest live-view frame as JPEG bytes (null until the first frame).</summary>
    byte[]? LatestFrame { get; }
    /// <summary>Capture a full-quality still and return its JPEG bytes.</summary>
    Task<byte[]> CaptureAsync(CancellationToken ct);
}

/// <summary>Development camera: renders animated frames with SkiaSharp so the whole
/// booth loop runs on any machine with no hardware attached. The UI labels it
/// SIMULATED everywhere — it is never presented as a real camera.</summary>
public sealed class SimulatedCameraProvider : ICameraProvider
{
    public string Name => "Simulated Camera (development)";
    public bool IsSimulated => true;
    public byte[]? LatestFrame { get; private set; }
    /// <summary>Last render-loop failure, if any (surfaced instead of failing silently).</summary>
    public Exception? LastError { get; private set; }
    private CancellationTokenSource? _loop;
    private int _tick;

    public Task StartLiveViewAsync(CancellationToken ct)
    {
        _loop = CancellationTokenSource.CreateLinkedTokenSource(ct);
        _ = Task.Run(async () =>
        {
            while (!_loop!.IsCancellationRequested)
            {
                try { LatestFrame = RenderFrame(960, 540, still: false); }
                catch (Exception ex) { LastError = ex; break; }
                try { await Task.Delay(66, _loop.Token); } catch { break; }
            }
        });
        return Task.CompletedTask;
    }

    public Task StopLiveViewAsync() { _loop?.Cancel(); return Task.CompletedTask; }

    public Task<byte[]> CaptureAsync(CancellationToken ct) =>
        Task.FromResult(RenderFrame(1600, 900, still: true));

    private byte[] RenderFrame(int w, int h, bool still)
    {
        var tick = Interlocked.Increment(ref _tick);
        using var bmp = new SKBitmap(w, h);
        using var canvas = new SKCanvas(bmp);
        var hue = (tick * 3 + (still ? 120 : 0)) % 360;
        canvas.Clear(HSV(hue, 0.45f, 0.55f));
        using var paint = new SKPaint { Color = SKColors.White, IsAntialias = true, TextAlign = SKTextAlign.Center, Typeface = SKTypeface.Default, TextSize = h / 9f };
        var label = still ? "SIMULATED PHOTO" : "SIMULATED LIVE VIEW";
        canvas.DrawText(label, w / 2f, h / 2f, paint);
        paint.TextSize = h / 22f;
        canvas.DrawText(DateTime.Now.ToString("HH:mm:ss"), w / 2f, h / 2f + h / 8f, paint);
        using var img = SKImage.FromBitmap(bmp);
        using var data = img.Encode(SKEncodedImageFormat.Jpeg, 88);
        return data.ToArray();
    }

    private static SKColor HSV(float h, float s, float v)
    {
        var c = v * s; var x = c * (1 - Math.Abs((h / 60f % 2) - 1)); var m = v - c;
        float r = 0, g = 0, b = 0;
        if (h < 60) (r, g, b) = (c, x, 0); else if (h < 120) (r, g, b) = (x, c, 0);
        else if (h < 180) (r, g, b) = (0, c, x); else if (h < 240) (r, g, b) = (0, x, c);
        else if (h < 300) (r, g, b) = (x, 0, c); else (r, g, b) = (c, 0, x);
        return new SKColor((byte)((r + m) * 255), (byte)((g + m) * 255), (byte)((b + m) * 255));
    }

    public void Dispose() => _loop?.Cancel();
}

/// <summary>Real webcam via DirectShow/Media Foundation lands here in M2 — it needs
/// Windows hardware testing, so the skeleton ships with the simulated provider and
/// this explicit placeholder instead of a fake "webcam" that does nothing.</summary>
public sealed class WebcamCameraProvider : ICameraProvider
{
    public string Name => "Webcam (DirectShow)";
    public bool IsSimulated => false;
    public byte[]? LatestFrame => null;
    public Task StartLiveViewAsync(CancellationToken ct) => throw new NotImplementedException("Webcam provider is implemented in M2 with on-hardware testing.");
    public Task StopLiveViewAsync() => Task.CompletedTask;
    public Task<byte[]> CaptureAsync(CancellationToken ct) => throw new NotImplementedException("Webcam provider is implemented in M2 with on-hardware testing.");
    public void Dispose() { }
}
