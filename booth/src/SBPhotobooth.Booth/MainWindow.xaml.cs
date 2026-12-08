using System.Windows;
using System.Windows.Controls;
using SBPhotobooth.Booth.Views;
using SBPhotobooth.Core;

namespace SBPhotobooth.Booth;

public partial class MainWindow : Window
{
    // The operator settings taxonomy, grouped by function like the original's
    // START menu (recon) — labels and layout are our own. Entries with a view
    // name open a real screen; the rest report their milestone honestly.
    private sealed record MenuEntry(string Label, string? View, string Milestone);
    private static readonly (string Group, MenuEntry[] Items)[] Taxonomy =
    {
        ("SETUP", new MenuEntry[]
        {
            new("General", null, "M2"), new("Capture Settings", null, "M2"), new("Camera Settings", null, "M2"), new("Virtual Attendant", null, "M3")
        }),
        ("PROCESS", new MenuEntry[]
        {
            new("Effects & Stickers", null, "M3"), new("Green Screen", null, "M3"), new("Survey", null, "M3"), new("Disclaimer", null, "M3")
        }),
        ("SHARING ADD-ONS", new MenuEntry[]
        {
            new("Sharing Settings", null, "M2"), new("Print Setup", null, "M2"), new("Slideshow", null, "M4")
        }),
        ("EVENT", new MenuEntry[]
        {
            new("Sharing Status", null, "M2"), new("Export Event", null, "M4"), new("Event Folder", null, "M2")
        }),
        ("MORE", new MenuEntry[]
        {
            new("Pair This Booth", "pairing", ""), new("Remote Control", null, "M4"), new("Show Lock Screen", "lock", ""), new("Language", null, "M4")
        }),
        ("ACCOUNT", new MenuEntry[]
        {
            new("Subscription", null, "M5"), new("About SB Photobooth", null, "M2"), new("Help", null, "M2")
        }),
    };

    private EventDto? CurrentEvent => EventPicker.SelectedItem as EventDto;
    private readonly StartView _startView = new();
    /// <summary>Picker entries after the simulated camera: (device index, display name).</summary>
    private readonly List<(int Index, string Name)> _webcams = new();

    public MainWindow()
    {
        InitializeComponent();
        BuildSettingsMenu();
        var pickerItems = new List<string> { "Simulated Camera (development)" };
        foreach (var d in DirectShowDevices.Enumerate()) { _webcams.Add((d.Index, d.Name)); pickerItems.Add(d.Name); }
        if (_webcams.Count == 0) { _webcams.Add((0, "Webcam — DirectShow")); pickerItems.Add("Webcam — DirectShow"); }
        pickerItems.Add("Canon DSLR (EDSDK)");
        CameraPicker.ItemsSource = pickerItems;
        CameraPicker.SelectedIndex = 0;
        _startView.ModeChosen += mode => StartSession(mode);
        ViewHost.Content = _startView;
        RefreshEvents();
        _ = RefreshSyncStatus();
    }

    private void BuildSettingsMenu()
    {
        foreach (var (group, items) in Taxonomy)
        {
            var col = new StackPanel { Margin = new Thickness(4, 0, 12, 0) };
            col.Children.Add(new TextBlock
            {
                Text = group, FontSize = 13, FontWeight = FontWeights.Bold,
                Foreground = (System.Windows.Media.Brush)FindResource("BoothTextMuted"), Margin = new Thickness(4, 6, 0, 4)
            });
            foreach (var (label, view, milestone) in items)
            {
                var b = new Button { Content = label, Style = (Style)FindResource("MenuItemButton") };
                b.Click += (_, _) =>
                {
                    if (view == "pairing") ShowPairing();
                    else if (view == "lock") LockOverlay.Visibility = Visibility.Visible;
                    else SettingsNote.Text = $"{label} — in development ({milestone}). The menu structure is final; the screen lands in its milestone.";
                };
                col.Children.Add(b);
            }
            SettingsHost.Children.Add(col);
        }
    }

    private void RefreshEvents()
    {
        var events = Services.Db.ListEvents();
        EventPicker.ItemsSource = events;
        if (events.Count > 0) EventPicker.SelectedIndex = 0;
        _startView.SetEvent(CurrentEvent);
    }

