using System.IO;
using System.Windows;
using System.Windows.Controls;
using System.Windows.Media.Imaging;
using System.Windows.Threading;
using SBPhotobooth.Core;

namespace SBPhotobooth.Booth.Views;

public partial class CaptureView : UserControl
{
    public event Action<LocalSession>? Finished;
    public event Action<LocalSession>? RetakeFinished;
    public event Action? Cancelled;

    private readonly EventDto _event;
    private readonly CancellationTokenSource _cts = new();
    private readonly DispatcherTimer _timer = new() { Interval = TimeSpan.FromMilliseconds(80) };
    private LocalSession? _retakeSession;
    private int _retakeSlot = -1;

    /// <summary>Retake mode (BUG-014): one slot is re-shot with the full guest
    /// experience — live view plus the 3-2-1 countdown — then RetakeFinished fires
    /// and the caller returns to the review screen.</summary>
    public void BeginRetake(LocalSession session, int slot)
    {
        _retakeSession = session;
        _retakeSlot = slot;
        ShootBtn.Content = "Retake photo";
        StepText.Text = $"Retake photo {slot + 1} — get ready…";
    }

    public CaptureView(EventDto ev)
    {
        InitializeComponent();
        _event = ev;
        SimBadge.Visibility = Services.Camera.IsSimulated ? Visibility.Visible : Visibility.Collapsed;
        Loaded += async (_, _) =>
        {
            await Services.Camera.StartLiveViewAsync(_cts.Token);
            _timer.Tick += (_, _) => ShowFrame(Services.Camera.LatestFrame);
            _timer.Start();
        };
        Unloaded += (_, _) => { _timer.Stop(); _ = Services.Camera.StopLiveViewAsync(); };
    }

    private void ShowFrame(byte[]? jpeg)
    {
        if (jpeg == null) return;
        try
        {
            var img = new BitmapImage();
            using var ms = new MemoryStream(jpeg);
            img.BeginInit(); img.CacheOption = BitmapCacheOption.OnLoad; img.StreamSource = ms; img.EndInit();
            LiveImage.Source = img;
        }
        catch { /* a torn frame is skipped; the next one lands in 80ms */ }
    }

    private async void Shoot_Click(object sender, RoutedEventArgs e)
    {
        ShootBtn.IsEnabled = false;
        if (_retakeSession is not null)
        {
            try
            {
                StepText.Text = $"Retaking photo {_retakeSlot + 1}";
                for (var c = 3; c >= 1; c--)
                {
                    CountdownText.Text = c.ToString();
                    await Task.Delay(750, _cts.Token);
                }
                CountdownText.Text = "";
                var jpeg = await Services.Camera.CaptureAsync(_cts.Token);
                await File.WriteAllBytesAsync(_retakeSession.CapturePaths[_retakeSlot], jpeg, _cts.Token);
                App.Log($"retake(view): ok slot {_retakeSlot} bytes={jpeg.Length}");
                ShowFrame(jpeg);
                await Task.Delay(600, _cts.Token);
                RetakeFinished?.Invoke(_retakeSession);
            }
            catch (OperationCanceledException) { Cancelled?.Invoke(); }
            catch (Exception ex) { App.Log("retake(view): FAILED " + ex); StepText.Text = "Camera error: " + ex.Message; ShootBtn.IsEnabled = true; }
            return;
        }
        var photosPerSession = int.TryParse(Services.Db.GetKv("photos_per_session"), out var n) ? n : 3;
        var session = new LocalSession
        {
            EventId = _event.Id, Mode = "photo",
            LocalSequence = Services.Db.NextSequence(_event.Id)
        };
        var dir = Path.Combine(Services.DataDir, "events", _event.Id, "sessions", session.Id);
        Directory.CreateDirectory(dir);
        try
        {
            for (var i = 0; i < photosPerSession; i++)
            {
                StepText.Text = $"Photo {i + 1} of {photosPerSession}";
                for (var c = 3; c >= 1; c--)
                {
                    CountdownText.Text = c.ToString();
                    await Task.Delay(750, _cts.Token);
                }
                CountdownText.Text = "";
                var jpeg = await Services.Camera.CaptureAsync(_cts.Token);
                var path = Path.Combine(dir, $"photo-{i + 1}.jpg");
                await File.WriteAllBytesAsync(path, jpeg, _cts.Token);
                session.CapturePaths.Add(path);
                ShowFrame(jpeg);
                await Task.Delay(600, _cts.Token);
            }
            Services.Db.SaveSession(session);
            Finished?.Invoke(session);
        }
        catch (OperationCanceledException) { Cancelled?.Invoke(); }
        catch (Exception ex) { StepText.Text = "Camera error: " + ex.Message; ShootBtn.IsEnabled = true; }
    }

    private void Cancel_Click(object sender, RoutedEventArgs e)
    {
        _cts.Cancel();
        Cancelled?.Invoke();
    }
}
