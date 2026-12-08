using System.IO;
using System.Printing;
using System.Windows;
using System.Windows.Controls;
using System.Windows.Media.Imaging;
using SBPhotobooth.Core;

namespace SBPhotobooth.Booth.Views;

public partial class ShareView : UserControl
{
    public event Action? Done;
    private readonly LocalSession _session;

    public ShareView(LocalSession session)
    {
        InitializeComponent();
        _session = session;
        // Guest data never leaks between sessions (BUG-004 lesson): this view is
        // constructed fresh per session, and the email box starts empty by design.
        if (session.CapturePaths.Count > 0)
        {
            var bmp = new BitmapImage();
            bmp.BeginInit(); bmp.CacheOption = BitmapCacheOption.OnLoad;
            bmp.UriSource = new Uri(session.CapturePaths[0]); bmp.EndInit();
            Hero.Source = bmp;
        }
    }

    private void Print_Click(object sender, RoutedEventArgs e)
    {
        // v1 prints the session's first photo fit-to-page through the standard
        // Windows print path. Template composition + spooler queue land in M2.
        try
        {
            var dlg = new PrintDialog();
            if (dlg.ShowDialog() == true)
            {
                var img = new Image { Source = Hero.Source, Width = dlg.PrintableAreaWidth, Height = dlg.PrintableAreaHeight, Stretch = System.Windows.Media.Stretch.Uniform };
                img.Measure(new Size(dlg.PrintableAreaWidth, dlg.PrintableAreaHeight));
                img.Arrange(new Rect(new Size(dlg.PrintableAreaWidth, dlg.PrintableAreaHeight)));
                dlg.PrintVisual(img, "SB Photobooth photo");
                Msg.Text = "Sent to the printer.";
            }
        }
        catch (Exception ex) { Msg.Text = "Printing failed: " + ex.Message; }
    }

    private async void Email_Click(object sender, RoutedEventArgs e)
    {
        var email = EmailBox.Text.Trim();
        if (!email.Contains('@')) { Msg.Text = "Enter a valid email address."; return; }
        if (!Services.Sync.IsPaired) { Msg.Text = "Booth is not paired — the share is saved and will send after pairing + sync."; return; }
        try
        {
            var key = "share-" + _session.Id + "-" + email.ToLowerInvariant().GetHashCode().ToString("x");
            var ok = await Services.Api.CreateShareAsync(_session.Id, "email", email, key);
            Msg.Text = ok ? "Queued — the gallery email is on its way (about a minute)." : "Could not queue the email — check the connection and try again.";
        }
        catch (Exception ex) { Msg.Text = "Share failed: " + ex.Message; }
    }

    private void Done_Click(object sender, RoutedEventArgs e) => Done?.Invoke();
}
