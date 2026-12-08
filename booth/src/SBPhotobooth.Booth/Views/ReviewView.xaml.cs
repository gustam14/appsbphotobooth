using System.IO;
using System.Windows;
using System.Windows.Controls;
using System.Windows.Media.Imaging;
using SBPhotobooth.Core;

namespace SBPhotobooth.Booth.Views;

public partial class ReviewView : UserControl
{
    public event Action<LocalSession>? Done;
    private readonly LocalSession _session;
    private bool _retaking;

    public ReviewView(LocalSession session)
    {
        InitializeComponent();
        _session = session;
        Render();
    }

    private void Render()
    {
        Thumbs.Children.Clear();
        for (var i = 0; i < _session.CapturePaths.Count; i++)
        {
            var idx = i;
            var img = new Image { Width = 380, Height = 380, Margin = new Thickness(10), Stretch = System.Windows.Media.Stretch.Uniform };
            img.Source = LoadUncached(_session.CapturePaths[idx]);
            var retake = new Button { Content = $"Retake photo {idx + 1}", Style = (Style)FindResource("GhostButton"), Margin = new Thickness(10, 0, 10, 0) };
            retake.Click += async (_, _) => await Retake(idx, retake);
            var col = new StackPanel();
            col.Children.Add(img); col.Children.Add(retake);
            Thumbs.Children.Add(col);
        }
    }

    /// <summary>Load a thumbnail bypassing WPF's URI image cache — after a retake
    /// overwrites the file, the cached bitmap would otherwise keep showing the old
    /// photo and the retake looks like it "did nothing" (BUG-013).</summary>
    private static BitmapImage LoadUncached(string path)
    {
        var bmp = new BitmapImage();
        bmp.BeginInit();
        bmp.CacheOption = BitmapCacheOption.OnLoad;
        bmp.CreateOptions = BitmapCreateOptions.IgnoreImageCache;
        bmp.UriSource = new Uri(path);
        bmp.EndInit();
        bmp.Freeze();
        return bmp;
    }

    /// <summary>Per-photo retake (BUG-001 lesson): only this slot is re-shot, and the
    /// new photo keeps its slot in the sequence (BUG-005 lesson). Runs off the UI
    /// thread with visible progress and logs every step (BUG-013).</summary>
    private async Task Retake(int idx, Button button)
    {
        if (_retaking) return;
        _retaking = true;
        var original = button.Content;
        button.IsEnabled = false;
        button.Content = "Retaking…";
        StatusText.Text = $"Retaking photo {idx + 1}…";
        App.Log($"retake: start slot {idx} camera={Services.Camera.Name}");
        try
        {
            var jpeg = await Task.Run(() => Services.Camera.CaptureAsync(CancellationToken.None));
            await File.WriteAllBytesAsync(_session.CapturePaths[idx], jpeg);
            App.Log($"retake: ok slot {idx} bytes={jpeg.Length}");
            StatusText.Text = $"Photo {idx + 1} retaken.";
            Render();
        }
        catch (Exception ex)
        {
            App.Log("retake: FAILED slot " + idx + ": " + ex);
            StatusText.Text = "Retake failed: " + ex.Message;
            button.IsEnabled = true;
            button.Content = original;
        }
        finally { _retaking = false; }
    }

    private void Keep_Click(object sender, RoutedEventArgs e) => Done?.Invoke(_session);
}
