using System.IO;
using System.Windows;
using SBPhotobooth.Core;

namespace SBPhotobooth.Booth;

/// <summary>App-wide services (simple service holder — the skeleton keeps DI boring).</summary>
public static class Services
{
    public static string DataDir { get; } = Path.Combine(
        Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "SBPhotobooth");
    public static LocalDb Db { get; private set; } = null!;
    public static ApiClient Api { get; private set; } = null!;
    public static SyncService Sync { get; private set; } = null!;
    public static ICameraProvider Camera { get; set; } = new SimulatedCameraProvider();

    public static void Init()
    {
        Directory.CreateDirectory(DataDir);
        Db = new LocalDb(Path.Combine(DataDir, "booth.db"));
        var apiUrl = Db.GetKv("api_url") ?? "https://app.sbphotobooth.my.id";
        Api = new ApiClient(apiUrl);
        Sync = new SyncService(Api, Db);
        Sync.RestorePairing();
    }
}

public partial class App : Application
{
    protected override void OnStartup(StartupEventArgs e)
    {
        Services.Init();
        base.OnStartup(e);
    }
}
