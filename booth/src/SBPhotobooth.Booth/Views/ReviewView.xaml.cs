using System.IO;
using System.Windows;
using System.Windows.Controls;
using System.Windows.Media.Imaging;
using SBPhotobooth.Core;

namespace SBPhotobooth.Booth.Views;

public partial class ReviewView : UserControl
{
    public event Action<LocalSession>? Done;
    /// <summary>Retake goes back through the capture screen (BUG-014) so the guest
    /// gets live view and the countdown, exactly like the original shot.</summary>
    public event Action<LocalSession, int>? RetakeRequested;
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
            img.Source = LoadUncached(_session.CapturePaths[idx]);
            var retake = new Button { Content = $"Retake photo {idx + 1}", Style = (Style)FindResource("GhostButton"), Margin = new Thickness(10, 0, 10, 0) };
            retake.Click += (_, _) => RetakeRequested?.Invoke(_session, idx);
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

    private void Keep_Click(object sender, RoutedEventArgs e) => Done?.Invoke(_session);
}
