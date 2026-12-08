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
            var bmp = new BitmapImage();
            bmp.BeginInit(); bmp.CacheOption = BitmapCacheOption.OnLoad;
            bmp.UriSource = new Uri(_session.CapturePaths[idx]); bmp.EndInit();
            img.Source = bmp;
            var retake = new Button { Content = $"Retake photo {idx + 1}", Style = (Style)FindResource("GhostButton"), Margin = new Thickness(10, 0, 10, 0) };
            retake.Click += async (_, _) => await Retake(idx);
            var col = new StackPanel();
            col.Children.Add(img); col.Children.Add(retake);
            Thumbs.Children.Add(col);
        }
    }

    /// <summary>Per-photo retake (BUG-001 lesson): only this slot is re-shot, and the
    /// new photo keeps its slot in the sequence (BUG-005 lesson).</summary>
    private async Task Retake(int idx)
    {
        try
        {
            var jpeg = await Services.Camera.CaptureAsync(CancellationToken.None);
            await File.WriteAllBytesAsync(_session.CapturePaths[idx], jpeg);
            Render();
        }
        catch (Exception ex)
        {
            MessageBox.Show(ex.Message, "Retake failed", MessageBoxButton.OK, MessageBoxImage.Warning);
        }
    }

    private void Keep_Click(object sender, RoutedEventArgs e) => Done?.Invoke(_session);
}