    private async Task RefreshSyncStatus()
    {
        SyncStatus.Text = Services.Sync.IsPaired ? "Paired — syncing…" : "Not paired";
        if (Services.Sync.IsPaired)
        {
            SyncStatus.Text = await Services.Sync.SyncNowAsync();
            RefreshEvents();
        }
    }

    private async void Sync_Click(object sender, RoutedEventArgs e)
    {
        SyncStatus.Text = "Syncing…";
        SyncStatus.Text = await Services.Sync.SyncNowAsync();
        RefreshEvents();
    }

    private void EventPicker_Changed(object sender, SelectionChangedEventArgs e) => _startView.SetEvent(CurrentEvent);

    private void CameraPicker_Changed(object sender, SelectionChangedEventArgs e)
    {
        var sel = CameraPicker.SelectedIndex;
        if (sel == 1 + _webcams.Count) // Canon DSLR (EDSDK) entry sits after the webcams
        {
            if (!CanonCameraProvider.BridgeAvailable())
            {
                StatusBar.Text = "Canon bridge not found: copy EDSDKbridge.dll and EDSDK.dll next to SBPhotobooth.exe, then pick Canon again.";
                CameraPicker.SelectedIndex = 0;
                return;
            }
            Services.Camera = new CanonCameraProvider();
            StatusBar.Text = "Canon DSLR (EDSDK) active. Close EOS Utility / EOS Webcam Utility first if the camera will not open.";
            return;
        }
        if (sel >= 1 && sel - 1 < _webcams.Count)
        {
            var (index, name) = _webcams[sel - 1];
            Services.Camera = new WebcamCameraProvider(index, name);
            StatusBar.Text = $"Camera active: {name}. If the live view stays black, check the camera is free and plugged in.";
            return;
        }
        Services.Camera = new SimulatedCameraProvider();
        StatusBar.Text = "Simulated camera active (development).";
    }

    private void Settings_Click(object sender, RoutedEventArgs e) =>
        SettingsPanel.Visibility = SettingsPanel.Visibility == Visibility.Visible ? Visibility.Collapsed : Visibility.Visible;

    private void Lock_Click(object sender, RoutedEventArgs e) => LockOverlay.Visibility = Visibility.Visible;

    private void Unlock_Click(object sender, RoutedEventArgs e)
    {
        var pin = Services.Db.GetKv("operator_pin") ?? "1234";
        if (PinBox.Password == pin) { LockOverlay.Visibility = Visibility.Collapsed; PinBox.Clear(); PinMsg.Text = ""; }
        else PinMsg.Text = "Wrong PIN";
    }

    private void ShowPairing()
    {
        var v = new PairingView();
        v.Done += () => { ViewHost.Content = _startView; _ = RefreshSyncStatus(); };
        ViewHost.Content = v;
    }

    private void StartSession(string mode)
    {
        var ev = CurrentEvent;
        if (ev == null) { StatusBar.Text = "Pick or sync an event first (pair the booth, then Sync)."; return; }
        if (mode != "Photo") { StatusBar.Text = $"{mode} mode lands in M2/M3 — Photo is the wired mode in this build."; return; }
        void ShowReview(LocalSession session)
        {
            var review = new ReviewView(session);
            review.Done += s =>
            {
                var share = new ShareView(s);
                share.Done += () => { ViewHost.Content = _startView; _ = RefreshSyncStatus(); };
                ViewHost.Content = share;
            };
            review.RetakeRequested += (s, slot) =>
            {
                var retakeCapture = new CaptureView(ev);
                retakeCapture.RetakeFinished += s2 => ShowReview(s2);
                retakeCapture.Cancelled += () => ShowReview(s);
                retakeCapture.BeginRetake(s, slot);
                ViewHost.Content = retakeCapture;
            };
            ViewHost.Content = review;
        }
        var capture = new CaptureView(ev);
        capture.Finished += ShowReview;
        capture.Cancelled += () => ViewHost.Content = _startView;
        ViewHost.Content = capture;
    }
}
