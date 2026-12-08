using System.Windows;
using System.Windows.Controls;
using SBPhotobooth.Core;

namespace SBPhotobooth.Booth.Views;

public partial class StartView : UserControl
{
    public event Action<string>? ModeChosen;

    public StartView()
    {
        InitializeComponent();
        SimNote.Visibility = Services.Camera.IsSimulated ? Visibility.Visible : Visibility.Collapsed;
    }

    public void SetEvent(EventDto? ev)
    {
        if (ev == null)
        {
            EventName.Text = "No event loaded";
            EventMeta.Text = "Pair this booth and sync an event to begin.";
        }
        else
        {
            EventName.Text = ev.Name;
            EventMeta.Text = ev.StartsAt != null ? $"Event date: {ev.StartsAt}" : "Tap a mode to start";
        }
    }

    private void Mode_Click(object sender, RoutedEventArgs e) =>
        ModeChosen?.Invoke((string)((Button)sender).Tag);
}
