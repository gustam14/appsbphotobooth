using System.Windows;
using System.Windows.Controls;

namespace SBPhotobooth.Booth.Views;

public partial class PairingView : UserControl
{
    public event Action? Done;

    public PairingView() => InitializeComponent();

    private async void GetCode_Click(object sender, RoutedEventArgs e)
    {
        try
        {
            var code = await Services.Api.RequestDeviceCodeAsync(Environment.MachineName);
            CodeText.Text = code.Code;
            Msg.Text = $"Code valid for {code.ExpiresInMinutes} minutes. Claim it in the dashboard now.";
        }
        catch (Exception ex) { Msg.Text = "Could not reach the server: " + ex.Message; }
    }

    private async void Connect_Click(object sender, RoutedEventArgs e)
    {
        var id = DeviceIdBox.Text.Trim(); var token = DeviceTokenBox.Text.Trim();
        if (id.Length == 0 || token.Length == 0) { Msg.Text = "Paste both the device ID and the token."; return; }
        Services.Sync.SavePairing(id, token);
        Msg.Text = "Connecting…";
        Msg.Text = await Services.Sync.SyncNowAsync();
    }

    private void Back_Click(object sender, RoutedEventArgs e) => Done?.Invoke();
}
